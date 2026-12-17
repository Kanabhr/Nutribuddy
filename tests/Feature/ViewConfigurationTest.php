<?php

namespace Tests\Feature;

use Tests\TestCase;

class ViewConfigurationTest extends TestCase
{
    public function test_compiled_view_path_is_defined_and_view_cache_can_be_cleared(): void
    {
        $this->assertNotSame('', (string) config('view.compiled'));

        $this->artisan('view:clear')
            ->assertExitCode(0);
    }
}
