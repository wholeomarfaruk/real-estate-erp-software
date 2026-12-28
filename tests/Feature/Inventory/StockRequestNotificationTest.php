<?php

namespace Tests\Feature\Inventory;

use App\Livewire\Admin\Inventory\SiteEngineer\StockRequest\StockRequestForm;
use App\Models\Notification;
use App\Models\NotificationRecipient;
use App\Models\Project;
use App\Models\StockRequest;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification as PushFake;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StockRequestNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $engineer;

    private User $chief;

    private User $admin;

    private User $storeManager;

    protected function setUp(): void
    {
        parent::setUp();
        PushFake::fake();

        $approve = Permission::findOrCreate('inventory.stock_request.approve', 'web');
        $engineerPermissions = collect(['create', 'submit', 'update'])
            ->map(fn (string $name) => Permission::findOrCreate('inventory.site_engineer.stock_request.'.$name, 'web'));

        $this->engineer = $this->userWithRole('engineer', $engineerPermissions->all());
        $this->chief = $this->userWithRole('chiefengineer', [$approve]);
        $this->admin = $this->userWithRole('admin', [$approve]);

        $this->storeManager = $this->userWithRole('storemanager', [Permission::findOrCreate('inventory.stock_request.view', 'web')]);

        $project = Project::query()->create(['name' => 'Tower', 'code' => 'PR-1', 'status' => 'ongoing']);
        $project->engineers()->attach($this->engineer->id);
        Store::query()->create(['name' => 'Tower Store', 'code' => 'ST-1', 'type' => 'project', 'project_id' => $project->id, 'status' => true]);

        $this->actingAs($this->engineer);
    }

    public function test_the_chief_engineer_is_notified_when_a_request_is_submitted(): void
    {
        $this->form()->call('submitNow')->assertHasNoErrors()->assertRedirect();

        $request = StockRequest::query()->sole();
        $this->assertSame('pending', $request->status->value);

        $notification = Notification::query()->where('title', 'Stock request waiting for your approval')->sole();
        $this->assertStringContainsString($request->request_no.' · Tower · 1 item · 1 not in product list · Requested by '.$this->engineer->name, $notification->body);
        $this->assertSame(route('admin.inventory.stock-requests.view', $request), $notification->action_url);
        $this->assertSame([$this->chief->id], $this->recipientsOf('Stock request waiting for your approval'));
        $this->assertSame([$this->storeManager->id], $this->recipientsOf('New stock request'));
        PushFake::assertSentTo([$this->chief, $this->storeManager], \App\Notifications\PushNotification::class);
    }

    public function test_a_draft_notifies_nobody(): void
    {
        $this->form()->call('saveDraft')->assertHasNoErrors();

        $this->assertSame('draft', StockRequest::query()->sole()->status->value);
        $this->assertSame(0, Notification::query()->count());
    }

    public function test_admins_are_told_when_nobody_else_can_approve(): void
    {
        $this->chief->delete();
        $this->form()->call('submitNow')->assertHasNoErrors();

        $this->assertSame([$this->admin->id], $this->recipientsOf('Stock request waiting for your approval'));
    }

    public function test_two_forms_open_at_the_same_time_can_both_be_submitted(): void
    {
        $first = $this->form();
        $second = $this->form();
        $this->assertSame($first->get('request_no'), $second->get('request_no'));

        $first->call('submitNow')->assertHasNoErrors();
        $second->call('submitNow')->assertHasNoErrors();

        $this->assertSame(2, StockRequest::query()->where('status', 'pending')->count());
    }

    private function recipientsOf(string $title): array
    {
        return NotificationRecipient::query()
            ->whereIn('notification_id', Notification::query()->where('title', $title)->select('id'))
            ->pluck('recipient_id')->all();
    }

    private function form(): Testable
    {
        return Livewire::test(StockRequestForm::class)
            ->set('items.0.product_name', 'White cement')
            ->set('items.0.unit', 'bag')
            ->set('items.0.quantity', 5);
    }

    private function userWithRole(string $role, array $permissions): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role, 'web')->givePermissionTo($permissions));

        return $user;
    }
}
