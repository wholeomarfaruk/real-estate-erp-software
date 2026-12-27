@php
    $icon = fn ($name, $class = 'h-4 w-4') => view('livewire.admin.profiles.partials.icon', ['name' => $name, 'class' => $class])->render();
    $btn = 'inline-flex h-8 items-center rounded-lg border border-gray-200 px-3 text-xs font-medium text-gray-600 hover:bg-gray-50';
    $danger = 'inline-flex h-8 items-center rounded-lg border border-gray-200 px-3 text-xs font-medium text-gray-600 hover:border-red-200 hover:bg-red-50 hover:text-red-600';
@endphp

<div class="min-h-screen bg-slate-50 p-4 sm:p-6" x-data x-init="$store.pageName = { name: 'Login Users', slug: 'profiles' }">
<div class="mx-auto max-w-7xl">

    <a href="{{ route('admin.profiles.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-gray-500 hover:text-gray-800">
        {!! $icon('arrow-left') !!} All profiles
    </a>

    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-gray-900">Login Users</h1>
        <p class="text-sm text-gray-500">Every account that can sign in, and the master profile it belongs to. To add a user, open a profile and set up its login.</p>
    </div>

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex gap-2 overflow-x-auto">
            @foreach (['all' => 'Active', 'unlinked' => 'Without profile', 'deleted' => 'Deleted'] as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" wire:key="tab-{{ $key }}"
                    class="inline-flex shrink-0 items-center gap-2 rounded-full border px-3.5 py-1.5 text-sm font-medium transition {{ $tab === $key ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-200 bg-white text-gray-600 hover:border-gray-300' }}">
                    {{ $label }} <span class="text-xs opacity-70">{{ $counts[$key] }}</span>
                </button>
            @endforeach
        </div>
        <div class="relative min-w-0 flex-1">
            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">{!! $icon('search') !!}</span>
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search name, email, phone…"
                class="h-10 w-full rounded-lg border border-gray-200 bg-white pl-9! pr-3! text-sm text-gray-800 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/15">
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-100 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3">User</th>
                    <th class="px-4 py-3">Role</th>
                    <th class="px-4 py-3">Master profile</th>
                    <th class="px-4 py-3">{{ $tab === 'deleted' ? 'Deleted' : 'Created' }}</th>
                    <th class="px-4 py-3 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($users as $u)
                    @php $p = $profiles->get($u->id); @endphp
                    <tr wire:key="user-{{ $u->id }}">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-900">{{ $u->name }}</p>
                            <p class="text-xs text-gray-500">{{ $u->email }}</p>
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ ucfirst($u->roles->first()?->name ?? 'No role') }}</td>
                        <td class="px-4 py-3">
                            @if ($p)
                                <a href="{{ route('admin.profiles.show', $p) }}" class="font-medium text-indigo-600 hover:underline">{{ $p->name }}</a>
                                <p class="text-xs text-gray-400">{{ $p->code }}</p>
                            @else
                                <span class="text-xs font-medium text-amber-600">No profile</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-500">{{ ($u->trashed() ? $u->deleted_at : $u->created_at)?->format('d M Y') }}</td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">
                                @if ($u->trashed())
                                    @if ($manageable[$u->id] && auth()->user()->can('user.delete'))
                                        <button type="button" wire:click="restoreUser({{ $u->id }})" class="{{ $btn }}">Restore</button>
                                    @endif
                                    @if ($deletable[$u->id])
                                        <button type="button" wire:click="forceDeleteUser({{ $u->id }})" wire:confirm="Permanently delete {{ $u->email }}? This cannot be undone." class="{{ $danger }}">Delete permanently</button>
                                    @endif
                                @else
                                    @if ($p)
                                        <a href="{{ route('admin.profiles.show', $p) }}" class="{{ $btn }}">Manage</a>
                                    @elseif ($manageable[$u->id] && auth()->user()->can('profile.create'))
                                        <button type="button" wire:click="linkProfile({{ $u->id }})" wire:confirm="Give {{ $u->email }} a master profile? A profile with the same email or phone is used if there is one." class="{{ $btn }}">Create / match profile</button>
                                    @endif
                                    @if ($deletable[$u->id])
                                        <button type="button" wire:click="deleteUser({{ $u->id }})" wire:confirm="Delete {{ $u->email }}? They can no longer sign in. You can restore the account later." class="{{ $danger }}">Delete</button>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-sm text-gray-400">No users found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $users->links() }}</div>
</div>
</div>
