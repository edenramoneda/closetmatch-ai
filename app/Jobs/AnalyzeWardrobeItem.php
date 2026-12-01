<?php

namespace App\Jobs;

use App\Enums\AnalysisStatus;
use App\Models\WardrobeItem;
use App\Services\WardrobeAi;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class AnalyzeWardrobeItem implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(public int $wardrobeItemId, public string $imagePath) {}

    public function handle(WardrobeAi $ai): void
    {
        $item = $this->item();

        if (! $item instanceof WardrobeItem || $item->analysis_status === AnalysisStatus::Completed) {
            return;
        }

        $item->update(['analysis_status' => AnalysisStatus::Processing]);

        try {
            $image = Storage::disk('local')->get($this->imagePath);

            if (! is_string($image) || $image === '') {
                throw new RuntimeException('The clothing image could not be read.');
            }

            $mime = Storage::disk('local')->mimeType($this->imagePath);
            $result = $ai->analyze($image, is_string($mime) && str_starts_with($mime, 'image/') ? $mime : 'image/jpeg');
        } catch (RuntimeException $exception) {
            $this->markFailed($exception->getMessage() === WardrobeAi::NotClothingMessage ? $exception->getMessage() : null);

            return;
        } catch (Throwable) {
            $this->markFailed();

            return;
        }

        WardrobeItem::query()
            ->whereKey($this->wardrobeItemId)
            ->where('image_path', $this->imagePath)
            ->update([
                'analysis_status' => AnalysisStatus::Completed->value,
                'category' => $result['category']->value,
                'primary_color' => $result['primary_color'],
                'secondary_color' => $result['secondary_color'],
                'pattern' => $result['pattern'],
                'style' => $result['style']->value,
                'analysis' => json_encode($result['analysis']),
                'analyzed_at' => now(),
            ]);
    }

    private function markFailed(?string $message = null): void
    {
        $item = $this->item();

        if (! $item instanceof WardrobeItem || $item->analysis_status === AnalysisStatus::Completed) {
            return;
        }

        $item->update([
            'analysis_status' => AnalysisStatus::Failed,
            'analysis' => $message === null ? null : ['error' => $message],
        ]);
    }

    private function item(): ?WardrobeItem
    {
        return WardrobeItem::query()
            ->whereKey($this->wardrobeItemId)
            ->where('image_path', $this->imagePath)
            ->first();
    }
}
