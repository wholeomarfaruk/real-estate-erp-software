<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
    <title>ERP Software - Star Unity Development</title>
    <link rel="shortcut icon" href="{{ asset('assets/logo/sud-logo.png') }}" type="image/x-icon">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    @vite(['resources/sass/admin.scss', 'resources/css/admin.css', 'resources/js/admin.js'])
    @livewireStyles
</head>

<body x-data class="antialiased flex bg-gray-100 min-h-screen"
    :class="$store.sidebar.navOpen ? 'overflow-hidden lg:overflow-auto' : ''">
    @include('layouts.admin.partials.sidebar')

    <div class="flex-1 min-w-0 flex flex-col min-h-screen">
        {{-- Mobile / tablet top bar --}}
        <header class="lg:hidden sticky top-0 z-30 flex items-center gap-3 h-14 px-3 sm:px-4 bg-gray-900 text-white shadow">
            <button type="button" aria-label="Open menu"
                @click="$store.sidebar.full = true; $store.sidebar.navOpen = true"
                class="p-2 -ml-1 rounded-md hover:bg-gray-800 focus:outline-none">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2 min-w-0">
                <img src="{{ asset('assets/logo/sud-logo.png') }}" alt="" class="h-8 w-8 rounded-full bg-white p-0.5 shrink-0">
                <span class="text-sm font-semibold truncate" x-text="$store.pageName?.name || 'Star Unity ERP'">Star Unity ERP</span>
            </a>
        </header>

        <main class="admin-content flex-1 min-w-0 w-full p-3 sm:p-4 lg:p-6" comment="Page Content">
            {{ $slot }}
        </main>
    </div>

    <livewire:admin.notifications.bell />


    <script>
        document.addEventListener('livewire:init', () => {
            // Toast notifications
            Livewire.on('toast', data => {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: data[0].type,
                    title: data[0].message,
                    showConfirmButton: false,
                    timer: 3000,
                    timerProgressBar: true
                })
            });

            // Error alert (OK button only) - cannot delete
            Livewire.on('swal-error', data => {
                Swal.fire({
                    icon: 'error',
                    title: data[0].title,
                    text: data[0].text,
                    confirmButtonText: 'OK',
                    allowOutsideClick: false,
                    allowEscapeKey: false
                });
            });

            // Confirmation alert - delete with Yes/Cancel
            Livewire.on('swal-confirm', data => {
                const id = data[0].id;
                const method = data[0].method;
                const title = data[0].title;
                const text = data[0].text;

                Swal.fire({
                    icon: 'warning',
                    title: title,
                    text: text,
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#6b7280',
                    confirmButtonText: 'Yes, Delete',
                    cancelButtonText: 'Cancel',
                    allowOutsideClick: false,
                    allowEscapeKey: false
                }).then((result) => {
                    if (result.isConfirmed) {
                        Livewire.call(method, id);
                    }
                });
            });
        })
    </script>

    @php
        // Determine which sidebar group is active based on the current route.
        // Used to pre-select the store and auto-open the correct dropdown on load.
        $currentRoute = Route::currentRouteName() ?? '';
        $sidebarActiveGroup = match(true) {
            str_starts_with($currentRoute, 'admin.inventory')  => 'inventory',
            str_starts_with($currentRoute, 'admin.accounts')   => 'accounts',
            str_starts_with($currentRoute, 'admin.supplier')   => 'supplier',
            str_starts_with($currentRoute, 'admin.hrm')        => 'hrm',
            str_starts_with($currentRoute, 'admin.materials')  => 'materials',
            str_starts_with($currentRoute, 'admin.projects')   => 'projects',
            str_starts_with($currentRoute, 'admin.properties') => 'realestate',
            str_starts_with($currentRoute, 'admin.crm')        => 'crm',
            str_starts_with($currentRoute, 'admin.crm.leads')  => 'crm',
            str_starts_with($currentRoute, 'admin.crm.tasks')  => 'crm',
            str_starts_with($currentRoute, 'admin.reports')    => 'reports',
            str_starts_with($currentRoute, 'admin.users')      => 'users',
            str_starts_with($currentRoute, 'admin.ui')         => 'uicomponents',
            default                                            => 'dashboard',
        };
    @endphp
    <script>
        document.addEventListener('alpine:init', () => {
            // Stores variable globally
            Alpine.store('sidebar', {
                full: true,
                active: '{{ $sidebarActiveGroup }}',
                navOpen: false,
            });
            // Close the mobile drawer when moving to desktop width or after navigating
            const lgQuery = window.matchMedia('(min-width: 1024px)');
            lgQuery.addEventListener('change', e => { if (e.matches) Alpine.store('sidebar').navOpen = false; });
            document.addEventListener('livewire:navigated', () => Alpine.store('sidebar').navOpen = false);
            Alpine.store('pageName', {
                slug: '',
                name: '',

            });
            // Creating component Dropdown
            // Pass the group key so the dropdown knows whether to auto-open on load:
            //   x-data="dropdown('inventory')"
            Alpine.data('dropdown', (key = null) => ({
                open: false,
                init() {
                    if (key && Alpine.store('sidebar').active === key && Alpine.store('sidebar').full) {
                        this.open = true;
                    }
                    // Close this dropdown whenever the active group changes to something else
                    this.$watch('$store.sidebar.active', (val) => {
                        if (key && val !== key) {
                            this.open = false;
                        }
                    });
                },
                toggle(tab) {
                    const isAlreadyActive = Alpine.store('sidebar').active === tab;
                    Alpine.store('sidebar').active = tab;
                    this.open = isAlreadyActive ? !this.open : true;
                },
                activeClass: 'bg-gray-800 text-gray-200',
                expandedClass: 'border-l border-gray-400 ml-4 pl-4',
                shrinkedClass: 'lg:absolute top-0 left-20 lg:shadow-md lg:z-10 lg:bg-gray-900 lg:rounded-md lg:p-4 border-l lg:border-none border-gray-400 ml-4 pl-4 lg:ml-0 w-28'
            }));
            // Creating component Sub Dropdown
            Alpine.data('sub_dropdown', () => ({
                sub_open: false,
                sub_toggle() {
                    this.sub_open = !this.sub_open;
                },
                sub_expandedClass: 'border-l border-gray-400 ml-4 pl-4',
                sub_shrinkedClass: 'lg:absolute top-0 left-28 lg:shadow-md lg:z-10 lg:bg-gray-900 lg:rounded-md lg:p-4 border-l lg:border-none border-gray-400 ml-4 pl-4 lg:ml-0 w-28'
            }));
            // Creating tooltip
            Alpine.data('tooltip', () => ({
                show: false,
                visibleClass: 'block lg:absolute -top-7 lg:border border-gray-800 left-5 lg:text-sm lg:bg-gray-900 lg:px-2 lg:py-1 lg:rounded-md'
            }))

        })
    </script>
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('livewireConfirm', () => ({
                
                confirmAction({
                    id = null,
                    method = null,
                    title = 'Are you sure?',
                    text = 'This action cannot be undone.',
                    confirmText = 'Yes, continue!',
                    cancelText = 'Cancel',
                    icon = 'warning',
                }) {
                    Swal.fire({
                        title,
                        text,
                        icon,
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonText: cancelText,
                        confirmButtonText: confirmText,
                        reverseButtons: true,
                        focusCancel: true,
                    }).then((result) => {
                        if (!result.isConfirmed || !method) return;

                        if (id !== null) {
                            this.$wire[method](id);
                        } else {
                            this.$wire[method]();
                        }
                    });
                }
            }));
        });
    </script>
    @livewireScripts
    @stack('scripts')
</body>

</html>
