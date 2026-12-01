<x-layouts::app :title="__('Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-col gap-2">
            <flux:heading size="xl">{{ __('Your closet') }}</flux:heading>
            <flux:text>{{ __('Upload pieces you own, then let ClosetMatch compose an outfit from those photos.') }}</flux:text>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <a href="{{ route('wardrobe') }}" wire:navigate class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text>{{ __('Pieces') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $wardrobeCount }}<span class="text-base font-normal text-zinc-500"> / 10</span></flux:heading>
            </a>
            <a href="{{ route('outfits') }}" wire:navigate class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text>{{ __('Analyzed') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $analyzedCount }}</flux:heading>
            </a>
            <a href="{{ route('outfits.saved') }}" wire:navigate class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text>{{ __('Saved outfits') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $savedCount }}</flux:heading>
            </a>
        </div>

        @if ($latestOutfit)
            <div class="space-y-3">
                <flux:heading size="lg">{{ __('Latest outfit') }}</flux:heading>
                <x-outfit-collage :outfit="$latestOutfit" />
            </div>
        @else
            <div class="flex flex-1 flex-col items-start justify-center rounded-2xl border border-dashed border-zinc-300 px-6 py-16 dark:border-zinc-600">
                <flux:heading size="lg">{{ __('Nothing to wear yet') }}</flux:heading>
                <flux:text class="mt-2">{{ __('Add at least two clothing photos to generate a combination.') }}</flux:text>
                <flux:button class="mt-6" variant="primary" :href="route('wardrobe')" wire:navigate>{{ __('Add clothes') }}</flux:button>
            </div>
        @endif
    </div>
</x-layouts::app>
