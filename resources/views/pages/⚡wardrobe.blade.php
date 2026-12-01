<?php

use App\Enums\AnalysisStatus;
use App\Jobs\AnalyzeWardrobeItem;
use App\Models\User;
use App\Models\WardrobeItem;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Closet')] class extends Component
{
    use WithFileUploads;

    public mixed $photo = null;

    public mixed $replacement = null;

    public ?int $replacingId = null;

    /**
     * @return Collection<int, WardrobeItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return $this->user()->wardrobeItems()->latest('id')->get();
    }

    #[Computed]
    public function isAnalyzing(): bool
    {
        return $this->items->contains(fn (WardrobeItem $item): bool => in_array($item->analysis_status, [AnalysisStatus::Pending, AnalysisStatus::Processing], true));
    }

    public function addToCloset(): void
    {
        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $user = $this->user();

        if ($user->wardrobeItems()->count() >= WardrobeItem::MaxPerUser) {
            throw ValidationException::withMessages([
                'photo' => 'You can upload up to 10 clothing items.',
            ]);
        }

        $path = $this->photo->store('wardrobe/'.$user->id, 'local');
        $item = $user->wardrobeItems()->create([
            'image_path' => $path,
            'original_filename' => Str::limit($this->photo->getClientOriginalName(), 255, ''),
            'analysis_status' => AnalysisStatus::Pending,
        ]);

        AnalyzeWardrobeItem::dispatch($item->id, $item->image_path);
        $this->reset('photo');
        unset($this->items);
        Flux::toast(variant: 'success', text: __('Clothing added. Analysis will appear shortly.'));
    }

    public function prepareReplace(int $wardrobeItemId): void
    {
        $this->replacingId = $this->ownedItem($wardrobeItemId)->id;
        $this->reset('replacement');
    }

    public function cancelReplace(): void
    {
        $this->reset('replacingId', 'replacement');
    }

    public function replace(): void
    {
        $this->validate([
            'replacement' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $item = $this->ownedItem((int) $this->replacingId);
        $path = $this->replacement->store('wardrobe/'.$item->user_id, 'local');
        $previousPath = $item->image_path;

        $item->update([
            'image_path' => $path,
            'original_filename' => Str::limit($this->replacement->getClientOriginalName(), 255, ''),
            'analysis_status' => AnalysisStatus::Pending,
            'category' => null,
            'primary_color' => null,
            'secondary_color' => null,
            'pattern' => null,
            'style' => null,
            'analysis' => null,
            'analyzed_at' => null,
        ]);

        Storage::disk('local')->delete($previousPath);
        AnalyzeWardrobeItem::dispatch($item->id, $item->image_path);
        $this->reset('replacingId', 'replacement');
        unset($this->items);
        Flux::toast(variant: 'success', text: __('Photo replaced. ClosetMatch is analyzing it again.'));
    }

    public function delete(int $wardrobeItemId): void
    {
        $item = $this->ownedItem($wardrobeItemId);

        if ($item->outfits()->where('is_saved', true)->exists()) {
            throw ValidationException::withMessages([
                'item' => 'Remove the saved outfits that use this item before deleting it.',
            ]);
        }

        $path = $item->image_path;

        foreach ($item->outfits()->where('is_saved', false)->get() as $outfit) {
            $outfit->delete();
        }

        $item->delete();
        Storage::disk('local')->delete($path);
        unset($this->items);
        Flux::toast(variant: 'success', text: __('Clothing removed.'));
    }

    public function retryAnalysis(int $wardrobeItemId): void
    {
        $item = $this->ownedItem($wardrobeItemId);

        if ($item->analysis_status !== AnalysisStatus::Failed) {
            return;
        }

        $item->update(['analysis_status' => AnalysisStatus::Pending]);
        AnalyzeWardrobeItem::dispatch($item->id, $item->image_path);
        unset($this->items);
    }

    protected function ownedItem(int $wardrobeItemId): WardrobeItem
    {
        return WardrobeItem::query()
            ->whereKey($wardrobeItemId)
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

<div class="flex flex-col gap-6" @if ($this->isAnalyzing) wire:poll.3s @endif>
    <div class="flex flex-col gap-2">
        <flux:heading size="xl">{{ __('Closet') }}</flux:heading>
        <flux:text>{{ __('Add up to 10 photos of clothes you already own.') }}</flux:text>
    </div>

    <flux:error name="item" />
    <flux:error name="photo" />

    @if ($this->items->count() < \App\Models\WardrobeItem::MaxPerUser)
        <form wire:submit="addToCloset" class="rounded-2xl border border-dashed border-zinc-300 bg-zinc-50 p-4 dark:border-zinc-600 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                <label class="relative flex aspect-[3/4] w-full max-w-40 cursor-pointer items-center justify-center overflow-hidden rounded-xl bg-white dark:bg-zinc-800">
                    <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="sr-only" data-test="wardrobe-photo" />
                    @if ($photo && method_exists($photo, 'isPreviewable') && $photo->isPreviewable())
                        <img src="{{ $photo->temporaryUrl() }}" alt="{{ __('Selected clothing preview') }}" class="size-full object-contain" />
                    @else
                        <span class="px-3 text-center text-sm text-zinc-500">{{ __('Choose a photo') }}</span>
                    @endif
                </label>
                <div class="flex flex-1 flex-col gap-3">
                    <flux:heading size="lg">{{ __('Upload a piece') }}</flux:heading>
                    <flux:text>{{ $this->items->count() }} / {{ \App\Models\WardrobeItem::MaxPerUser }} · JPG, PNG, or WebP up to 5 MB</flux:text>
                    <div class="flex items-center gap-3">
                        <flux:button type="submit" variant="primary" data-test="wardrobe-upload">{{ __('Add to closet') }}</flux:button>
                        <flux:text wire:loading wire:target="photo,addToCloset">{{ __('Working…') }}</flux:text>
                    </div>
                </div>
            </div>
        </form>
    @else
        <flux:callout variant="warning" heading="{{ __('Closet is full') }}" text="{{ __('Remove or replace a photo before adding another. The limit is 10 items.') }}" />
    @endif

    @if ($this->items->isEmpty())
        <div class="rounded-2xl border border-zinc-200 px-6 py-16 text-center dark:border-zinc-700">
            <flux:heading size="lg">{{ __('Your closet is empty') }}</flux:heading>
            <flux:text class="mt-2">{{ __('Start with a shirt, trousers, a dress, or shoes.') }}</flux:text>
        </div>
    @else
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
            @foreach ($this->items as $item)
                <article wire:key="wardrobe-item-{{ $item->id }}" class="flex flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                    <img src="{{ $item->imageUrl() }}" alt="{{ $item->original_filename }}" class="aspect-[3/4] w-full bg-zinc-100 object-contain dark:bg-zinc-800" />
                    <div class="flex flex-1 flex-col gap-3 p-3">
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($item->analysis_status === \App\Enums\AnalysisStatus::Completed)
                                <flux:badge>{{ $item->category?->label() }}</flux:badge>
                                <flux:badge color="zinc">{{ str($item->primary_color)->title() }}</flux:badge>
                            @elseif ($item->analysis_status === \App\Enums\AnalysisStatus::Failed)
                                <flux:badge color="red">{{ is_string($item->analysis['error'] ?? null) ? __('Not clothing') : __('Analysis failed') }}</flux:badge>
                            @else
                                <flux:badge color="amber">{{ __('Analyzing') }}</flux:badge>
                            @endif
                        </div>
                        @if ($item->analysis_status === \App\Enums\AnalysisStatus::Completed)
                            <flux:text class="text-xs">{{ str($item->pattern)->title() }} · {{ $item->style?->label() }}</flux:text>
                        @elseif (is_string($item->analysis['error'] ?? null))
                            <flux:text class="text-xs">{{ $item->analysis['error'] }}</flux:text>
                        @endif

                        @if ($replacingId === $item->id)
                            <form wire:submit="replace" class="flex flex-col gap-2">
                                <input type="file" wire:model="replacement" accept="image/jpeg,image/png,image/webp" data-test="wardrobe-replacement" />
                                @if ($replacement && method_exists($replacement, 'isPreviewable') && $replacement->isPreviewable())
                                    <img src="{{ $replacement->temporaryUrl() }}" alt="{{ __('Replacement preview') }}" class="aspect-[3/4] w-full rounded-lg object-contain" />
                                @endif
                                <flux:error name="replacement" />
                                <div class="flex gap-2">
                                    <flux:button type="submit" size="sm" variant="primary">{{ __('Save photo') }}</flux:button>
                                    <flux:button type="button" size="sm" variant="ghost" wire:click="cancelReplace">{{ __('Cancel') }}</flux:button>
                                </div>
                            </form>
                        @else
                            <div class="mt-auto flex flex-wrap gap-2">
                                <flux:button size="sm" variant="ghost" wire:click="prepareReplace({{ $item->id }})">{{ __('Replace') }}</flux:button>
                                @if ($item->analysis_status === \App\Enums\AnalysisStatus::Failed)
                                    <flux:button size="sm" variant="ghost" wire:click="retryAnalysis({{ $item->id }})">{{ __('Retry') }}</flux:button>
                                @endif
                                <flux:button size="sm" variant="danger" wire:click="delete({{ $item->id }})" wire:confirm="{{ __('Remove this item from your closet?') }}">{{ __('Remove') }}</flux:button>
                            </div>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>
