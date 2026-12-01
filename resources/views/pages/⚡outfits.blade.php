<?php

use App\Enums\ClothingStyle;
use App\Enums\Occasion;
use App\Models\Outfit;
use App\Models\User;
use App\Services\WardrobeAi;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Outfits')] class extends Component {
    public string $occasion = '';

    public string $preferredStyle = '';

    public ?string $errorMessage = null;

    #[Computed]
    public function displayOutfit(): ?Outfit
    {
        return $this->user()->outfits()->with('wardrobeItems')->latest('id')->first();
    }

    public function generate(WardrobeAi $ai): void
    {
        $this->validate([
            'occasion' => ['nullable', Rule::in(Occasion::values())],
            'preferredStyle' => ['nullable', Rule::in(ClothingStyle::values())],
        ]);

        $this->errorMessage = null;

        try {
            $ai->recommend(
                $this->user(),
                $this->occasion !== '' ? $this->occasion : null,
                $this->preferredStyle !== '' ? $this->preferredStyle : null,
            );
        } catch (\RuntimeException $exception) {
            $this->errorMessage = $exception->getMessage();
        }

        unset($this->displayOutfit);
    }

    public function save(int $outfitId): void
    {
        $this->ownedOutfit($outfitId)->update(['is_saved' => true]);
        unset($this->displayOutfit);
        Flux::toast(variant: 'success', text: __('Outfit saved.'));
    }

    protected function ownedOutfit(int $outfitId): Outfit
    {
        return Outfit::query()
            ->whereKey($outfitId)
            ->where('user_id', $this->user()->id)
            ->firstOrFail();
    }

    protected function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-2">
        <flux:heading size="xl">{{ __('Outfits') }}</flux:heading>
        <flux:text>{{ __('Combinations are built only from clothes already in your closet.') }}</flux:text>
    </div>

    <form wire:submit="generate" class="grid gap-4 rounded-2xl border border-zinc-200 bg-white p-4 lg:grid-cols-[1fr_1fr_auto] lg:items-end dark:border-zinc-700 dark:bg-zinc-900">
        <flux:select wire:model="occasion" :label="__('Occasion')" placeholder="{{ __('Any occasion') }}">
            <flux:select.option value="">{{ __('Any occasion') }}</flux:select.option>
            @foreach (\App\Enums\Occasion::cases() as $option)
                <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model="preferredStyle" :label="__('Preferred style')" placeholder="{{ __('Any style') }}">
            <flux:select.option value="">{{ __('Any style') }}</flux:select.option>
            @foreach (\App\Enums\ClothingStyle::cases() as $option)
                <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:button type="submit" variant="primary" data-test="generate-outfit">
            <span wire:loading.remove wire:target="generate">{{ $this->displayOutfit ? __('Generate another') : __('Generate outfit') }}</span>
            <span wire:loading wire:target="generate">{{ __('Generating…') }}</span>
        </flux:button>
    </form>

    @if ($errorMessage)
        <flux:callout variant="danger" heading="{{ __('Could not create an outfit') }}" :text="$errorMessage" />
    @endif

    @if ($this->displayOutfit)
        <x-outfit-collage :outfit="$this->displayOutfit">
            @unless ($this->displayOutfit->is_saved)
                <flux:button variant="primary" wire:click="save({{ $this->displayOutfit->id }})" data-test="save-outfit">{{ __('Save outfit') }}</flux:button>
            @else
                <flux:badge color="green">{{ __('Saved') }}</flux:badge>
            @endunless
        </x-outfit-collage>
    @else
        <div class="rounded-2xl border border-dashed border-zinc-300 px-6 py-16 dark:border-zinc-600">
            <flux:heading size="lg">{{ __('No outfit yet') }}</flux:heading>
            <flux:text class="mt-2">{{ __('Add and analyze at least two pieces, then generate a combination.') }}</flux:text>
            <flux:button class="mt-6" :href="route('wardrobe')" wire:navigate>{{ __('Go to closet') }}</flux:button>
        </div>
    @endif
</div>
