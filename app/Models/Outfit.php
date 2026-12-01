<?php

namespace App\Models;

use Database\Factories\OutfitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $occasion
 * @property string|null $preferred_style
 * @property string $explanation
 * @property string $fingerprint
 * @property bool $is_saved
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'occasion',
    'preferred_style',
    'explanation',
    'fingerprint',
    'is_saved',
])]
class Outfit extends Model
{
    /** @use HasFactory<OutfitFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_saved' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_saved' => 'boolean',
        ];
    }

    /**
     * @param  array<int, int>  $wardrobeItemIds
     */
    public static function fingerprint(array $wardrobeItemIds): string
    {
        $ids = array_values(array_unique(array_map(intval(...), $wardrobeItemIds)));
        sort($ids);

        return hash('sha256', implode(',', $ids));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<WardrobeItem, $this>
     */
    public function wardrobeItems(): BelongsToMany
    {
        return $this->belongsToMany(WardrobeItem::class, 'outfit_items')
            ->withPivot('position')
            ->withTimestamps()
            ->orderByPivot('position');
    }
}
