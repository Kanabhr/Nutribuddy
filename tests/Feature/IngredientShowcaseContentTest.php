<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IngredientShowcaseContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_showcase_uses_algal_dha_and_shankhapushpi(): void
    {
        $this->assertFileExists(public_path('img/Algal.png'));
        $this->assertFileExists(public_path('img/Shankhapushpi.png'));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<img class="image-big" src="img/Algal.png" alt="Algal DHA"', false)
            ->assertSee('<h3 class="ing-name">Algal DHA</h3>', false)
            ->assertDontSee('<h3 class="ing-name">Ashwagandha</h3>', false)
            ->assertSee('<button class="itab" data-ing="4"> <img src="img/Shankhapushpi.png" alt=""> Shankhapushpi</button>', false)
            ->assertSee('<img class="image-big" src="img/Shankhapushpi.png" alt="Shankhapushpi">', false)
            ->assertSee('<h3 class="ing-name">Shankhapushpi</h3>', false)
            ->assertDontSee('<h3 class="ing-name">Flaxseed Oil</h3>', false)
            ->assertSee('data-ing="7"', false)
            ->assertSee('img/mulethi.png', false)
            ->assertSee('<h3 class="ing-name">Mulethi</h3>', false)
            ->assertSee('data-ing="8"', false)
            ->assertSee('img/veggi.png', false)
            ->assertSee('<h3 class="ing-name">Vegetable Extract</h3>', false)
            ->assertSee('home-ing-tabs-wrapper', false)
            ->assertSee('data-home-ing-nav="prev"', false)
            ->assertSee('data-home-ing-nav="next"', false);
    }

    public function test_ingredients_page_view_uses_algal_dha_and_shankhapushpi(): void
    {
        $this->assertFileExists(public_path('img/Algal.png'));
        $this->assertFileExists(public_path('img/vitamin.webp'));
        $this->assertFileExists(public_path('img/kantkari.png'));
        $this->assertFileExists(public_path('img/vasa.png'));
        $this->assertFileExists(public_path('img/pudina.png'));
        $this->assertFileExists(public_path('img/pectin.png'));
        $this->assertFileExists(public_path('img/vanksha.png'));

        $view = file_get_contents(resource_path('views/frontend/storefront/pages/ingredients.blade.php'));

        $this->assertIsString($view);
        $this->assertStringContainsString('src="img/Algal.png" alt="Algal DHA"', $view);
        $this->assertStringContainsString('<h3 class="ing-name">Algal DHA</h3>', $view);
        $this->assertStringNotContainsString('<h3 class="ing-name">Ashwagandha</h3>', $view);
        $this->assertStringContainsString('data-ing="4"> <img src="img/Shankhapushpi.png"', $view);
        $this->assertStringContainsString('src="img/Shankhapushpi.png" alt="Shankhapushpi"', $view);
        $this->assertStringContainsString('<h3 class="ing-name">Shankhapushpi</h3>', $view);
        $this->assertStringNotContainsString('<h3 class="ing-name">Flaxseed Oil</h3>', $view);
        $this->assertStringContainsString('data-ing="5"> <img src="img/vitamin.webp"', $view);
        $this->assertStringContainsString('src="img/vitamin.webp" alt="Vitamins"', $view);
        $this->assertStringNotContainsString('img/vitamins.jpg', $view);
        $this->assertStringNotContainsString('img/vitamins.webp', $view);
        $this->assertStringContainsString('data-ing="9"> <img src="img/kantkari.png"', $view);
        $this->assertStringContainsString('src="img/kantkari.png" alt="Kantkari Extract"', $view);
        $this->assertStringContainsString('<h3 class="ing-name">Kantkari Extract</h3>', $view);
        $this->assertStringNotContainsString('Intakari', $view);
        $this->assertStringNotContainsString('img/sabji.png', $view);
        $this->assertStringContainsString('data-ing="15"> <img src="img/vasa.png"', $view);
        $this->assertStringContainsString('src="img/vasa.png" alt="Vasa Extract"', $view);
        $this->assertStringContainsString('<h3 class="ing-name">Vasa Extract</h3>', $view);
        $this->assertStringContainsString('data-ing="16"> <img src="img/pudina.png"', $view);
        $this->assertStringContainsString('src="img/pudina.png" alt="Pudina Extract"', $view);
        $this->assertStringContainsString('<h3 class="ing-name">Pudina Extract</h3>', $view);
        $this->assertStringContainsString('data-ing="10"> <img src="img/pectin.png"', $view);
        $this->assertStringContainsString('src="img/pectin.png" alt="Pectin"', $view);
        $this->assertStringContainsString('<h3 class="ing-name">Pectin</h3>', $view);
        $this->assertStringNotContainsString('Banaphasa', $view);
        $this->assertStringNotContainsString('img/bana.webp', $view);
        $this->assertStringContainsString('data-ing="21"> <img src="img/vanksha.png"', $view);
        $this->assertStringContainsString('src="img/vanksha.png" alt="Vanksha"', $view);
        $this->assertStringContainsString('<h3 class="ing-name">Vanksha</h3>', $view);
        $this->assertStringContainsString('justify-content: flex-start', $view);
        $this->assertStringContainsString('justify-content:flex-start !important', $view);
        $this->assertStringContainsString('grid-template-columns: 1fr !important', $view);
        $this->assertStringNotContainsString('id="ing-panel-0"' . "\n" . '                style="display:grid;grid-template-columns:1fr 1fr', $view);
        $this->assertStringNotContainsString('</div>\\n', $view);
        $this->assertStringNotContainsString('minerals.webp""', $view);
    }
}
