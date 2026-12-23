<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Coupon extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'code',
        'name',
        'discount_type',
        'discount_value',
        'min_order_amount',
        'max_discount_amount',
        'usage_limit',
        'usage_limit_per_user',
        'used_count',
        'starts_at',
        'ends_at',
        'is_active',
        'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'usage_limit' => 'integer',
            'usage_limit_per_user' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    public function isCurrentlyValid(?int $userId = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->user_id !== null && $this->user_id !== $userId) {
            return false;
        }

        $now = Carbon::now();
        if ($this->starts_at && $now->lt($this->starts_at)) {
            return false;
        }

        if ($this->ends_at && $now->gt($this->ends_at)) {
            return false;
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return false;
        }

        if ($this->hasUserReachedLimit($userId)) {
            return false;
        }

        return true;
    }

    public function hasUserReachedLimit(?int $userId = null): bool
    {
        if (! $userId || $this->usage_limit_per_user === null) {
            return false;
        }

        return $this->usages()->where('user_id', $userId)->count() >= $this->usage_limit_per_user;
    }

    public function assertUsableFor(?int $userId = null): void
    {
        if (! $this->is_active || ($this->user_id !== null && $this->user_id !== $userId)) {
            abort(422, 'Invalid or expired coupon code.');
        }

        $now = Carbon::now();
        if (($this->starts_at && $now->lt($this->starts_at)) || ($this->ends_at && $now->gt($this->ends_at))) {
            abort(422, 'Invalid or expired coupon code.');
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            abort(422, 'Coupon usage limit reached.');
        }

        if ($this->hasUserReachedLimit($userId)) {
            abort(422, 'Coupon usage limit reached for this user.');
        }
    }

    public function effectiveStatus(): string
    {
        if (! $this->is_active) {
            return 'inactive';
        }

        $now = Carbon::now();
        if ($this->ends_at && $now->gt($this->ends_at)) {
            return 'expired';
        }

        if ($this->starts_at && $now->lt($this->starts_at)) {
            return 'scheduled';
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return 'exhausted';
        }

        return 'active';
    }

    /** @return array{key: string, label: string, badge_class: string} */
    public function statusMeta(): array
    {
        return match ($this->effectiveStatus()) {
            'active' => ['key' => 'active', 'label' => 'Active', 'badge_class' => 'bg-success-100 text-success-600'],
            'expired' => ['key' => 'expired', 'label' => 'Expired', 'badge_class' => 'bg-danger-100 text-danger-600'],
            'scheduled' => ['key' => 'scheduled', 'label' => 'Scheduled', 'badge_class' => 'bg-info-100 text-info-600'],
            'exhausted' => ['key' => 'exhausted', 'label' => 'Limit Reached', 'badge_class' => 'bg-warning-100 text-warning-600'],
            default => ['key' => 'inactive', 'label' => 'Inactive', 'badge_class' => 'bg-neutral-200 text-secondary-light'],
        };
    }
}
