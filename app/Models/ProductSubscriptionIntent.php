<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductSubscriptionIntent extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'user_id',
        'plan_id',
        'product_id',
        'variant_id',
        'address_id',
        'billing_address_id',
        'cf_sub_reference',
        'cashfree_subscription_id',
        'cashfree_plan_id',
        'subscription_session_id',
        'payment_session_id',
        'auth_url',
        'status',
        'gateway_status',
        'failure_reason',
        'month_1_price',
        'recurring_price',
        'payload_snapshot',
        'product_subscription_id',
        'expires_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload_snapshot' => 'array',
            'month_1_price' => 'decimal:2',
            'recurring_price' => 'decimal:2',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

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

    public function productSubscription(): BelongsTo
    {
        return $this->belongsTo(ProductSubscription::class, 'product_subscription_id');
    }
}
