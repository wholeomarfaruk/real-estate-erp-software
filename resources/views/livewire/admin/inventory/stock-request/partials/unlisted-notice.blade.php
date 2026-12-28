{{-- Tells who can link products that typed items are waiting. Params: $count, $requestId (null for all requests) --}}
@if ($count && auth()->user()?->canAny(['inventory.stock_request.link_product', 'inventory.stock_request.approve']))
    <div class="inv-first mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50 px-5 py-4">
        <p class="text-sm text-amber-900">
            {{ $count }} requested {{ $count === 1 ? 'item is' : 'items are' }} not in the product list. {{ $requestId ? 'This request cannot be approved' : 'Those requests cannot be approved' }} until {{ $count === 1 ? 'it is' : 'they are' }} linked to a product.
        </p>
        <a href="{{ route('admin.inventory.stock-requests.unlisted', array_filter(['request' => $requestId])) }}"
            class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-700">Link products</a>
    </div>
@endif
