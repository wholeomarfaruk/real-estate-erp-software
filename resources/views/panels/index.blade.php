<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Choose a panel - Star Unity Development</title>
    <link rel="shortcut icon" href="{{ asset('assets/logo/sud-logo.png') }}" type="image/x-icon">
    @vite(['resources/css/admin.css'])
</head>
<body class="min-h-screen bg-gray-100 antialiased">
    <main class="mx-auto flex min-h-screen w-full max-w-lg flex-col justify-center px-4 py-10">
        <img src="{{ asset('assets/logo/sud-logo-black.png') }}" alt="Star Unity Development" class="mx-auto mb-8 h-12 w-auto">

        @if ($panels)
            <h1 class="text-xl font-bold text-gray-900">Where do you want to go?</h1>
            <p class="mt-1 text-sm text-gray-500">Signed in as {{ auth()->user()->name }}. You can switch any time from the menu.</p>

            <div class="mt-5 space-y-3">
                @foreach ($panels as $slug => $panel)
                    <form method="POST" action="{{ route('panels.enter', $slug) }}">
                        @csrf
                        <button type="submit"
                            class="flex w-full cursor-pointer items-center gap-4 rounded-xl border bg-white p-4 text-left shadow-sm transition hover:border-indigo-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $current === $slug ? 'border-indigo-400' : 'border-gray-200' }}">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-gray-900 text-white">
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $panel['icon'] }}"/></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold text-gray-900">{{ $panel['name'] }}</span>
                                <span class="block text-sm text-gray-500">{{ $panel['description'] }}</span>
                            </span>
                            @if ($current === $slug)
                                <span class="shrink-0 text-xs font-medium text-indigo-600">You are here</span>
                            @else
                                <svg class="h-5 w-5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                            @endif
                        </button>
                    </form>
                @endforeach
            </div>
        @else
            <h1 class="text-xl font-bold text-gray-900">No panel is assigned to you</h1>
            <p class="mt-1 text-sm text-gray-600">Your login works, but it needs a panel and a role. Ask the office admin to set them in your master profile.</p>
        @endif

        <form method="POST" action="{{ route('logout') }}" class="mt-6">
            @csrf
            <button type="submit" class="cursor-pointer py-2 text-sm font-medium text-gray-600 underline hover:text-gray-900">Log out</button>
        </form>
    </main>
</body>
</html>
