<?php

use App\Enums\AnalysisStatus;
use App\Enums\ClothingCategory;
use App\Enums\ClothingStyle;
use App\Jobs\AnalyzeWardrobeItem;
use App\Models\User;
use App\Models\WardrobeItem;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config([
        'services.openai.key' => 'test-key',
        'services.openai.model' => 'gpt-4o-mini',
        'services.openai.timeout' => 5,
    ]);
});

test('analysis stores the attributes of the uploaded photo', function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'https://api.openai.com/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'is_clothing' => true,
                        'category' => 'bottom',
                        'primary_color' => 'Tan',
                        'secondary_color' => null,
                        'pattern' => 'Solid',
                        'style' => 'minimalist',
                    ]),
                ],
            ]],
        ]),
    ]);

    $item = WardrobeItem::factory()->for(User::factory())->create();
    Storage::disk('local')->put($item->image_path, 'image-bytes');

    Bus::dispatchSync(new AnalyzeWardrobeItem($item->id, $item->image_path));

    $item->refresh();

    expect($item->analysis_status)->toBe(AnalysisStatus::Completed)
        ->and($item->category)->toBe(ClothingCategory::Bottom)
        ->and($item->primary_color)->toBe('tan')
        ->and($item->pattern)->toBe('solid')
        ->and($item->style)->toBe(ClothingStyle::Minimalist)
        ->and($item->analyzed_at)->not->toBeNull();

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://api.openai.com/v1/chat/completions'
            && str_contains($request->body(), 'image_url');
    });
});

test('a replaced photo is not overwritten by an older analysis', function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'https://api.openai.com/v1/chat/completions' => Http::response([], 500),
    ]);

    $item = WardrobeItem::factory()->for(User::factory())->create([
        'image_path' => 'wardrobe/1/current.jpg',
    ]);

    Bus::dispatchSync(new AnalyzeWardrobeItem($item->id, 'wardrobe/1/previous.jpg'));

    expect($item->refresh()->analysis_status)->toBe(AnalysisStatus::Pending);
    Http::assertNothingSent();
});

test('a photo that is not clothing is rejected with an explanation', function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'https://api.openai.com/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'is_clothing' => false,
                        'category' => 'other',
                        'primary_color' => 'green',
                        'secondary_color' => null,
                        'pattern' => 'solid',
                        'style' => 'other',
                    ]),
                ],
            ]],
        ]),
    ]);

    $user = User::factory()->create();
    $item = WardrobeItem::factory()->for($user)->create();
    Storage::disk('local')->put($item->image_path, 'image-bytes');

    Bus::dispatchSync(new AnalyzeWardrobeItem($item->id, $item->image_path));

    $item->refresh();

    expect($item->analysis_status)->toBe(AnalysisStatus::Failed)
        ->and($item->category)->toBeNull()
        ->and($item->analysis)->toBe(['error' => 'This photo does not look like a piece of clothing.']);

    $this->actingAs($user);

    $this->get(route('wardrobe'))
        ->assertOk()
        ->assertSee('This photo does not look like a piece of clothing.');
});

test('invalid analysis marks the clothing item as failed', function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'https://api.openai.com/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => ['content' => 'not-json'],
            ]],
        ]),
    ]);

    $item = WardrobeItem::factory()->for(User::factory())->create();
    Storage::disk('local')->put($item->image_path, 'image-bytes');

    Bus::dispatchSync(new AnalyzeWardrobeItem($item->id, $item->image_path));

    expect($item->refresh()->analysis_status)->toBe(AnalysisStatus::Failed);
});

test('analysis fails when the OpenAI key is missing', function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    config(['services.openai.key' => null]);

    Http::fake([
        'https://api.openai.com/v1/chat/completions' => Http::response([], 500),
    ]);

    $item = WardrobeItem::factory()->for(User::factory())->create();
    Storage::disk('local')->put($item->image_path, 'image-bytes');

    Bus::dispatchSync(new AnalyzeWardrobeItem($item->id, $item->image_path));

    expect($item->refresh()->analysis_status)->toBe(AnalysisStatus::Failed);
    Http::assertNothingSent();
});
