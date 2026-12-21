<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Admin\ResourceWritesDisabled;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Ecommerce\UpdateOrderReturnRequest;
use App\Mail\ReturnStatusUpdatedMail;
use App\Models\OrderReturn;
use App\Services\Ecommerce\OrderReturnAdminService;
use App\Services\Payments\RefundProcessingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class OrderReturnController extends Controller
{
    use ResourceIndexFallbacks;
    use ResourceWritesDisabled;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $selectedStatus = trim((string) $request->input('status', ''));

        $query = OrderReturn::with([
            'order' => fn ($q) => $q->withCount('items')->with('user:id,name,email'),
            'items.orderItem.batchAllocations',
            'refundPayments',
        ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $like = "%{$search}%";
                $q->where('return_number', 'like', $like)
                    ->orWhereHas('order', function ($oq) use ($like) {
                        $oq->where('order_number', 'like', $like)
                            ->orWhere('customer_name', 'like', $like)
                            ->orWhere('customer_phone', 'like', $like)
                            ->orWhere('customer_email', 'like', $like);
                    })
                    ->orWhereHas('items.orderItem.batchAllocations', fn ($bq) => $bq->where('batch_no', 'like', $like));
            });
        }

        if ($selectedStatus !== '') {
            $query->where('status', $selectedStatus);
        }

        $returns = $query->orderBy('created_at', 'desc')->paginate(25)->withQueryString();

        $statusCounts = OrderReturn::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return view('admin.ecommerce.returns.index', [
            'returns' => $returns,
            'statusCounts' => $statusCounts,
            'totalReturnsCount' => (int) $statusCounts->sum(),
            'selectedStatus' => $selectedStatus,
            'search' => $search,
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(OrderReturn $orderReturn)
    {
        $orderReturn->load([
            'items.orderItem.product.images',
            'items.orderItem.productVariant',
            'items.orderItem.batchAllocations.componentProduct:id,name',
            'items.orderItem.batchAllocations.componentVariant:id,name,sku',
            'items.orderItem.batchAllocations.batch.manufacturingBatch:id,batch_no,is_active',
            'histories.actor:id,name,role',
            'refundLogs.initiatedBy:id,name',
            'refundPayments.initiatedBy:id,name',
            'refundInitiatedBy:id,name',
            'refundOverrideRequestedBy:id,name',
            'refundOverrideApprovedBy:id,name',
            'order.items.returnItems.returnRequest',
            'order.items.product.images',
            'order.items.productVariant',
            'order.payments',
            'order.user',
        ]);

        return view('admin.ecommerce.returns.show', compact('orderReturn'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateOrderReturnRequest $request, OrderReturn $orderReturn, OrderReturnAdminService $returns)
    {
        $validated = $request->validated();
        $orderReturn = $returns->updateStatus($orderReturn, $validated, (int) $request->user('admin')->id);

        $customerEmail = $orderReturn->order?->customer_email;
        if ($customerEmail) {
            Mail::to($customerEmail)->queue(new ReturnStatusUpdatedMail($orderReturn->fresh('order')));
        }

        $message = $orderReturn->status === 'refund_processed' && in_array(strtolower((string) $orderReturn->order?->payment_method), ['cashfree', 'razorpay'], true)
            ? 'Return marked Refund Processed and '.ucfirst((string) $orderReturn->order->payment_method).' refund queued asynchronously.'
            : ($orderReturn->refund_override_amount !== null && $orderReturn->refund_override_approved_by === null
                ? 'Return saved. Refund override of INR '.number_format((float) $orderReturn->refund_override_amount, 2).' is awaiting second-admin approval.'
                : 'Order return status updated successfully.');

        return redirect()->route('admin.ecommerce.order-returns.index')->with('success', $message);
    }

    public function approveOverride(Request $request, OrderReturn $orderReturn, OrderReturnAdminService $returns)
    {
        $updated = $returns->approveRefundOverride($orderReturn, (int) $request->user('admin')->id);

        return back()->with('success', 'Refund override of INR '.number_format((float) $updated->refund_amount, 2).' approved. You may now process the refund.');
    }

    /**
     * Manually dispatch/sync gateway refund status for a return in `refund_processed`.
     */
    public function syncRefund(Request $request, OrderReturn $orderReturn, RefundProcessingService $refunds)
    {
        $result = $refunds->syncOrProcessReturnRefund($orderReturn, (int) $request->user('admin')->id);

        if (in_array($result['status'] ?? '', ['error', 'failed'], true)) {
            return back()->with('error', (string) ($result['message'] ?? 'Unable to sync gateway refund status.'));
        }

        return back()->with('success', (string) ($result['message'] ?? 'Gateway refund status synced.'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(OrderReturn $orderReturn)
    {
        $orderReturn->delete();

        return redirect()->route('admin.ecommerce.order-returns.index')->with('success', 'Order return record deleted.');
    }
}
