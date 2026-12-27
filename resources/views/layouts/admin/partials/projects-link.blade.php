<a href="{{ route('admin.projects.list') }}" x-data="tooltip" x-on:mouseover="show = true"
    x-on:mouseleave="show = false"
    class="relative flex items-center hover:text-gray-200 hover:bg-gray-800 space-x-2 rounded-md p-2 cursor-pointer justify-start text-gray-400 text-xs
                    {{ Route::currentRouteName() == 'admin.projects.list' ? 'text-gray-200 bg-gray-800' : '' }}

                    ">

    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2"
        stroke="currentColor" class="h-4 w-4">
        <path stroke-linecap="round" stroke-linejoin="round"
            d="M12 16.5V9.75m0 0 3 3m-3-3-3 3M6.75 19.5a4.5 4.5 0 0 1-1.41-8.775 5.25 5.25 0 0 1 10.233-2.33 3 3 0 0 1 3.758 3.848A3.752 3.752 0 0 1 18 19.5H6.75Z" />
    </svg>

    <p x-cloak
        x-bind:class="!$store.sidebar.full && show ? visibleClass : '' || !$store.sidebar.full ?
            'lg:hidden' : ''">
        Projects</p>
</a>
