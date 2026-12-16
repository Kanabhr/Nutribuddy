<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductSubscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'plan_id',
        'product_id',
        'variant_id',
        'address_id',
        'billing_address_id',
        'shipping_address',
        'billing_same_as_shipping',
        'billing_address',
        'customer_gstin',
        'cashfree_subscription_id',
        'cf_sub_reference',
        'cashfree_plan_id',
        'subscription_session_id',
        'auth_url',
        'status',
        'cycles_completed',
        'max_cycles',
        'month_1_price',
        'recurring_price',
        'next_billing_at',
        'last_billed_at',
        'paused_at',
        'resumed_at',
        'pause_reason',
        'cancelled_at',
        'cancellation_reason',
        'last_payment_status',
        'last_payment_id',
        'last_payment_failure_reason',
    ];

    protected $casts = [
        'shipping_address' => 'array',
        'billing_address' => 'array',
        'billing_same_as_shipping' => 'boolean',
        'cycles_completed' => 'integer',
        'max_cycles' => 'integer',
        'month_1_price' => 'decimal:2',
        'recurring_price' => 'decimal:2',
        'next_billing_at' => 'datetime',
        'last_billed_at' => 'datetime',
        'paused_at' => 'datetime',
        'resumed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ProductSubscriptionPlan::class, 'plan_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'address_id');
    }

    public function billingAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'billing_address_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'product_subscription_id');
    }

    public function isActive(): bool
    {
        return in_array(strtoupper($this->status), ['ACTIVE', 'INITIALIZED'], true)
            && $this->cycles_completed < $this->max_cycles;
    }

    public function canPause(): bool
    {
        return strtoupper((string) $this->status) === 'ACTIVE'
            && $this->cycles_completed < $this->max_cycles;
    }

    public function canResume(): bool
    {
        return in_array(strtoupper((string) $this->status), ['PAUSED', 'CUSTOMER_PAUSED'], true)
            && $this->cycles_completed < $this->max_cycles;
    }

    public function canCancel(): bool
    {
        return in_array(
            strtoupper((string) $this->status),
            ['PENDING', 'INITIALIZED', 'BANK_APPROVAL_PENDING', 'ACTIVE', 'PAUSED', 'CUSTOMER_PAUSED', 'ON_HOLD'],
            true
        );
    }

    public function canRenew(): bool
    {
        return in_array(
            strtoupper((string) $this->status),
            ['COMPLETED', 'CANCELLED', 'CUSTOMER_CANCELLED', 'EXPIRED', 'FAILED'],
            true
        );
    }

    public function nextCycleAmount(): float
    {
        return $this->cycles_completed === 0
            ? (float) $this->month_1_price
            : (float) $this->recurring_price;
    }
}
