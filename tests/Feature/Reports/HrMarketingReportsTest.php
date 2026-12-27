<?php

namespace Tests\Feature\Reports;

use App\Livewire\Admin\Reports\TableReport;
use App\Models\Campaign;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\MarketingAudience;
use App\Models\Message;
use App\Models\Panel;
use App\Models\Payroll;
use App\Models\Project;
use App\Models\SalaryStructure;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\AssignPermissionSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HrMarketingReportsTest extends TestCase
{
    use RefreshDatabase;

    private Department $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
        $this->seed([PermissionSeeder::class, AssignPermissionSeeder::class]);
        $this->login('admin');
    }

    public function test_the_reports_are_listed_and_every_one_opens_and_exports(): void
    {
        $this->staff();
        $this->marketing();

        foreach (['hr' => 8, 'marketing' => 7] as $category => $count) {
            $page = $this->get(route('admin.reports.category', $category))->assertOk()->assertSee($count.' reports');

            foreach (config("reports.{$category}.reports") as $slug => $report) {
                $url = route("admin.reports.{$category}.{$slug}");
                $page->assertSee($url);
                $this->get($url)->assertOk()->assertSee($report['title'])->assertDontSee('No report data found');

                foreach (['excel', 'pdf'] as $format) {
                    $this->get(route('admin.reports.table.export', [$category, $slug, $format]))->assertOk()->assertDownload();
                }
            }
        }
    }

    public function test_only_people_with_the_permission_see_salaries(): void
    {
        $this->login('salesmarketing');

        $this->get(route('admin.reports.hr.salary-sheet'))->assertForbidden();
        $this->get(route('admin.reports.table.export', ['hr', 'salary-sheet', 'excel']))->assertForbidden();
        Livewire::test(TableReport::class, ['category' => 'hr', 'report' => 'salary-sheet'])->assertForbidden();
        $this->get(route('admin.reports.table.export', ['marketing', 'nothing', 'excel']))->assertNotFound();
    }

    public function test_excel_keeps_phone_numbers_and_names_as_text(): void
    {
        Employee::query()->create(['employee_id' => 'E-9', 'name' => '=1+1', 'phone' => '01700000000', 'joining_date' => '2026-01-01', 'status' => 'resigned']);

        $this->get(route('admin.reports.table.export', ['hr', 'employee-list', 'excel']))->assertOk()
            ->assertSee('mso-number-format: "\@"', false)
            ->assertSee('<td class="text">01700000000</td>', false)
            ->assertSee('<td class="text">=1+1</td>', false);
        $this->assertRow('hr', 'employee-list', ['name' => '=1+1', 'service' => '-']);
    }

    public function test_hr_figures(): void
    {
        $this->staff();

        $this->assertRow('hr', 'department-summary', ['department' => 'Sales', 'active' => '1', 'left' => '1', 'no_salary' => '0', 'salary' => '30,000.00']);
        $this->assertRow('hr', 'department-summary', ['department' => 'No department', 'active' => '1', 'no_salary' => '1', 'salary' => '0.00']);
        $this->assertRow('hr', 'employee-list', ['name' => 'Karim', 'department' => 'Sales', 'service' => '1y 5m', 'status' => 'Active']);
        $this->assertRow('hr', 'joining-exit', ['name' => 'Salma', 'event' => 'Left', 'date' => '10 Mar 2026']);
        $this->assertRow('hr', 'salary-structure', ['name' => 'Karim', 'basic' => '20,000.00', 'house_rent' => '10,000.00', 'gross' => '30,000.00', 'since' => '01 Jan 2026']);
        $this->assertRow('hr', 'salary-sheet', ['name' => 'Karim', 'net' => '29,000.00', 'paid' => '20,000.00', 'due' => '9,000.00']);
        $this->assertRow('hr', 'payroll-summary', ['month' => 'May 2026', 'employees' => '1', 'net' => '29,000.00']);
        $this->assertRow('hr', 'salary-payments', ['name' => 'Karim', 'method' => 'Advance recovery', 'paid' => '0.00', 'recovered' => '5,000.00']);
        $this->assertRow('hr', 'advance-register', ['name' => 'Karim', 'status' => 'Partly recovered', 'remaining' => '3,000.00']);

        $payments = $this->report('hr', 'salary-payments');
        $this->assertSame(['15,000.00', '5,000.00'], [$payments['footer']['paid'], $payments['footer']['recovered']]);
        $this->assertCount(2, $payments['rows'], 'A payment that is not completed yet does not count.');

        $this->assertCount(2, $this->report('hr', 'employee-list', ['department' => (string) $this->sales->id])['rows']);
        $this->assertCount(1, $this->report('hr', 'employee-list', ['employee_status' => 'resigned'])['rows']);
        $this->assertCount(3, $this->report('hr', 'employee-list', ['employee_status' => ['x'], 'department' => '999'])['rows']);
    }

    public function test_marketing_figures(): void
    {
        $this->marketing();

        $this->assertRow('marketing', 'lead-source', ['name' => 'Facebook', 'total' => '3', 'in_progress' => '1', 'won' => '1', 'lost' => '1', 'rate' => '33.3%']);
        $this->assertRow('marketing', 'lead-source', ['name' => 'No source', 'total' => '1', 'new' => '1', 'rate' => '0.0%']);
        $this->assertSame('25.0%', $this->report('marketing', 'lead-source')['footer']['rate']);
        $this->assertRow('marketing', 'project-leads', ['name' => 'Tower', 'total' => '1', 'won' => '1']);
        $this->assertSame(['May 2026', 'Jun 2026'], array_column($this->report('marketing', 'monthly-leads')['rows'], 'name'));
        $this->assertRow('marketing', 'lost-leads', ['source' => 'Facebook', 'reason' => 'Price too high']);
        $this->assertRow('marketing', 'campaign-performance', ['name' => 'Eid Offer', 'total' => '4', 'sent' => '2', 'delivered' => '1', 'failed' => '1', 'queued' => '1', 'rate' => '66.7%']);
        $this->assertRow('marketing', 'message-delivery', ['type' => 'SMS', 'total' => '4', 'sent' => '2']);
        $this->assertRow('marketing', 'message-delivery', ['type' => 'Email', 'total' => '1']);
        $this->assertCount(1, $this->report('marketing', 'message-delivery', ['message_type' => 'sms'])['rows']);
        $this->assertRow('marketing', 'audience-summary', ['name' => 'Old Buyers', 'campaigns' => '1', 'last' => '05 Jun 2026']);
        $this->assertSame([], $this->report('marketing', 'lead-source', ['from_date' => '2025-01-01', 'to_date' => '2025-12-31'])['rows']);
    }

    private function login(string $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->panels()->sync([Panel::query()->where('slug', 'admin')->sole()->id]);
        $this->actingAs($user);
    }

    private function staff(): void
    {
        $this->sales = Department::query()->create(['name' => 'Sales', 'status' => true]);
        $karim = Employee::query()->create(['employee_id' => 'E-1', 'name' => 'Karim', 'department_id' => $this->sales->id, 'joining_date' => '2025-01-10', 'status' => 'active']);
        Employee::query()->create(['employee_id' => 'E-2', 'name' => 'Salma', 'department_id' => $this->sales->id, 'joining_date' => '2024-01-10', 'exit_date' => '2026-03-10', 'status' => 'resigned']);
        Employee::query()->create(['employee_id' => 'E-3', 'name' => 'Habib', 'joining_date' => '2026-06-01', 'status' => 'active']);

        SalaryStructure::query()->create(['employee_id' => $karim->id, 'effective_from' => '2025-01-10', 'basic_salary' => 15000, 'status' => true]);
        SalaryStructure::query()->create(['employee_id' => $karim->id, 'effective_from' => '2026-01-01', 'basic_salary' => 20000, 'house_rent' => 10000, 'status' => true]);
        SalaryStructure::query()->create(['employee_id' => $karim->id, 'effective_from' => '2026-12-01', 'basic_salary' => 90000, 'status' => true]);

        $transaction = Transaction::query()->create(['datetime' => now(), 'type' => 'salary_payment', 'created_by' => auth()->id()]);

        foreach ([5, 6] as $month) {
            $payroll = Payroll::query()->create([
                'employee_id' => $karim->id, 'month' => $month, 'year' => 2026, 'basic_salary' => 20000, 'allowance_total' => 10000,
                'deduction_total' => 1000, 'gross_salary' => 30000, 'net_salary' => 29000,
            ]);
        }
        foreach ([['bank', 15000, $transaction->id], ['advance', 5000, $transaction->id], ['bank', 9000, null]] as [$method, $amount, $transactionId]) {
            $payroll->payments()->create(['payment_date' => '2026-06-10', 'amount' => $amount, 'payment_method' => $method])->forceFill(['transaction_id' => $transactionId])->save();
        }
        EmployeeAdvance::query()->create([
            'employee_id' => $karim->id, 'transaction_id' => $transaction->id, 'advance_date' => '2026-02-01', 'amount' => 8000, 'adjusted_amount' => 5000, 'remaining_amount' => 3000, 'status' => 'partial',
        ]);
    }

    private function marketing(): void
    {
        $facebook = LeadSource::query()->create(['name' => 'Facebook']);
        $tower = Project::query()->create(['name' => 'Tower', 'code' => 'PR-1', 'status' => 'ongoing']);

        foreach ([
            ['won', $facebook->id, $tower->id, '2026-05-03'], ['lost', $facebook->id, null, '2026-06-01'],
            ['site_visit', $facebook->id, null, '2026-06-02'], ['new', null, null, '2026-06-03'],
        ] as [$status, $source, $project, $date]) {
            Lead::query()->create([
                'name' => 'Lead', 'phone' => '0170', 'status' => $status, 'lead_source_id' => $source, 'project_id' => $project, 'closed_reason' => $status === 'lost' ? 'Price too high' : null,
            ])->forceFill(['created_at' => $date.' 09:00:00'])->save();
        }

        $audience = MarketingAudience::query()->create(['name' => 'Old Buyers', 'type' => 'static', 'member_count' => 4]);
        $campaign = Campaign::query()->create(['name' => 'Eid Offer', 'type' => 'sms', 'audience_id' => $audience->id, 'status' => 'running', 'started_at' => '2026-06-05 09:00:00']);

        foreach (['sent', 'delivered', 'failed', 'queued'] as $status) {
            Message::query()->create(['type' => 'sms', 'campaign_id' => $campaign->id, 'recipient' => '0170', 'body' => 'Hi', 'status' => $status]);
        }
        Message::query()->create(['type' => 'email', 'recipient' => 'a@example.com', 'body' => 'Hi', 'status' => 'sent']);
    }

    private function report(string $category, string $slug, array $input = []): array
    {
        $config = config("reports.{$category}.reports.{$slug}");

        return app($config['service'])->build($slug, $config['title'], $input);
    }

    private function assertRow(string $category, string $slug, array $expected): void
    {
        $rows = $this->report($category, $slug)['rows'];
        $match = collect($rows)->first(fn (array $row): bool => array_intersect_key($row, $expected) == $expected);

        $this->assertNotNull($match, $slug.' has no such row: '.json_encode([$expected, $rows]));
    }
}
