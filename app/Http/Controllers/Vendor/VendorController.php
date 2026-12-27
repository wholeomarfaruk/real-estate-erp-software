<?php

namespace App\Http\Controllers\Vendor;

use App\Enums\Inventory\PurchaseInvoiceStatus;
use App\Enums\Inventory\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\BankingPaymentRequest;
use App\Models\PurchaseFund;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Read-only pages for a supplier. Every query starts from the supplier linked to the login. */
class VendorController extends Controller
{
    /** Orders are shown once approved; drafts and approvals in progress stay internal. */
    private const ORDER_STATUSES = [
        PurchaseOrderStatus::APPROVED, PurchaseOrderStatus::PARTIALLY_RECEIVED,
        PurchaseOrderStatus::RECEIVED, PurchaseOrderStatus::COMPLETED,
    ];

    private const POSTED = [
        PurchaseInvoiceStatus::APPROVED, PurchaseInvoiceStatus::PARTIALLY_PAID, PurchaseInvoiceStatus::PAID,
    ];

    public function home(): View
    {
        $supplier = $this->supplier();
        if (! $supplier) {
            return view('vendor.unlinked');
        }

        $posted = $supplier->purchaseInvoices()->whereIn('status', self::POSTED)
            ->selectRaw('COALESCE(SUM(total_amount), 0) as billed, COALESCE(SUM(paid_amount), 0) as paid, COALESCE(SUM(due_amount), 0) as due')
            ->toBase()->first();

        return view('vendor.home', [
            'supplier' => $supplier,
            'totals'   => $posted,
            'openOrders' => $this->orders($supplier)->whereIn('status', [PurchaseOrderStatus::APPROVED, PurchaseOrderStatus::PARTIALLY_RECEIVED])->count(),
            'orders'   => $this->orders($supplier)->with('items')->latest('order_date')->latest('id')->limit(5)->get(),
            'bills'    => $supplier->purchaseInvoices()->whereIn('status', self::POSTED)->where('due_amount', '>', 0)
                ->orderBy('due_date')->orderBy('id')->limit(5)->get(),
        ]);
    }

    public function orderList(): View
    {
        $supplier = $this->supplierOrFail();

        return view('vendor.orders', [
            'supplier' => $supplier,
            'orders'   => $this->orders($supplier)->with('items')->latest('order_date')->latest('id')->paginate(20),
        ]);
    }

    public function order(int $order): View
    {
        $supplier = $this->supplierOrFail();

        return view('vendor.order', [
            'supplier' => $supplier,
            'order'    => $this->orders($supplier)->with(['items.product', 'store'])->findOrFail($order),
        ]);
    }

    public function bills(): View
    {
        $supplier = $this->supplierOrFail();

        return view('vendor.bills', [
            'supplier' => $supplier,
            'bills'    => $this->visibleBills($supplier)->latest('invoice_date')->latest('id')->paginate(20),
        ]);
    }

    public function bill(int $bill): View
    {
        $supplier = $this->supplierOrFail();
        $bill = $this->visibleBills($supplier)->with(['items.product', 'purchaseOrder'])->findOrFail($bill);

        return view('vendor.bill', [
            'supplier' => $supplier,
            'bill'     => $bill,
            'payments' => $this->payments($supplier)->where('bill_id', $bill->id),
        ]);
    }

    public function paymentList(): View
    {
        $supplier = $this->supplierOrFail();

        return view('vendor.payments', ['supplier' => $supplier, 'payments' => $this->payments($supplier)]);
    }

    private function supplier(): ?Supplier
    {
        return Supplier::forLogin(auth()->id());
    }

    private function supplierOrFail(): Supplier
    {
        return $this->supplier() ?? abort(403, 'This login is not linked to a vendor yet.');
    }

    private function orders(Supplier $supplier): HasMany
    {
        return $supplier->purchaseOrders()->whereIn('status', self::ORDER_STATUSES);
    }

    private function visibleBills(Supplier $supplier): HasMany
    {
        return $supplier->purchaseInvoices()->where('status', '!=', PurchaseInvoiceStatus::CANCELLED);
    }

    /**
     * Money the supplier has received: completed bill payments, and order advances paid to the
     * supplier directly (advances handed to an employee are not in the supplier's hands).
     *
     * @return Collection<int,array{date:mixed,for:string,bill_id:?int,method:?string,reference:?string,amount:float}>
     */
    private function payments(Supplier $supplier): Collection
    {
        $bills = $supplier->purchaseInvoices()->pluck('invoice_no', 'id');

        $billPayments = BankingPaymentRequest::query()
            ->where('status', 'completed')
            ->where('sourceable_type', PurchaseInvoice::class)
            ->whereIn('sourceable_id', $bills->keys())
            ->get()
            ->map(fn (BankingPaymentRequest $p): array => [
                'date' => $p->payment_date ?? $p->completed_at, 'for' => 'Bill ' . $bills[$p->sourceable_id], 'bill_id' => (int) $p->sourceable_id,
                'method' => $p->method, 'reference' => $p->reference_no, 'amount' => (float) $p->amount,
            ]);

        $advances = PurchaseFund::query()
            ->with('purchaseOrder:id,po_no')
            ->where('status', 'completed')
            ->where('receiver_type', Supplier::class)
            ->where('receiver_id', $supplier->id)
            ->get()
            ->map(fn (PurchaseFund $f): array => [
                'date' => $f->release_date, 'for' => 'Advance for ' . ($f->purchaseOrder?->po_no ?? 'order'), 'bill_id' => null,
                'method' => $f->method, 'reference' => $f->reference_no, 'amount' => (float) $f->amount,
            ]);

        return $billPayments->concat($advances)->sortByDesc(fn (array $p) => (string) $p['date'])->values();
    }
}
