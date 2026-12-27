@extends('layouts.vendor.vendor')
@section('title', $order->po_no)
@section('content')
    <a href="{{ route('vendor.orders') }}" class="text-sm text-indigo-700 hover:underline">All orders</a>
    <div>
        <h1 class="text-lg font-bold">Order {{ $order->po_no }}</h1>
        <p class="text-sm text-gray-600">{{ $order->order_date?->format('d M Y') }} · {{ $order->status === \App\Enums\Inventory\PurchaseOrderStatus::APPROVED ? 'Waiting for delivery' : $order->status->label() }}</p>
        @if ($order->store)<p class="text-sm text-gray-600">Deliver to: {{ $order->store->name }}</p>@endif
    </div>
    @include('vendor._items', ['rows' => $order->items->map(fn ($i) => [$i->product?->name ?? 'Item', $i->chairmanQuantity(), $i->unit_name, $i->chairmanUnitPrice(), $i->chairmanQuantity() * $i->chairmanUnitPrice()])])
    <p class="flex justify-between px-4 font-semibold"><span>Total</span><span class="tabular-nums">৳{{ number_format($order->chairmanTotal(), 2) }}</span></p>
@endsection
