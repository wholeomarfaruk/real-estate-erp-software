@extends('layouts.vendor.vendor')
@section('title', 'Orders')
@section('content')
    <h1 class="text-lg font-bold">Orders</h1>
    @include('vendor._orders')
    {{ $orders->links() }}
@endsection
