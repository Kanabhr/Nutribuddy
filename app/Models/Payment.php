<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'order_return_id',
        'checkout_intent_id',
        'subscription_id',
        'provider',
        'transaction_type',
        'payment_type',
        'status',
        'currency',
        'amount',
        'gateway_order_id',
        'gateway_payment_id',
        'gateway_refund_id',
        'merchant_refund_id',
        'invoice_number',
        'gateway_signature',
        'gateway_payload',
        'notes',
        'failure_reason',
        'initiated_by',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'gateway_payload' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderReturn(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class);
    }

    public function checkoutIntent(): BelongsTo
    {
        return $this->belongsTo(CheckoutIntent::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    public function refundLogs(): HasMany
    {
        return $this->hasMany(RefundApiLog::class)->orderByDesc('created_at')->orderByDesc('id');
    }
}
