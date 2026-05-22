<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_home_page_returns_200(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_home_page_renders_placeholder_text(): void
    {
        $response = $this->get('/');

        $response->assertSeeText('Devilsberg Central Planning');
        $response->assertSeeText('login required');
    }
}
