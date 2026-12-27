<div wire:poll.30s>
    {{-- Floating trigger --}}
    <div class="app-bell fixed bottom-4 right-4 sm:bottom-6 sm:right-6 z-40">
        <div wire:click="openInbox"
            class="relative flex items-center justify-center w-12 h-12 rounded-full bg-gray-800 text-gray-200 hover:bg-gray-700 shadow-lg cursor-pointer transition">

            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
            </svg>

            @if ($unreadCount > 0)
                <span class="absolute -top-1 -right-1 flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-semibold text-white">
                    {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                </span>
            @endif
        </div>
    </div>

    {{-- Inbox modal --}}
    @if ($modalOpen)
        <div x-data x-on:keydown.escape.window="$wire.closeModal()"
            class="fixed inset-0 z-[60] flex items-center justify-center p-0 sm:p-4" style="background:rgba(0,0,0,.5);">
            <div @click.outside="$wire.closeModal()"
                class="w-full max-w-4xl h-full sm:h-[80vh] sm:max-h-[640px] bg-white border border-gray-200 sm:rounded-xl shadow-2xl overflow-hidden flex">

                {{-- Left: list --}}
                <div class="w-full md:w-80 shrink-0 border-r border-gray-200 flex-col {{ $selected ? 'hidden md:flex' : 'flex' }}">
                    <div class="p-4 border-b border-gray-200 space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-semibold text-gray-900">Notifications</h3>
                            <button type="button" wire:click="closeModal" class="md:hidden text-gray-500 hover:text-gray-900" aria-label="Close">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                            </button>
                        </div>

                        <div class="relative">
                            <svg class="absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-500" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search notifications…"
                                class="w-full pl-8! pr-3! py-2 text-sm rounded-lg bg-white border border-gray-300 text-gray-900 placeholder-gray-400 outline-none focus:border-blue-500">
                        </div>

                        <div class="flex gap-2">
                            <button type="button" wire:click="$set('filter', 'all')"
                                class="px-3 py-1 text-xs font-medium rounded-full {{ $filter === 'all' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                                All
                            </button>
                            <button type="button" wire:click="$set('filter', 'unread')"
                                class="px-3 py-1 text-xs font-medium rounded-full {{ $filter === 'unread' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                                Unread @if($unreadCount > 0)({{ $unreadCount }})@endif
                            </button>
                        </div>
                    </div>

                    <div class="flex-1 overflow-y-auto divide-y divide-gray-100">
                        @php $lastDay = null; @endphp
                        @forelse ($inboxRecipients as $recipient)
                            @php
                                $day = $recipient->created_at->isToday() ? 'Today' : ($recipient->created_at->isYesterday() ? 'Yesterday' : 'Earlier');
                                $type = $recipient->notification->type;
                            @endphp
                            @if ($day !== $lastDay)
                                <p wire:key="day-{{ $day }}" class="bg-gray-50 px-4 py-1.5 text-xs font-semibold text-gray-600">{{ $lastDay = $day }}</p>
                            @endif
                            <div wire:key="row-{{ $recipient->id }}" wire:click="select({{ $recipient->id }})"
                                class="px-4 py-3 cursor-pointer hover:bg-gray-50 transition
                                    {{ $selected?->id === $recipient->id ? 'bg-blue-50' : '' }}
                                    ">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="text-sm truncate {{ $recipient->is_read ? 'text-gray-600' : 'font-semibold text-gray-900' }}">{{ $recipient->notification->title }}</p>
                                    @if (! $recipient->is_read)
                                        <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-blue-500"></span>
                                    @endif
                                </div>
                                <p class="text-xs text-gray-500 mt-1 line-clamp-2">{{ $recipient->notification->body }}</p>
                                <div class="mt-1.5 flex items-center gap-2">
                                    <span class="rounded border px-1.5 py-0.5 text-[11px] font-medium {{ $type->defaultBadgeClass() }}">{{ $type->label() }}</span>
                                    @if (in_array($recipient->notification->badge, ['high', 'urgent'], true))
                                        <span class="rounded border border-red-200 bg-red-50 px-1.5 py-0.5 text-[11px] font-medium text-red-700">Important</span>
                                    @endif
                                    <span class="ml-auto shrink-0 text-[11px] text-gray-500">{{ $recipient->created_at->diffForHumans(short: true) }}</span>
                                </div>
                            </div>
                        @empty
                            <p class="px-4 py-10 text-center text-xs text-gray-500">{{ $search !== '' ? 'Nothing matches your search.' : ($filter === 'unread' ? 'You have read everything.' : 'No notifications yet.') }}</p>
                        @endforelse
                    </div>

                    @if ($inboxRecipients->hasPages())
                        <div class="p-2 border-t border-gray-200 [&_button]:bg-white! [&_button]:text-gray-700! [&_button]:border-gray-300! [&_span]:bg-white! [&_span]:text-gray-500! [&_span]:border-gray-300! [&_p]:text-gray-600!">
                            {{ $inboxRecipients->links() }}
                        </div>
                    @endif

                    {{-- Browser notifications: a setting of this browser, not of the account --}}
                    <div class="border-t border-gray-200 px-4 py-3"
                        x-data="{
                            state: null, busy: false, note: '',
                            async run(action, done = '') {
                                this.busy = true; this.note = '';
                                try { const r = await action(); if (typeof r === 'string') this.state = r; this.note = done; }
                                catch (e) { this.note = e.message || 'It did not work. Please try again.'; this.state = await window.browserPush.state(); }
                                this.busy = false;
                            },
                        }"
                        x-init="state = await window.browserPush.state()">
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900">Browser notifications</p>
                                <p class="text-xs text-gray-600">
                                    @if (! $pushAllowed)
                                        Turned off for everyone in Notification Settings.
                                    @else
                                        <span x-show="state === 'on'">On for this browser, even when this page is closed.</span>
                                        <span x-cloak x-show="state === 'off'">Off for this browser.</span>
                                        <span x-cloak x-show="state === 'blocked'">Blocked by the browser. Open the site settings beside the address, allow Notifications, then reload.</span>
                                        <span x-cloak x-show="state === 'unsupported'">This browser cannot show them here.</span>
                                        <span x-cloak x-show="state === 'not-set-up'">Not set up on the server yet. Ask the administrator to add the notification keys.</span>
                                    @endif
                                </p>
                            </div>
                            @if ($pushAllowed)
                                <button type="button" role="switch" aria-label="Browser notifications" x-cloak x-show="state === 'on' || state === 'off'"
                                    :aria-checked="state === 'on'" :disabled="busy"
                                    @click="run(() => state === 'on' ? window.browserPush.disable() : window.browserPush.enable())"
                                    :class="state === 'on' ? 'bg-blue-600' : 'bg-gray-300'"
                                    class="relative h-7 w-12 shrink-0 cursor-pointer rounded-full transition disabled:opacity-60">
                                    <span class="absolute left-0.5 top-0.5 h-6 w-6 rounded-full bg-white shadow transition" :class="state === 'on' ? 'translate-x-5' : ''"></span>
                                </button>
                            @endif
                        </div>
                        @if ($pushAllowed)
                            <button type="button" x-cloak x-show="state === 'on'" :disabled="busy" @click="run(() => window.browserPush.test(), 'Sent. It should show in a few seconds.')"
                                class="mt-1 cursor-pointer py-1 text-xs font-medium text-blue-700 hover:underline disabled:opacity-60">Send a test</button>
                        @endif
                        <p x-cloak x-show="note" x-text="note" role="status" class="mt-1 text-xs text-gray-700"></p>
                    </div>
                </div>

                {{-- Right: detail --}}
                <div class="flex-1 flex-col min-w-0 {{ $selected ? 'flex' : 'hidden md:flex' }}">
                    <div class="flex items-center justify-between gap-3 px-4 sm:px-5 py-4 border-b border-gray-200">
                        <button type="button" wire:click="$set('selectedRecipientId', null)" class="md:hidden text-gray-500 hover:text-gray-900" aria-label="Back">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
                        </button>
                        <span class="flex-1 truncate text-xs font-semibold uppercase tracking-wide text-gray-500">
                            {{ $selected ? $selected->notification->type->label() : 'Details' }}
                        </span>
                        <div class="flex items-center gap-4">
                            @if ($unreadCount > 0)
                                <button type="button" wire:click="markAllAsRead" class="text-xs text-blue-600 hover:text-blue-800">Mark all as read</button>
                            @endif
                            <button type="button" wire:click="closeModal" class="text-gray-500 hover:text-gray-900">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>

                    <div class="flex-1 overflow-y-auto px-4 sm:px-6 py-5">
                        @if ($selected)
                            <h3 class="text-lg font-semibold text-gray-900">{{ $selected->notification->title }}</h3>
                            <p class="text-sm text-gray-700 mt-3 whitespace-pre-line leading-relaxed">{{ $selected->notification->body }}</p>
                            <p class="text-xs text-gray-500 mt-5">{{ $selected->created_at->format('d M Y, h:i A') }}</p>

                            @if ($selected->notification->action_url)
                                <a href="{{ $selected->notification->action_url }}"
                                    class="inline-block mt-6 px-4 py-2 text-sm font-medium rounded-lg bg-blue-600 hover:bg-blue-700 text-white">
                                    Open
                                </a>
                            @endif
                        @else
                            <div class="h-full flex flex-col items-center justify-center text-center text-gray-500">
                                <svg class="w-10 h-10 mb-3 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                </svg>
                                <p class="text-sm">Select a notification to view details</p>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
