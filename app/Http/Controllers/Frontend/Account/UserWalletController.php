<?php

namespace App\Http\Controllers\Frontend\Account;

use App\Http\Controllers\Controller;
use App\Models\CoinTransaction;
use App\Services\Loyalty\CoinLedgerService;
use Illuminate\Http\Request;

class UserWalletController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $typeFilter = strtolower(trim((string) $request->query('type', '')));

        $baseQuery = CoinTransaction::where('user_id', $user->id);

        $totalEarned = (int) (clone $baseQuery)
            ->where('type', 'earned')
            ->where('status', '!=', 'cancelled')
            ->sum('amount');

        $totalSpent = (int) (clone $baseQuery)
            ->where('type', 'spent')
            ->sum('amount');

        $transactions = (clone $baseQuery)
            ->with('order')
            ->when($typeFilter === 'earned', fn ($q) => $q->where('type', 'earned')->where('status', '!=', 'cancelled'))
            ->when($typeFilter === 'spent', fn ($q) => $q->where('type', 'spent'))
            ->when($typeFilter === 'pending', fn ($q) => $q->where('status', 'pending'))
            ->when($typeFilter === 'cancelled', fn ($q) => $q->where('status', 'cancelled'))
            ->latest('created_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $ledger = app(CoinLedgerService::class);
        $availableCoins = $ledger->availableBalance($user);
        $pendingCoins = $ledger->pendingBalance($user);

        return view('frontend.account.wallet', compact(
            'user',
            'transactions',
            'availableCoins',
            'pendingCoins',
            'totalEarned',
            'totalSpent',
            'typeFilter'
        ));
    }
}
