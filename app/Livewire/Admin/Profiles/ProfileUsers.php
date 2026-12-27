<?php

namespace App\Livewire\Admin\Profiles;

use App\Livewire\Admin\Profiles\Concerns\ManagesLoginUsers;
use App\Models\MasterProfile;
use App\Models\User;
use App\Services\Profiles\LoginUserService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** All login users: which profile they belong to, those without one, and deleted ones. */
class ProfileUsers extends Component
{
    use ManagesLoginUsers, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $tab = 'all';   // all | unlinked | deleted

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->resetPage();
    }

    /** Create (or match) the master profile of a user that has none. */
    public function linkProfile(LoginUserService $service, int $userId)
    {
        $this->authorizeAccess();
        abort_unless(auth()->user()->can('profile.create'), 403);
        $user = User::findOrFail($userId);

        if (! $this->canManageUser($user)) {
            $this->dispatch('toast', type: 'error', message: 'Only a superadmin can link an admin account.');
            return null;
        }

        return $this->redirectRoute('admin.profiles.show', $service->ensureProfile($user));
    }

    public function deleteUser(int $userId): void
    {
        $this->authorizeAccess();
        $this->trashUser(User::findOrFail($userId));
    }

    public function restoreUser(int $userId): void
    {
        $this->authorizeAccess();
        $this->restoreTrashedUser(User::onlyTrashed()->findOrFail($userId));
    }

    public function forceDeleteUser(int $userId): void
    {
        $this->authorizeAccess();
        $this->destroyTrashedUser(User::onlyTrashed()->findOrFail($userId));
    }

    protected function authorizeAccess(): void
    {
        abort_unless(auth()->user()?->can('profile.login.manage'), 403);
    }

    public function render(): View
    {
        $linkedIds = MasterProfile::whereNotNull('user_id')->select('user_id');
        $term = trim($this->search);

        $users = User::query()
            ->with('roles')
            ->when($this->tab === 'deleted', fn ($q) => $q->onlyTrashed())
            ->when($this->tab === 'unlinked', fn ($q) => $q->whereNotIn('id', $linkedIds))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")))
            ->orderBy('name')
            ->paginate(20);

        return view('livewire.admin.profiles.profile-users', [
            'users'    => $users,
            'profiles' => MasterProfile::whereIn('user_id', $users->pluck('id'))->get(['id', 'code', 'name', 'user_id'])->keyBy('user_id'),
            'counts'   => [
                'all'      => User::count(),
                'unlinked' => User::whereNotIn('id', $linkedIds)->count(),
                'deleted'  => User::onlyTrashed()->count(),
            ],
            'deletable'  => $users->getCollection()->mapWithKeys(fn ($u) => [$u->id => $this->canDeleteUser($u)]),
            'manageable' => $users->getCollection()->mapWithKeys(fn ($u) => [$u->id => $this->canManageUser($u)]),
        ])->layout('layouts.admin.admin');
    }
}
