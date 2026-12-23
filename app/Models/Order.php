<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Services\Ecommerce\InvoiceNumberService;
use Carbon\CarbonInterface;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'invoice_number',
        'invoice_issued_at',
        'checkout_token',
        'user_id',
        'product_subscription_id',
        'subscription_cycle',
        'coupon_id',
        'status',
        'fulfillment_status',
        'payment_status',
        'payment_method',
        'currency',
        'coupon_code',
        'customer_name',
        'customer_email',
        'customer_phone',
        'customer_gstin',
        'shipping_name',
        'shipping_phone',
        'shipping_address_line_1',
        'shipping_address_line_2',
        'shipping_landmark',
        'shipping_city',
        'shipping_state',
        'shipping_postal_code',
        'shipping_country',
        'billing_address_id',
        'billing_same_as_shipping',
        'billing_name',
        'billing_phone',
        'billing_address_line_1',
        'billing_address_line_2',
        'billing_landmark',
        'billing_city',
        'billing_state',
        'billing_postal_code',
        'billing_country',
        'subtotal',
        'tax_total',
        'gst_total',
        'cgst_total',
        'sgst_total',
        'igst_total',
        'discount_total',
        'shipping_total',
        'grand_total',
        'pricing_snapshot',
        'customer_note',
        'admin_note',
        'cancellation_reason',
        'cancellation_note',
        'cancelled_at',
        'cancelled_by',
        'placed_at',
        'cod_verified_at',
        'coins_redeemed',
        'coin_discount',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'gst_total' => 'decimal:2',
            'cgst_total' => 'decimal:2',
            'sgst_total' => 'decimal:2',
            'igst_total' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'shipping_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'pricing_snapshot' => 'array',
            'invoice_issued_at' => 'datetime',
            'placed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cod_verified_at' => 'datetime',
            'coins_redeemed' => 'integer',
            'coin_discount' => 'decimal:2',
            'subscription_cycle' => 'integer',
            'billing_same_as_shipping' => 'boolean',
        ];
    }

    public function billingAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'billing_address_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function productSubscription(): BelongsTo
    {
        return $this->belongsTo(ProductSubscription::class, 'product_subscription_id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function batchAllocations(): HasMany
    {
        return $this->hasMany(OrderItemBatchAllocation::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class);
    }

    public function refundApiLogs(): HasMany
    {
        return $this->hasMany(RefundApiLog::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest();
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->orderBy('id');
    }

    public function getDisplayInvoiceNumberAttribute(): string
    {
        return filled($this->invoice_number) ? InvoiceNumberService::clamp($this->invoice_number) : 'Not issued yet';
    }

    /** Until a number is issued the document is only a proforma, not a tax invoice. */
    public function getInvoiceHeadingAttribute(): string
    {
        return filled($this->invoice_number) ? 'TAX INVOICE' : 'PROFORMA INVOICE';
    }

    /** Orders numbered before issue dates were stored keep showing their order date. */
    public function getInvoiceDateAttribute(): ?CarbonInterface
    {
        return $this->invoice_issued_at ?? $this->placed_at ?? $this->created_at;
    }

    /** Status printed on invoices: follows refunds, returns and cancellations, not only the payment. */
    public function getInvoiceStatusLabelAttribute(): string
    {
        $payment = strtolower((string) $this->payment_status);

        return match (true) {
            $payment === 'refunded' => 'REFUNDED',
            $payment === 'partially_refunded' => 'PARTIALLY REFUNDED',
            $payment === 'paid' && in_array($this->status, ['returned', 'cancelled'], true) => 'REFUND PENDING',
            $this->status === 'cancelled' => 'CANCELLED',
            default => strtoupper(str_replace('_', ' ', $payment)),
        };
    }

    /** Numbered but cancelled before any money came in, so no sale took place. */
    public function getIsVoidInvoiceAttribute(): bool
    {
        return $this->status === 'cancelled'
            && ! in_array(strtolower((string) $this->payment_status), ['paid', 'refunded', 'partially_refunded'], true);
    }

    public function getTransactionIdAttribute(): ?string
    {
        $capturePayments = $this->payments->filter(fn ($p) => ($p->transaction_type ?? 'capture') !== 'refund');
        $payment = $capturePayments->first(fn ($p) => ! empty($p->gateway_payment_id))
            ?? $capturePayments->last()
            ?? $this->latestPayment;

        if ($payment?->gateway_payment_id) {
            return (string) $payment->gateway_payment_id;
        }

        if ($payment?->gateway_order_id && $payment->gateway_order_id !== $this->order_number) {
            return (string) $payment->gateway_order_id;
        }

        return $this->pricing_snapshot['transaction_id']
            ?? $this->pricing_snapshot['payment_id']
            ?? $this->pricing_snapshot['cf_payment_id']
            ?? null;
    }
}
