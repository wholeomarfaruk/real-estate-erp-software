@extends('layouts.vendor.vendor')
@section('title', $bill->invoice_no)
@section('content')
    @php $review = $bill->status === \App\Enums\Inventory\PurchaseInvoiceStatus::PENDING; @endphp
    <a href="{{ route('vendor.bills') }}" class="text-sm text-indigo-700 hover:underline">All bills</a>
    <div>
        <h1 class="text-lg font-bold">Bill {{ $bill->invoice_no }}</h1>
        <p class="text-sm text-gray-600">{{ $bill->invoice_date?->format('d M Y') }} · {{ $review ? 'Under review, amounts may change' : $bill->status->label() }}</p>
        @if ($bill->supplier_invoice_no)<p class="text-sm text-gray-600">Your bill no.: {{ $bill->supplier_invoice_no }}</p>@endif
        @if ($bill->purchaseOrder)<p class="text-sm text-gray-600">Order: {{ $bill->purchaseOrder->po_no }}</p>@endif
    </div>
    @include('vendor._items', ['rows' => $bill->items->map(fn ($i) => [$i->product?->name ?? 'Item', $i->qty, $i->product?->unit_name, $i->unit_price, $i->total_amount])])
    <dl class="space-y-1 px-4 text-sm">
        @foreach (['Discount' => $bill->discount_amount, 'Shipping' => $bill->shipping_amount] as $label => $value)
            @if ($value > 0)<div class="flex justify-between"><dt class="text-gray-600">{{ $label }}</dt><dd class="tabular-nums">৳{{ number_format($value, 2) }}</dd></div>@endif
        @endforeach
        <div class="flex justify-between font-semibold"><dt>Total</dt><dd class="tabular-nums">৳{{ number_format($bill->total_amount, 2) }}</dd></div>
        @unless ($review)
            <div class="flex justify-between"><dt class="text-gray-600">Paid</dt><dd class="tabular-nums">৳{{ number_format($bill->paid_amount, 2) }}</dd></div>
            <div class="flex justify-between font-semibold"><dt>Due</dt><dd class="tabular-nums">৳{{ number_format($bill->due_amount, 2) }}</dd></div>
        @endunless
    </dl>
    @if ($payments->isNotEmpty())
        <section><h2 class="mb-2 font-semibold">Payments</h2>@include('vendor._payments')</section>
    @endif
@endsection
