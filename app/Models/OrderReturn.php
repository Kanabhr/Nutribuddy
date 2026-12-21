<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderReturn extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'return_number',
        'reason',
        'media_paths',
        'status',
        'refund_amount',
        'refund_override_amount',
        'refund_override_reason',
        'refund_override_requested_by',
        'refund_override_requested_at',
        'refund_override_approved_by',
        'refund_override_approved_at',
        'refund_payout_snapshot',
        'gateway_refund_status',
        'gateway_refund_id',
        'merchant_refund_id',
        'refund_arn',
        'refund_initiated_at',
        'refund_completed_at',
        'refund_failure_reason',
        'refund_initiated_by',
        'restock_to_batch',
        'restocked_at',
        'admin_note',
    ];

    protected $hidden = [
        'refund_payout_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'refund_amount' => 'decimal:2',
            'refund_override_amount' => 'decimal:2',
            'refund_override_requested_at' => 'datetime',
            'refund_override_approved_at' => 'datetime',
            'refund_payout_snapshot' => 'encrypted:array',
            'refund_initiated_at' => 'datetime',
            'refund_completed_at' => 'datetime',
            'restock_to_batch' => 'boolean',
            'restocked_at' => 'datetime',
            'media_paths' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function refundOverrideRequestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refund_override_requested_by');
    }

    public function refundOverrideApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refund_override_approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderReturnItem::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderReturnHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function refundLogs(): HasMany
    {
        return $this->hasMany(RefundApiLog::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function refundPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_return_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function refundInitiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refund_initiated_by');
    }

    public function getTotalQuantityAttribute(): int
    {
        return (int) $this->items->sum('quantity');
    }
}
