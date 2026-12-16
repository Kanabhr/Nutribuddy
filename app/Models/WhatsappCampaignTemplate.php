<?php

namespace App\Models;

use App\Support\StorefrontCache;
use Illuminate\Database\Eloquent\Model;

class WhatsappCampaignTemplate extends Model
{
    protected $fillable = [
        'event',
        'group_name',
        'label',
        'description',
        'enabled',
        'campaign_name',
        'template_params',
        'sample_message',
        'updated_by',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'template_params' => 'array',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => StorefrontCache::forgetNotificationTemplates());
        static::deleted(fn () => StorefrontCache::forgetNotificationTemplates());
    }
}
