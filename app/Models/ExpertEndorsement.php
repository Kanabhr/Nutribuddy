<?php

namespace App\Models;

use App\Support\ExpertEndorsementConfig;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpertEndorsement extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'name',
        'credentials',
        'quote',
        'video_label',
        'video_url',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getIsUploadedVideoAttribute(): bool
    {
        return ExpertEndorsementConfig::isStoredVideoPath($this->video_url);
    }

    /**
     * @return array{type: 'youtube'|'video'|'external', embed_url?: string, src?: string, url?: string}|null
     */
    public function getVideoMediaAttribute(): ?array
    {
        return ExpertEndorsementConfig::resolveVideoMedia($this->video_url);
    }
}
