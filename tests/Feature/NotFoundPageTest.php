<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotFoundPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_browser_route_renders_the_branded_404_page_and_navigation_links(): void
    {
        $response = $this->get('/page-that-does-not-exist');

        $response->assertNotFound()
            ->assertSee('We couldn’t find that page')
            ->assertSee('nb-not-found__card', false)
            ->assertSee('href="'.route('home').'"', false)
            ->assertSee('href="'.route('product').'"', false);
    }

    public function test_missing_product_uses_the_same_404_page(): void
    {
        $this->get('/product/product-that-does-not-exist')
            ->assertNotFound()
            ->assertSee('We couldn’t find that page')
            ->assertSee('Browse products');
    }

    public function test_json_not_found_requests_keep_the_json_error_response(): void
    {
        $this->getJson('/api/route-that-does-not-exist')
            ->assertNotFound()
            ->assertJsonStructure(['message'])
            ->assertDontSee('nb-not-found__card', false);
    }
}
