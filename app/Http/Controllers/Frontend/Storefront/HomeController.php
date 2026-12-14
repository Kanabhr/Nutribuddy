<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Storefront\HomePageDataService;
use App\Support\HomePopupConfig;

class HomeController extends Controller
{
    public function index(HomePageDataService $homePageData)
    {
        return view('frontend.storefront.home.index', array_merge(
            $homePageData->get(),
            ['homePopup' => HomePopupConfig::resolve()]
        ));
    }
}
