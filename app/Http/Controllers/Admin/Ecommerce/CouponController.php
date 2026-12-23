<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Marketing\CouponRequest;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Carbon;

class CouponController extends Controller
{
    use \App\Http\Controllers\Admin\ResourceIndexFallbacks;

    public function index(Request $request): View
    {
        $query = Coupon::with('user:id,name,email,phone');

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('code', 'like', "%{$term}%")
                    ->orWhere('name', 'like', "%{$term}%")
                    ->orWhereHas('user', function ($uq) use ($term) {
                        $uq->where('name', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%")
                            ->orWhere('phone', 'like', "%{$term}%");
                    });
            });
        }

        $status = trim((string) $request->input('status', ''));
        $now = Carbon::now();
        match ($status) {
            'active' => $query->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
                ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit')),
            'expired' => $query->where('is_active', true)->whereNotNull('ends_at')->where('ends_at', '<', $now),
            'scheduled' => $query->where('is_active', true)->whereNotNull('starts_at')->where('starts_at', '>', $now),
            'exhausted' => $query->where('is_active', true)->whereNotNull('usage_limit')->whereColumn('used_count', '>=', 'usage_limit'),
            'inactive' => $query->where('is_active', false),
            default => null,
        };

        $customerOptions = User::query()
            ->select(['id', 'name', 'email', 'phone'])
            ->where('role', 'customer')
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->map(fn (User $user): array => $this->formatCustomerOption($user))
            ->values();

        return view('admin.ecommerce.coupons.index', [
            'coupons' => $query->latest()->paginate(25)->withQueryString(),
            'selectedStatus' => $status,
            'customerOptions' => $customerOptions,
        ]);
    }

    public function searchCustomers(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        $idTerm = ltrim($term, '#');

        $customers = User::query()
            ->select(['id', 'name', 'email', 'phone'])
            ->where('role', 'customer')
            ->when($term !== '', function ($query) use ($term, $idTerm) {
                $query->where(function ($q) use ($term, $idTerm) {
                    $q->where('name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%")
                        ->when(ctype_digit($idTerm), fn ($idQ) => $idQ->orWhere('id', (int) $idTerm));
                });
            })
            ->orderBy('name')
            ->limit(25)
            ->get()
            ->map(fn (User $user): array => $this->formatCustomerOption($user))
            ->values();

        return response()->json(['items' => $customers]);
    }

    private function formatCustomerOption(User $user): array
    {
        $contacts = array_values(array_filter([
            $user->phone ? trim((string) $user->phone) : null,
            $user->email ? trim((string) $user->email) : null,
        ]));

        return [
            'value' => (string) $user->id,
            'text' => trim($user->name . (! empty($contacts) ? ' (' . implode(' · ', $contacts) . ')' : '')),
        ];
    }

    public function store(CouponRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);
        $validated['is_featured'] = (bool) ($validated['is_featured'] ?? false);
        $validated['starts_at'] = $this->normalizeDateInput($validated['starts_at'] ?? null, false);
        $validated['ends_at'] = $this->normalizeDateInput($validated['ends_at'] ?? null, true);

        Coupon::create($validated);

        return back()->with('success', 'Coupon created successfully.');
    }

    public function update(CouponRequest $request, Coupon $coupon): RedirectResponse
    {
        $validated = $request->validated();

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);
        $validated['is_featured'] = (bool) ($validated['is_featured'] ?? false);
        $validated['starts_at'] = $this->normalizeDateInput($validated['starts_at'] ?? null, false);
        $validated['ends_at'] = $this->normalizeDateInput($validated['ends_at'] ?? null, true);

        $coupon->update($validated);

        return back()->with('success', 'Coupon updated successfully.');
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();

        return back()->with('success', 'Coupon deleted successfully.');
    }

    private function normalizeDateInput(?string $value, bool $endOfDay = false): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        $date = Carbon::createFromFormat('Y-m-d', $value, config('app.timezone'));

        return $endOfDay ? $date->endOfDay() : $date->startOfDay();
    }
}
