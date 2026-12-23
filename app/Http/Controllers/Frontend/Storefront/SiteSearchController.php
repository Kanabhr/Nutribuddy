<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Storefront\ProductSearchService;
use App\Services\Storefront\SiteSearchService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SiteSearchController extends Controller
{
    public function __invoke(Request $request, SiteSearchService $search): View
    {
        $raw = $request->query('q');
        $query = is_string($raw) ? trim(mb_substr($raw, 0, ProductSearchService::MAX_QUERY_LENGTH)) : '';

        return view('frontend.storefront.pages.search', ['query' => $query] + $search->search($query));
    }
}
