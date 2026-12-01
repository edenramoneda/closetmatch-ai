<?php

namespace App\Services;

use App\Enums\AnalysisStatus;
use App\Enums\ClothingCategory;
use App\Enums\ClothingStyle;
use App\Models\Outfit;
use App\Models\User;
use App\Models\WardrobeItem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class WardrobeAi
{
    public const string NotClothingMessage = 'This photo does not look like a piece of clothing.';

    /**
     * @return array{
     *     category: ClothingCategory,
     *     primary_color: string,
     *     secondary_color: string|null,
     *     pattern: string,
     *     style: ClothingStyle,
     *     analysis: array<string, string|null>
     * }
     */
    public function analyze(string $image, string $mimeType): array
    {
        $data = $this->ask([
            ['role' => 'system', 'content' => 'You analyze one clothing photo and reply with JSON only.'],
            ['role' => 'user', 'content' => [
                ['type' => 'text', 'text' => 'Describe the photo. Set is_clothing to false unless it clearly shows wearable clothing, such as a top, bottom, dress, outerwear, shoes, hat, bag, belt, or jewelry. Use category ('.implode(', ', ClothingCategory::values()).'), primary_color, secondary_color or null, pattern, and style ('.implode(', ', ClothingStyle::values()).').'],
                ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$mimeType.';base64,'.base64_encode($image)]],
            ]],
        ]);

        try {
            $valid = Validator::make($data, [
                'is_clothing' => ['required', 'boolean'],
                'category' => ['required', Rule::enum(ClothingCategory::class)],
                'primary_color' => ['required', 'string', 'max:40'],
                'secondary_color' => ['nullable', 'string', 'max:40'],
                'pattern' => ['required', 'string', 'max:50'],
                'style' => ['required', Rule::enum(ClothingStyle::class)],
            ])->validate();
        } catch (ValidationException $exception) {
            throw new RuntimeException('The clothing analysis was not in the expected format.', previous: $exception);
        }

        if (! filter_var($valid['is_clothing'], FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException(self::NotClothingMessage);
        }

        $secondary = $valid['secondary_color'] ?? null;

        return [
            'category' => ClothingCategory::from($valid['category']),
            'primary_color' => strtolower(trim($valid['primary_color'])),
            'secondary_color' => is_string($secondary) && trim($secondary) !== '' ? strtolower(trim($secondary)) : null,
            'pattern' => strtolower(trim($valid['pattern'])),
            'style' => ClothingStyle::from($valid['style']),
            'analysis' => [
                'category' => $valid['category'],
                'primary_color' => strtolower(trim($valid['primary_color'])),
                'secondary_color' => is_string($secondary) && trim($secondary) !== '' ? strtolower(trim($secondary)) : null,
                'pattern' => strtolower(trim($valid['pattern'])),
                'style' => $valid['style'],
            ],
        ];
    }

    public function recommend(User $user, ?string $occasion, ?string $preferredStyle): Outfit
    {
        $items = $user->wardrobeItems()
            ->where('analysis_status', AnalysisStatus::Completed)
            ->orderBy('id')
            ->get();

        if ($items->count() < 2) {
            throw ValidationException::withMessages([
                'occasion' => 'Analyze at least two clothing items before generating an outfit.',
            ]);
        }

        $used = $user->outfits()->with('wardrobeItems')->get();
        $catalog = $items->map(fn (WardrobeItem $item): array => [
            'id' => $item->id,
            'category' => $item->category?->value,
            'primary_color' => $item->primary_color,
            'secondary_color' => $item->secondary_color,
            'pattern' => $item->pattern,
            'style' => $item->style?->value,
        ])->values()->all();
        $excluded = $used->map(fn (Outfit $outfit): array => $outfit->wardrobeItems->pluck('id')->sort()->values()->all())->all();
        $allowed = $items->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $selection = null;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $data = $this->ask([
                ['role' => 'system', 'content' => 'You build outfits from clothes the user already owns. Reply with JSON only. Never invent items.'],
                ['role' => 'user', 'content' => 'Pick 2 to 4 ids from this catalog. Coordinate color, pattern, category, and style. Do not repeat an excluded combination. Occasion: '.($occasion ?? 'any').'. Style: '.($preferredStyle ?? 'any').'. Catalog: '.json_encode($catalog).'. Excluded: '.json_encode($excluded).'. Return wardrobe_item_ids and explanation.'],
            ]);

            $selection = $this->selection($data, $allowed, $excluded);

            if ($selection !== null) {
                break;
            }
        }

        if ($selection === null) {
            throw new RuntimeException('No other suitable combination is available from your wardrobe.');
        }

        $outfit = new Outfit([
            'occasion' => $occasion,
            'preferred_style' => $preferredStyle,
            'explanation' => $selection['explanation'],
            'fingerprint' => Outfit::fingerprint($selection['ids']),
        ]);
        $outfit->user()->associate($user);
        $outfit->save();

        foreach ($selection['ids'] as $position => $id) {
            $outfit->wardrobeItems()->attach($id, ['position' => $position + 1]);
        }

        return $outfit;
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @return array<string, mixed>
     */
    private function ask(array $messages): array
    {
        $key = config('services.openai.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Add an OpenAI API key before using ClosetMatch.');
        }

        $model = config('services.openai.model', 'gpt-4o-mini');

        try {
            $response = Http::baseUrl('https://api.openai.com/v1')
                ->withToken($key)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout((int) config('services.openai.timeout', 30))
                ->post('/chat/completions', [
                    'model' => is_string($model) ? $model : 'gpt-4o-mini',
                    'temperature' => 0.4,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => $messages,
                ])
                ->throw();
        } catch (ConnectionException|RequestException $exception) {
            throw new RuntimeException('Outfit generation failed. Try again in a moment.', previous: $exception);
        }

        $content = data_get($response->json(), 'choices.0.message.content');
        $decoded = is_string($content) ? json_decode($content, true) : null;

        if (! is_array($decoded)) {
            throw new RuntimeException('The model did not return JSON.');
        }

        $payload = [];

        foreach ($decoded as $field => $value) {
            if (is_string($field)) {
                $payload[$field] = $value;
            }
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $allowed
     * @param  array<int, array<int, int>>  $excluded
     * @return array{ids: list<int>, explanation: string}|null
     */
    private function selection(array $data, array $allowed, array $excluded): ?array
    {
        $ids = $data['wardrobe_item_ids'] ?? null;
        $explanation = $data['explanation'] ?? null;

        if (! is_array($ids) || ! is_string($explanation) || trim($explanation) === '') {
            return null;
        }

        $chosen = array_values(array_unique(array_map(intval(...), $ids)));
        sort($chosen);

        if (count($chosen) < 2 || count($chosen) > 4 || array_diff($chosen, $allowed) !== []) {
            return null;
        }

        $fingerprint = Outfit::fingerprint($chosen);

        foreach ($excluded as $combination) {
            if (Outfit::fingerprint($combination) === $fingerprint) {
                return null;
            }
        }

        return [
            'ids' => $chosen,
            'explanation' => trim($explanation),
        ];
    }
}
