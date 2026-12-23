<?php

namespace App\Http\Controllers\Admin\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\System\UpdateAuthSettingsRequest;
use App\Http\Requests\Admin\System\UpdateGeneralSettingsRequest;
use App\Http\Requests\Admin\System\UpdateInvoiceSettingsRequest;
use App\Http\Requests\Admin\System\UpdatePaymentGatewaySettingsRequest;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Services\Checkout\StateCityService;
use App\Services\Ecommerce\InvoiceCompanyProfile;
use App\Services\Ecommerce\InvoiceNumberService;
use App\Services\Notifications\AiSensyService;
use App\Services\Payments\CashfreePaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class GeneralSettingController extends Controller
{
    public function index(): View
    {
        $settings = [
            'site_name' => (string) Setting::get('site_name', 'NutriBuddy'),
            'website_url' => (string) Setting::get('website_url', config('app.url', 'https://nutribuddy.in')),
            'meta_description' => (string) Setting::get('meta_description', 'Your Health Partner - Premium Nutrition & Wellness Store'),
            'meta_keywords' => (string) Setting::get('meta_keywords', 'nutrition, wellness, health, supplements'),
            'custom_head_css' => (string) Setting::get('custom_head_css', ''),
            'custom_head_scripts' => (string) Setting::get('custom_head_scripts', ''),
            'custom_body_scripts' => (string) Setting::get('custom_body_scripts', ''),
        ];

        return view('admin.system.settings.general', compact('settings'));
    }

    public function update(UpdateGeneralSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        foreach ($validated as $key => $value) {
            Setting::set($key, $value ?? '', 'general');
        }

        return back()->with('success', 'Settings updated successfully.');
    }

    public function invoiceSettings(InvoiceNumberService $invoiceNumberService): View
    {
        $resolved = InvoiceCompanyProfile::resolve();

        $settings = [
            'company_name' => $resolved['companyName'] ?? '',
            'store_state' => $resolved['sellerState'] ?: 'Gujarat',
            'gst_number' => (string) Setting::get('gst_number', ''),
            'pan_number' => (string) Setting::get('pan_number', ''),
            'cin_number' => (string) Setting::get('cin_number', ''),
            'invoice_prefix' => (string) Setting::get('invoice_prefix', ''),
            'invoice_next_number' => (string) Setting::get('invoice_next_number', ''),
            'invoice_preview' => $invoiceNumberService->previewNextInvoiceNumber(),
            'default_tax_rate_id' => (string) Setting::get('default_tax_rate_id', ''),
            'diet_plan_gst_rate' => (string) Setting::get('diet_plan_gst_rate', ''),
        ];

        $inheritedContact = [
            'phone' => $resolved['companyPhone'] ?? '',
            'email' => $resolved['companyEmail'] ?? '',
            'address' => $resolved['companyAddress'] ?? '',
            'website' => $resolved['companyWebsite'] ?? '',
        ];

        $states = app(StateCityService::class)->checkoutStates();
        $taxRates = TaxRate::where('is_active', true)->orderBy('sort_order')->orderBy('rate')->get(['id', 'name', 'code', 'rate']);

        return view('admin.system.settings.invoice', compact('settings', 'inheritedContact', 'states', 'taxRates'));
    }

    public function updateInvoiceSettings(UpdateInvoiceSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        foreach ($validated as $key => $value) {
            Setting::set($key, $value ?? '', 'general');
        }

        return back()->with('success', 'Company & Invoice settings updated successfully.');
    }

    public function paymentGateways(): View
    {
        $settings = [
            'razorpay_enabled' => Setting::get('razorpay_enabled', config('services.razorpay.key_id') ? '1' : '0'),
            'razorpay_env' => Setting::get('razorpay_env', 'sandbox'),
            'cashfree_enabled' => Setting::get('cashfree_enabled', config('services.cashfree.app_id') ? '1' : '0'),
            'cashfree_env' => Setting::get('cashfree_env', CashfreePaymentService::resolveEnvironment()),
            'cod_enabled' => Setting::get('cod_enabled', '1'),
            'cod_otp_enabled' => Setting::get('cod_otp_enabled', '1'),
            // R9 / R10
            'cod_fee' => Setting::get('cod_fee', 0),
            'cod_fee_threshold' => Setting::get('cod_fee_threshold', 0),
            'cod_limit' => Setting::get('cod_limit', 5000),
            'free_shipping_threshold' => Setting::get('free_shipping_threshold', 500),
            'flat_shipping_fee' => Setting::get('flat_shipping_fee', 0),
            'free_shipping_threshold_basis' => Setting::get('free_shipping_threshold_basis', 'subtotal'),
            'online_switch_discount_enabled' => Setting::get('online_switch_discount_enabled', '0'),
            'online_switch_discount_type' => Setting::get('online_switch_discount_type', 'flat'),
            'online_switch_discount_amount' => Setting::get('online_switch_discount_amount', 20),
        ];

        return view('admin.system.settings.payment-gateways', compact('settings'));
    }

    public function updatePaymentGateways(UpdatePaymentGatewaySettingsRequest $request): RedirectResponse
    {
        if ($request->has('gateway') && $request->input('gateway') === 'razorpay') {
            $validated = $request->validated();
            Setting::set('razorpay_enabled', $request->has('razorpay_enabled') ? '1' : '0', 'payment');
            Setting::set('razorpay_env', $validated['razorpay_env'], 'payment');
        } elseif ($request->has('gateway') && $request->input('gateway') === 'cashfree') {
            $validated = $request->validated();
            Setting::set('cashfree_enabled', $request->has('cashfree_enabled') ? '1' : '0', 'payment');
            Setting::set('cashfree_env', $validated['cashfree_env'], 'payment');
        } elseif ($request->has('gateway') && $request->input('gateway') === 'cod') {
            Setting::set('cod_enabled', $request->has('cod_enabled') ? '1' : '0', 'payment');
            Setting::set('cod_otp_enabled', $request->has('cod_otp_enabled') ? '1' : '0', 'payment');
            $this->saveCodPricingSettings($request);
        } else {
            // General bulk update
            Setting::set('razorpay_enabled', $request->has('razorpay_enabled') ? '1' : '0', 'payment');
            Setting::set('razorpay_env', $request->input('razorpay_env', 'sandbox'), 'payment');
            Setting::set('cashfree_enabled', $request->has('cashfree_enabled') ? '1' : '0', 'payment');
            Setting::set('cashfree_env', $request->input('cashfree_env', 'sandbox'), 'payment');
            Setting::set('cod_enabled', $request->has('cod_enabled') ? '1' : '0', 'payment');
            Setting::set('cod_otp_enabled', $request->has('cod_otp_enabled') ? '1' : '0', 'payment');
            $this->saveCodPricingSettings($request);
        }

        return back()->with('success', 'Payment gateway settings updated successfully.');
    }

    /**
     * R9/R10: COD fee and online-switch discount. A setting is written only when its field was posted,
     * so the bulk-update branch never resets these values.
     */
    private function saveCodPricingSettings(UpdatePaymentGatewaySettingsRequest $request): void
    {
        if ($request->filled('cod_limit')) {
            Setting::set('cod_limit', $request->input('cod_limit'), 'payment');
        }
        if ($request->filled('cod_fee_threshold')) {
            Setting::set('cod_fee_threshold', $request->input('cod_fee_threshold'), 'payment');
        }
        if ($request->filled('cod_fee')) {
            Setting::set('cod_fee', $request->input('cod_fee'), 'payment');
        }
        if ($request->filled('free_shipping_threshold')) {
            Setting::set('free_shipping_threshold', $request->input('free_shipping_threshold'), 'payment');
        }
        if ($request->filled('flat_shipping_fee')) {
            Setting::set('flat_shipping_fee', $request->input('flat_shipping_fee'), 'payment');
        }
        if ($request->filled('free_shipping_threshold_basis')) {
            Setting::set('free_shipping_threshold_basis', $request->input('free_shipping_threshold_basis'), 'payment');
        }
        if ($request->filled('online_switch_discount_type')) {
            Setting::set('online_switch_discount_type', $request->input('online_switch_discount_type'), 'payment');
        }
        if ($request->filled('online_switch_discount_amount')) {
            Setting::set('online_switch_discount_amount', $request->input('online_switch_discount_amount'), 'payment');
        }
        if ($request->has('online_switch_discount_enabled')) {
            Setting::set('online_switch_discount_enabled', $request->boolean('online_switch_discount_enabled') ? '1' : '0', 'payment');
        }
    }

    public function authSettings(): View
    {
        $settings = [
            'phone_login_enabled' => Setting::get('phone_login_enabled', '1'),
            'aisensy_otp_campaign' => Setting::get(AiSensyService::SETTING_OTP_CAMPAIGN, ''),
            'google_login_enabled' => Setting::get('google_login_enabled', '0'),
            'google_client_id' => Setting::get('google_client_id', ''),
            'google_client_secret' => Setting::get('google_client_secret', ''),
        ];

        return view('admin.system.settings.auth', compact('settings'));
    }

    public function updateAuthSettings(UpdateAuthSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Setting::set('phone_login_enabled', $request->has('phone_login_enabled') ? '1' : '0', 'auth');
        Setting::set('google_login_enabled', $request->has('google_login_enabled') ? '1' : '0', 'auth');
        Setting::set('google_client_id', $validated['google_client_id'] ?? '', 'auth');
        Setting::set('google_client_secret', $validated['google_client_secret'] ?? '', 'auth');

        return back()->with('success', 'Authentication settings updated successfully.');
    }
}
