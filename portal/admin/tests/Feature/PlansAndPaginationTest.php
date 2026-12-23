<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Api\Api;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlansAndPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_three_plans_are_public_and_the_seeder_is_repeatable(): void
    {
        $this->artisan('platform:sample-plans')->assertSuccessful();
        $this->artisan('platform:sample-plans')->assertSuccessful();
        $this->assertSame(3, DB::table('subscription_plans')->where('active', true)->count());
        $page = $this->getJson('/api/v1/plans', [Api::PAGE_HEADER => '1'])->assertOk()->assertJsonPath('view', 'platform::plans-public');
        $this->assertCount(3, $page->json()['data']['v']['plans']['v']);
    }

    public function test_pager_shows_range_numbers_and_ellipsis(): void
    {
        $pager = new LengthAwarePaginator(range(41, 50), 120, 10, 5, ['path' => '/lawyers']);
        $html = view('platform::partials.pager', ['pager' => $pager])->render();
        $this->assertStringContainsString('Showing 41–50 of 120', $html);
        $this->assertStringContainsString('aria-current="page">5<', $html);
        $this->assertStringContainsString('href="/lawyers?page=4"', $html);
        $this->assertStringContainsString('href="/lawyers?page=12"', $html);
        $this->assertStringContainsString('…', $html);
        $single = view('platform::partials.pager', ['pager' => new LengthAwarePaginator([1, 2], 2, 10, 1, ['path' => '/x'])])->render();
        $this->assertStringContainsString('Showing 1–2 of 2', $single);
        $this->assertStringContainsString('aria-disabled="true">Next ›', $single);
    }
}
