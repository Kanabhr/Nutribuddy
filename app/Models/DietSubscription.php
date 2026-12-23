<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use App\Models\Nutrition\Child;
use App\Services\Nutrition\DietGstService;

class DietSubscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'child_id',
        'subscription_plan_id',
        'model',
        'status',
        'paused_by',
        'payment_status',
        'razorpay_order_id',
        'razorpay_payment_id',
        'amount_paid',
        'plans_remaining',
        'starts_at',
        'expires_at',
        'cancelled_at',
        'renewed_from_id',
    ];

    protected static function booted(): void
    {
        static::creating(fn (DietSubscription $subscription) => DietGstService::stamp($subscription));
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'amount_paid' => 'decimal:2',
            'gst_rate' => 'decimal:2',
            'plans_remaining' => 'integer',
        ];
    }

    /**
     * A subscription that currently grants access:
     * active, paid (or free), and not expired. Free plans have expires_at = null.
     */
    public function scopeUsable($query)
    {
        return $query->where('status', 'active')
            ->whereIn('payment_status', ['paid', 'free'])
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    /**
     * Subscriptions that hold a child slot (active or temporarily paused, not expired).
     * Used to prevent duplicate purchases on a paused plan and ensure upgrades cancel paused mandates.
     */
    public function scopeHolding($query)
    {
        return $query->whereIn('status', ['active', 'paused'])
            ->whereIn('payment_status', ['paid', 'free'])
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    /**
     * Paid subscriptions eligible for monthly chart rollover or check-in chart updates:
     * - Active paid subscriptions (not expired), OR
     * - Cancelled paid subscriptions whose upfront paid term (e.g. 3-month / 1-year)
     *   has not expired yet (expires_at > now()). Superseded checks happen per row.
     */
    public function scopeChartEligible($query)
    {
        return $query->where('payment_status', 'paid')
            ->where(function ($q) {
                $q->where(function ($active) {
                    $active->where('status', 'active')
                        ->where(fn ($e) => $e->whereNull('expires_at')->orWhere('expires_at', '>', now()));
                })->orWhere(function ($cancelled) {
                    $cancelled->where('status', 'cancelled')
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '>', now());
                });
            });
    }

    /**
     * True when this cancelled subscription still has paid time left and has NOT
     * been superseded by a newer holding or non-expired subscription for the same child.
     */
    public function isCancelledWithRemainingPaidTerm(): bool
    {
        if ($this->status !== 'cancelled' || $this->payment_status !== 'paid') {
            return false;
        }
        if (! $this->expires_at || $this->expires_at->lte(now())) {
            return false;
        }
        if (! $this->child_id) {
            return true;
        }

        $hasActiveOrPaused = self::query()
            ->where('user_id', $this->user_id)
            ->where('child_id', $this->child_id)
            ->where('id', '!=', $this->id)
            ->holding()
            ->exists();

        if ($hasActiveOrPaused) {
            return false;
        }

        $hasNewerPaid = self::query()
            ->where('user_id', $this->user_id)
            ->where('child_id', $this->child_id)
            ->where('id', '>', $this->id)
            ->where('payment_status', 'paid')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();

        return ! $hasNewerPaid;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }

    public function subscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(DietSubscription::class, 'renewed_from_id');
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(DietSubscription::class, 'renewed_from_id');
    }

    public function nutritionLead(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(NutritionLead::class);
    }

    public static function supportsPausedByColumn(): bool
    {
        try {
            return Schema::hasColumn((new static())->getTable(), 'paused_by');
        } catch (\Throwable) {
            return false;
        }
    }
}
