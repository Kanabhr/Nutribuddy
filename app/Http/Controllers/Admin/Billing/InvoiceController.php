<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Exports\Invoices\InvoicesSummaryExport;
use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Admin\ResourceWritesDisabled;
use App\Http\Controllers\Controller;
use App\Models\CreditNote;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InvoiceController extends Controller
{
    use ResourceIndexFallbacks;
    use ResourceWritesDisabled;

    /**
     * Display a listing of the invoices.
     */
    public function index(Request $request)
    {
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        $orders = $this->filteredInvoices($request)
            ->with('creditNotes')
            ->paginate(10)
            ->withQueryString();

        return view('admin.billing.invoices.index', [
            'orders' => $orders,
            'products' => Product::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'fromDate' => $fromDate,
            'toDate' => $toDate,
        ]);
    }

    /**
     * Export invoice summary in Excel.
     */
    public function export(Request $request): BinaryFileResponse
    {
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        $orders = $this->filteredInvoices($request)
            ->with(['items.product:id,name,sku,hsn_code', 'items.productVariant:id,name'])
            ->get();

        // Credit notes belong to the month they are issued in, not the month of the invoice.
        $creditNotes = CreditNote::with('order')
            ->whereHas('order', fn (Builder $q) => $this->applyFilters($q, $request))
            ->when($fromDate, fn ($q) => $q->whereDate('issued_at', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('issued_at', '<=', $toDate))
            ->orderBy('id')
            ->get();

        $filename = 'invoice-summary-'.now()->format('Y-m-d-His').'.xlsx';

        return Excel::download(new InvoicesSummaryExport($orders, [
            'search' => $request->input('search'),
            'payment_status' => $request->input('payment_status'),
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ], $creditNotes), $filename);
    }

    /**
     * Display the specified resource.
     */
    public function show(Order $invoice)
    {
        $invoice->load(['user', 'items.product.images', 'items.productVariant', 'coupon', 'payments', 'creditNotes']);

        return view('admin.billing.invoices.show', ['order' => $invoice]);
    }

    /** Every issued number is listed, cancelled ones included, so the series has no unexplained gaps. */
    private function filteredInvoices(Request $request): Builder
    {
        $invoiceDate = DB::raw('DATE(COALESCE(invoice_issued_at, placed_at, created_at))');

        return $this->applyFilters(Order::query()->whereNotNull('invoice_number'), $request)
            ->when($request->input('from_date'), fn ($q, $date) => $q->where($invoiceDate, '>=', $date))
            ->when($request->input('to_date'), fn ($q, $date) => $q->where($invoiceDate, '<=', $date))
            ->orderByRaw('COALESCE(invoice_issued_at, placed_at, created_at) DESC')
            ->latest('id');
    }

    private function applyFilters(Builder $query, Request $request): Builder
    {
        return $query
            ->when($request->search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('order_number', 'like', "%{$search}%")
                        ->orWhere('invoice_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_email', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->payment_status))
            ->when($request->filled('product_id'), fn ($q) => $q->whereHas('items', fn ($items) => $items->where('product_id', $request->product_id)));
    }
}
