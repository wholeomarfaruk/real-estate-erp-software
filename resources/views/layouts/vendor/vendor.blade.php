<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') - Star Unity Development</title>
    <link rel="shortcut icon" href="{{ asset('assets/logo/sud-logo.png') }}" type="image/x-icon">
    @vite(['resources/css/admin.css'])
</head>
<body class="min-h-screen bg-gray-100 text-gray-900 antialiased">
    @inject('panelAccess', 'App\Services\Panels\PanelAccess')
    <header class="bg-gray-900 text-white">
        <div class="mx-auto flex max-w-5xl items-center gap-3 px-4 py-3">
            <img src="{{ asset('assets/logo/sud-logo.png') }}" alt="" class="h-9 w-9 shrink-0 rounded-full bg-white p-0.5">
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold">{{ $supplier->name ?? auth()->user()->name }}</p>
                <p class="text-xs text-gray-400">Star Unity Development · Vendor</p>
            </div>
            @if (count($panelAccess->for(auth()->user())) > 1)
                <a href="{{ route('panels.index') }}" class="shrink-0 px-1 py-2 text-sm text-gray-300 hover:text-white">Switch</a>
            @endif
            <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                @csrf
                <button type="submit" class="cursor-pointer px-1 py-2 text-sm text-gray-300 hover:text-white">Log out</button>
            </form>
        </div>
        @isset($supplier)
            <nav class="mx-auto flex max-w-5xl px-2">
                @foreach (['home' => 'Home', 'orders' => 'Orders', 'bills' => 'Bills', 'payments' => 'Payments'] as $name => $label)
                    @php $active = Route::is("vendor.$name", "vendor.$name.*"); @endphp
                    <a href="{{ route("vendor.$name") }}" @if ($active) aria-current="page" @endif
                        class="flex-1 border-b-2 px-2 py-3 text-center text-sm sm:flex-none sm:px-5 {{ $active ? 'border-white font-semibold text-white' : 'border-transparent text-gray-400 hover:text-white' }}">{{ $label }}</a>
                @endforeach
            </nav>
        @endisset
    </header>
    <main class="mx-auto max-w-5xl space-y-5 px-4 py-5">@yield('content')</main>
</body>
</html>
