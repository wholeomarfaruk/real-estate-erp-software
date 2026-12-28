<?php

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\PurchaseOrderStatus;
use App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseOrderList;
use App\Livewire\Admin\Notifications\Bell;
use App\Models\Notification;
use App\Models\NotificationRecipient;
use App\Models\Panel;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\NewRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PurchaseOrderNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const WAITING = 'Purchase order waiting for accounts approval';

    private const APPROVED = 'Your purchase order is approved';

    private User $keeper;

    private User $chairman;

    private User $accounts;

    private User $admin;

    private PurchaseOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Notification::fake();

        Role::findOrCreate('accounts', 'web');
        $this->seed(NewRolePermissionSeeder::class);
        $view = Permission::findOrCreate('inventory.purchase_order.view', 'web');
        $approve = Permission::findOrCreate('inventory.purchase_order.chairman_approve', 'web');
        Role::findOrCreate('chairman', 'web')->givePermissionTo([$view, $approve]);
        Role::findOrCreate('admin', 'web')->givePermissionTo([$view, $approve, 'inventory.purchase_order.accounts_approve']);

        $this->keeper = User::factory()->create();
        $this->chairman = User::factory()->create()->assignRole('chairman');
        $this->accounts = User::factory()->create()->assignRole('accounts');
        $this->admin = User::factory()->create()->assignRole('admin');

        $store = Store::query()->create(['name' => 'Head Office', 'code' => 'OF-1', 'type' => 'office', 'status' => true]);
        $category = ProductCategory::query()->create(['name' => 'Materials', 'slug' => 'materials', 'status' => true]);
        $rod = Product::query()->create(['category_id' => $category->id, 'name' => 'Rod', 'unit' => 'kg', 'status' => 'active']);

        $this->order = PurchaseOrder::query()->create([
            'po_no' => 'PO-000001', 'order_date' => now(), 'store_id' => $store->id, 'purchase_mode' => 'cash',
            'fund_request_amount' => 1000, 'requested_by' => $this->keeper->id, 'status' => 'pending_chairman',
        ]);
        $this->order->items()->create([
            'product_id' => $rod->id, 'quantity' => 10, 'estimated_unit_price' => 100, 'estimated_total_price' => 1000,
        ]);
    }

    public function test_accounts_is_told_when_the_chairman_approves(): void
    {
        $this->approveAs($this->chairman, 'chairmanApproveOrder');

        $this->assertSame('pending_accounts', $this->order->fresh()->status->value);
        $this->assertSame([$this->accounts->id], $this->told(self::WAITING));
        $this->assertStringStartsWith('PO-000001 · Tk 1,000.00', Notification::query()->where('title', self::WAITING)->sole()->body);

        $this->actingAs($this->accounts);
        Livewire::test(Bell::class)->call('openInbox')->assertSee(self::WAITING);
        $this->accounts->panels()->sync([Panel::query()->where('slug', 'admin')->sole()->id]);
        $this->get(Notification::query()->where('title', self::WAITING)->sole()->action_url)->assertOk()->assertSee('PO-000001');
    }

    public function test_the_requester_is_told_when_accounts_approves(): void
    {
        $this->approveAs($this->chairman, 'chairmanApproveOrder');
        $this->approveAs($this->accounts, 'accountsApproveOrder');

        $this->assertSame('approved', $this->order->fresh()->status->value);
        $this->assertSame([$this->keeper->id], $this->told(self::APPROVED));
    }

    public function test_undoing_a_receipt_does_not_tell_again(): void
    {
        $this->order->fresh()->update(['status' => PurchaseOrderStatus::PARTIALLY_RECEIVED]);
        $this->order->fresh()->update(['status' => PurchaseOrderStatus::APPROVED]);

        $this->assertSame([], $this->told(self::APPROVED));
    }

    public function test_admin_is_told_when_nobody_else_can_approve_for_accounts(): void
    {
        $this->accounts->delete();
        $this->approveAs($this->chairman, 'chairmanApproveOrder');

        $this->assertSame([$this->admin->id], $this->told(self::WAITING));
    }

    private function approveAs(User $user, string $action): void
    {
        $this->actingAs($user);
        Livewire::test(PurchaseOrderList::class)->call($action, $this->order->id)
            ->assertDispatched('toast', fn ($event, $params): bool => $params[0]['type'] === 'success');
    }

    private function told(string $title): array
    {
        return NotificationRecipient::query()
            ->whereIn('notification_id', Notification::query()->where('title', $title)->select('id'))
            ->pluck('recipient_id')->all();
    }
}
