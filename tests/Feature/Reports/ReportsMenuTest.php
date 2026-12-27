<?php

namespace Tests\Feature\Reports;

use App\Models\Panel;
use App\Models\User;
use App\Services\Panels\PanelAccess;
use Database\Seeders\AssignPermissionSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, AssignPermissionSeeder::class]);
    }

    private function login(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->panels()->sync([Panel::query()->where('slug', 'admin')->sole()->id]);
        $this->actingAs($user);

        return $user;
    }

    /** @return string[] */
    private function inventoryReportUrls(): array
    {
        $urls = collect(app('router')->getRoutes()->getRoutesByName())->keys()
            ->filter(fn (string $name): bool => str_starts_with($name, 'admin.inventory.reports.'))
            ->map(fn (string $name): string => route($name))->values()->all();
        $this->assertCount(13, $urls);

        return $urls;
    }

    public function test_every_inventory_report_is_on_the_reports_page_and_not_in_the_inventory_menu(): void
    {
        $this->login('admin');
        $page = $this->get(route('admin.reports.category', 'inventory'))->assertOk()->assertSee('14 reports');

        foreach ($this->inventoryReportUrls() as $url) {
            $this->assertSame(1, substr_count($page->getContent(), 'href="'.$url.'"'), $url);
        }

        $this->get(route('admin.reports.index'))->assertOk();
    }

    public function test_every_link_opens_for_the_role_that_sees_it(): void
    {
        foreach (['storemanager' => 6, 'chiefengineer' => 15, 'engineer' => 11] as $role => $count) {
            $user = $this->login($role);
            $links = app(PanelAccess::class)->reportLinks($user)['Reports'] ?? [];
            $this->assertCount($count, $links, $role);

            foreach ($links as $link) {
                $this->get($link['url'])->assertOk();
            }
        }

        $this->assertSame([], app(PanelAccess::class)->reportLinks($this->login('employee')));
        $this->assertSame([], app(PanelAccess::class)->reportLinks($this->login('admin')));
    }

    public function test_the_reports_page_lists_only_reports_the_user_may_open(): void
    {
        $this->login('salesmarketing');

        $this->get(route('admin.reports.category', 'inventory'))->assertOk()
            ->assertSee('Stocks Report')->assertDontSee('Product Ledger')->assertDontSee('Product Wise Cost');
    }
}
