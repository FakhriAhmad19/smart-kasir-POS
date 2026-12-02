<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_login_page_returns_successful_response(): void
    {
        $this->get('/login')->assertStatus(200);
    }

    public function test_dashboard_renders_successfully(): void
    {
        $this->seed();
        $owner = $this->demoUser('owner@smartkasir.com');
        $this->actingAs($owner)->get('/dashboard')->assertStatus(200);
    }

    public function test_categories_page_renders_successfully(): void
    {
        $this->seed();
        $admin = $this->demoUser('admin@smartkasir.com');
        $this->actingAs($admin)->get('/categories')->assertStatus(200);
    }

    public function test_products_pages_render_successfully(): void
    {
        $this->seed();
        $admin = $this->demoUser('admin@smartkasir.com');
        $this->actingAs($admin)->get('/products')->assertStatus(200);
        $this->actingAs($admin)->get('/products/create')->assertStatus(200);
    }

    public function test_reports_pages_render_successfully(): void
    {
        $this->seed();
        $owner = $this->demoUser('owner@smartkasir.com');
        $this->actingAs($owner)->get('/reports')->assertStatus(200);
        $this->actingAs($owner)->get('/reports/reconciliation')->assertStatus(200);
    }

    public function test_owner_only_monitors_and_has_no_operational_menus(): void
    {
        $this->seed();
        $owner = $this->demoUser('owner@smartkasir.com');

        foreach (['/dashboard', '/reports', '/reports/reconciliation', '/users', '/settings'] as $page) {
            $this->actingAs($owner)->get($page)->assertOk();
        }

        $operational = [
            '/pos', '/waiter', '/tickets/barista', '/tickets/kitchen', '/shifts',
            '/products', '/modifiers', '/categories', '/tables', '/raw-materials',
            '/stock-ins', '/adjustments', '/expenses',
        ];
        foreach ($operational as $page) {
            $this->actingAs($owner)->get($page)->assertForbidden();
        }

        $sidebar = $this->actingAs($owner)->get('/dashboard')->assertOk();
        foreach (['/pos', '/waiter', '/tickets/kitchen', '/shifts', '/products', '/stock-ins', '/expenses'] as $page) {
            $sidebar->assertDontSee('href="' . url($page) . '"', false);
        }
        $sidebar->assertSee('href="' . url('/reports') . '"', false);
    }
}
