<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ExpertThought extends Model
{
    public const ICON_LABELS = [
        'shield' => 'Shield (Pediatrician)',
        'apple' => 'Apple (Nutritionist)',
        'sprout' => 'Sprout (Child Development)',
        'heart' => 'Heart (Parenting & Care)',
        'brain' => 'Brain (Cognitive Health)',
        'sparkles' => 'Sparkles (Wellness)',
    ];

    protected $fillable = [
        'name',
        'role',
        'role_icon_key',
        'quote',
        'image_path',
        'sort_order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'status' => 'boolean',
        ];
    }

    /**
     * Scope query to active expert thoughts ordered for display.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    /**
     * Resolve the public URL for the expert avatar, falling back to default illustration.
     */
    public function getImageUrlAttribute(): string
    {
        return $this->image_path
            ? asset('storage/'.$this->image_path)
            : asset('img/pediatrician.png');
    }
}
