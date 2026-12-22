<?php

namespace Tests\Unit;

use App\Models\Setting;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Tests\TestCase;

/** COD fee is non-taxable (`cod_fee_tax` is always 0.0) and respects `cod_fee_threshold` (`<= threshold`). */
class CodFeeGstTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $p = new ReflectionProperty(Setting::class, 'cachedValues');
        $p->setAccessible(true);
        $p->setValue(null, []);
    }

    private function adjust(string $method, float $total = 1000): array
    {
        return app(PricingService::class)->applyPaymentMethodAdjustments(['grand_total' => $total], $method, false);
    }

    public function test_cod_fee_never_carries_gst_even_if_legacy_percent_setting_exists(): void
    {
        Setting::set('cod_fee', 40, 'payment');
        Setting::set('cod_fee_gst_percent', 18, 'payment');

        $r = $this->adjust('cod');

        $this->assertEquals(40.0, $r['cod_fee']);
        $this->assertSame(0.0, $r['cod_fee_tax']);
        $this->assertEquals(1040, $r['grand_total']);
    }

    public function test_online_payment_has_no_fee_and_no_fee_tax(): void
    {
        Setting::set('cod_fee', 40, 'payment');
        $r = $this->adjust('cashfree');

        $this->assertSame(0.0, $r['cod_fee']);
        $this->assertSame(0.0, $r['cod_fee_tax']);
        $this->assertEquals(1000, $r['grand_total']);
    }

    public function test_cod_fee_threshold_applies_at_or_below_threshold_and_waives_above(): void
    {
        Setting::set('cod_fee', 40, 'payment');
        Setting::set('cod_fee_threshold', 1000, 'payment');

        $atThreshold = $this->adjust('cod', 1000);
        $this->assertEquals(40.0, $atThreshold['cod_fee']);
        $this->assertEquals(1040.0, $atThreshold['grand_total']);

        $aboveThreshold = $this->adjust('cod', 1000.01);
        $this->assertSame(0.0, $aboveThreshold['cod_fee']);
        $this->assertEquals(1000.0, $aboveThreshold['grand_total']);
        $this->assertEquals(-0.01, $aboveThreshold['round_off']);
    }

    public function test_cod_limit_is_checked_before_fee_is_applied(): void
    {
        Setting::set('cod_fee', 40, 'payment');
        $r = $this->adjust('cod', 5000);
        $this->assertFalse($r['cod_limit_exceeded']);
        $this->assertEquals(5040, $r['grand_total']);
    }
}
