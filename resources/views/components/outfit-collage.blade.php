@props(['outfit'])

<article {{ $attributes->class('space-y-5 rounded-2xl border border-zinc-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-900') }}>
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach ($outfit->wardrobeItems as $item)
            <figure wire:key="collage-{{ $outfit->id }}-{{ $item->id }}" class="overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-800">
                <img
                    src="{{ $item->imageUrl() }}"
                    alt="{{ $item->category?->label() ?? 'Clothing item' }}"
                    class="aspect-[3/4] w-full object-contain"
                />
                <figcaption class="space-y-1 px-3 py-3">
                    <div class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $item->category?->label() ?? 'Clothing' }}</div>
                    <div class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ str($item->primary_color)->title() }}
                        @if ($item->pattern)
                            · {{ str($item->pattern)->title() }}
                        @endif
                    </div>
                </figcaption>
            </figure>
        @endforeach
    </div>

    <p class="max-w-2xl text-sm leading-6 text-zinc-600 dark:text-zinc-300">{{ $outfit->explanation }}</p>

    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-3">
            {{ $slot }}
        </div>
    @endif
</article>
