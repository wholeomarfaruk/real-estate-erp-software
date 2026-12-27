@extends('layouts.vendor.vendor')
@section('title', 'Home')
@section('content')
    <section class="rounded-xl border border-gray-200 bg-white p-5">
        <p class="text-sm text-gray-500">Due to you</p>
        <p class="mt-1 text-3xl font-bold tabular-nums">৳{{ number_format($totals->due, 2) }}</p>
        <dl class="mt-4 flex flex-wrap gap-x-8 gap-y-2 border-t border-gray-100 pt-4 text-sm">
            <div><dt class="text-gray-500">Total billed</dt><dd class="font-semibold tabular-nums">৳{{ number_format($totals->billed, 2) }}</dd></div>
            <div><dt class="text-gray-500">Paid</dt><dd class="font-semibold tabular-nums">৳{{ number_format($totals->paid, 2) }}</dd></div>
            <div><dt class="text-gray-500">Orders to deliver</dt><dd class="font-semibold">{{ $openOrders }}</dd></div>
        </dl>
    </section>
    <section>
        <div class="mb-2 flex items-baseline justify-between"><h2 class="font-semibold">Unpaid bills</h2><a href="{{ route('vendor.bills') }}" class="py-1 text-sm text-indigo-700 hover:underline">All bills</a></div>
        @include('vendor._bills', ['empty' => 'No unpaid bills.'])
    </section>
    <section>
        <div class="mb-2 flex items-baseline justify-between"><h2 class="font-semibold">Latest orders</h2><a href="{{ route('vendor.orders') }}" class="py-1 text-sm text-indigo-700 hover:underline">All orders</a></div>
        @include('vendor._orders')
    </section>
@endsection
