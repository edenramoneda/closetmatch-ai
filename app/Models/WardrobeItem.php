<?php

namespace App\Models;

use App\Enums\AnalysisStatus;
use App\Enums\ClothingCategory;
use App\Enums\ClothingStyle;
use Database\Factories\WardrobeItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $image_path
 * @property string $original_filename
 * @property AnalysisStatus $analysis_status
 * @property ClothingCategory|null $category
 * @property string|null $primary_color
 * @property string|null $secondary_color
 * @property string|null $pattern
 * @property ClothingStyle|null $style
 * @property array<string, mixed>|null $analysis
 * @property Carbon|null $analyzed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'image_path',
    'original_filename',
    'analysis_status',
    'category',
    'primary_color',
    'secondary_color',
    'pattern',
    'style',
    'analysis',
    'analyzed_at',
])]
class WardrobeItem extends Model
{
    public const int MaxPerUser = 10;

    /** @use HasFactory<WardrobeItemFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'analysis_status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'analysis_status' => AnalysisStatus::class,
            'category' => ClothingCategory::class,
            'style' => ClothingStyle::class,
            'analysis' => 'array',
            'analyzed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<Outfit, $this>
     */
    public function outfits(): BelongsToMany
    {
        return $this->belongsToMany(Outfit::class, 'outfit_items')
            ->withPivot('position')
            ->withTimestamps();
    }

    public function imageUrl(): string
    {
        return route('wardrobe-items.image', $this);
    }
}
