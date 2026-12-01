<?php

use App\Models\Outfit;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Saved outfits')] class extends Component {
    /**
     * @return Collection<int, Outfit>
     */
    #[Computed]
    public function outfits(): Collection
    {
        return $this->user()->outfits()->where('is_saved', true)->with('wardrobeItems')->latest('id')->get();
    }

    public function unsave(int $outfitId): void
    {
        Outfit::query()
            ->whereKey($outfitId)
            ->where('user_id', $this->user()->id)
            ->firstOrFail()
            ->update(['is_saved' => false]);
        unset($this->outfits);
        Flux::toast(variant: 'success', text: __('Removed from saved outfits.'));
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
        <flux:heading size="xl">{{ __('Saved') }}</flux:heading>
        <flux:text>{{ __('Looks you want to come back to. Removing one keeps it out of future suggestions.') }}</flux:text>
    </div>

    @if ($this->outfits->isEmpty())
        <div class="rounded-2xl border border-dashed border-zinc-300 px-6 py-16 dark:border-zinc-600">
            <flux:heading size="lg">{{ __('No saved outfits') }}</flux:heading>
            <flux:text class="mt-2">{{ __('Generate a combination and save the ones you like.') }}</flux:text>
            <flux:button class="mt-6" variant="primary" :href="route('outfits')" wire:navigate>{{ __('Generate an outfit') }}</flux:button>
        </div>
    @else
        <div class="flex flex-col gap-6">
            @foreach ($this->outfits as $outfit)
                <x-outfit-collage :outfit="$outfit" wire:key="saved-outfit-{{ $outfit->id }}">
                    <flux:button variant="ghost" wire:click="unsave({{ $outfit->id }})" wire:confirm="{{ __('Remove this outfit from saved?') }}" data-test="unsave-outfit">
                        {{ __('Remove') }}
                    </flux:button>
                </x-outfit-collage>
            @endforeach
        </div>
    @endif
</div>
