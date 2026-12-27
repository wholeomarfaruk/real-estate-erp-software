@extends('layouts.vendor.vendor')
@section('title', 'Bills')
@section('content')
    <h1 class="text-lg font-bold">Bills</h1>
    @include('vendor._bills')
    {{ $bills->links() }}
@endsection
