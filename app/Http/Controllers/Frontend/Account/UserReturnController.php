<?php

namespace App\Http\Controllers\Frontend\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\ReturnStoreRequest;
use App\Mail\ReturnRequestCustomerMail;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\User;
use App\Notifications\NewReturnNotification;
use App\Services\Ecommerce\OrderReturnService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

class UserReturnController extends Controller
{
    public function index(Request $request)
    {
        $statusFilter = strtolower(trim((string) $request->query('status', '')));

        $returns = OrderReturn::with(['order', 'items.orderItem.product', 'histories'])
            ->whereHas('order', fn ($query) => $query->where('user_id', $request->user()->id))
            ->when($statusFilter === 'pending', fn ($query) => $query->where('status', 'pending'))
            ->when($statusFilter === 'in_progress', fn ($query) => $query->whereIn('status', [
                'approved',
                'pickup_scheduled',
                'pickup_done',
                'in_transit',
                'product_received',
                'received',
                'refund_processed',
            ]))
            ->when($statusFilter === 'completed', fn ($query) => $query->where('status', 'completed'))
            ->when($statusFilter === 'rejected', fn ($query) => $query->where('status', 'rejected'))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        if ($request->wantsJson()) {
            $returns->getCollection()->each(function (OrderReturn $ret): void {
                $ret->makeHidden(['admin_note', 'refund_payout_snapshot', 'refund_failure_reason']);
                $ret->order?->makeHidden(['admin_note', 'pricing_snapshot']);
            });

            return response()->json($returns);
        }

        return view('frontend.account.returns.index', [
            'returns' => $returns,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function show(Request $request, OrderReturn $orderReturn)
    {
        $orderReturn->loadMissing('order');
        abort_unless($orderReturn->order && (int) $orderReturn->order->user_id === (int) $request->user()->id, 403);

        $orderReturn->load([
            'order.items.product',
            'items.orderItem.product',
            'items.orderItem.productVariant',
            'histories',
        ]);

        if ($request->wantsJson()) {
            $orderReturn->makeHidden(['admin_note', 'refund_payout_snapshot', 'refund_failure_reason']);
            $orderReturn->order?->makeHidden(['admin_note', 'pricing_snapshot']);

            return response()->json($orderReturn);
        }

        return view('frontend.account.returns.detail', compact('orderReturn'));
    }
    public function store(ReturnStoreRequest $request, Order $order, OrderReturnService $returns)
    {
        abort_unless((int) $order->user_id === (int) $request->user()->id, 403);
        
        if ($order->status !== 'delivered') {
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => 'Return allowed only for delivered orders.',
                ], 422);
            }

            return back()->with('error', 'Return allowed only for delivered orders.');
        }

        $validated = $request->validated();

        $result = $returns->create($order, $validated, $request->file('attachments', []));

        if (! $result['success']) {
            $message = $result['message'] ?? 'Return allowed only for delivered orders.';
            if ($request->wantsJson()) {
                $response = ['message' => $message];
                if (isset($result['errors'])) {
                    $response['errors'] = ['items' => $result['errors']];
                }
                return response()->json($response, 422);
            }

            return back()->with('error', $message);
        }

        $orderReturn = $result['return'];

        // Email to customer
        if ($request->user()->email) {
            try {
                Mail::to($request->user()->email)->queue(new ReturnRequestCustomerMail($orderReturn));
            } catch (\Exception $e) {}
        }

        // Notify admins
        try {
            $admins = User::where('role', 'admin')->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new NewReturnNotification($orderReturn->load('order')));
            }
        } catch (\Exception $e) {}

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Return request submitted successfully.',
                'return' => $orderReturn,
            ], 201);
        }

        return redirect()->route('user.orders.detail-page', $order)->with('success', 'Return request submitted successfully.');
    }
}
