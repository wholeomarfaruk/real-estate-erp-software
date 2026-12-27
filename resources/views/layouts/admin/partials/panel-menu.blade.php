{{-- Short menu of the panel the user is in (config/panels.php) --}}
@foreach ($menu as $section => $items)
    <div class="mt-4 mb-1">
        <h2 class="text-gray-500 text-md font-semibold" :class="{ 'hidden': !$store.sidebar.full }">{{ $section }}</h2>
    </div>
    @foreach ($items as $item)
        <a href="{{ $item['url'] }}" title="{{ $item['label'] }}"
            class="flex items-center gap-2 rounded-md px-2 py-2.5 lg:py-2 text-sm lg:text-xs hover:bg-gray-800 hover:text-gray-200 {{ $item['active'] ? 'bg-gray-800 text-gray-200' : 'text-gray-400' }}">
            <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $item['active'] ? 'bg-indigo-400' : 'bg-gray-600' }}"></span>
            <span :class="{ 'truncate lg:text-[10px]': !$store.sidebar.full }">{{ $item['label'] }}</span>
        </a>
    @endforeach
@endforeach
