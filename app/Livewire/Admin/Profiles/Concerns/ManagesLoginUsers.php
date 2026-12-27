<?php

namespace App\Livewire\Admin\Profiles\Concerns;

use App\Models\User;
use App\Services\Profiles\LoginUserService;
use Spatie\Permission\Models\Role;

/** Who may manage which login user, plus the shared delete / restore actions. */
trait ManagesLoginUsers
{
    /** Roles only a superadmin may grant or manage. */
    protected const PROTECTED_ROLES = ['superadmin', 'admin'];

    /** Role names the current user may assign to a profile login. */
    protected function assignableRoles()
    {
        $roles = Role::orderBy('name')->pluck('name');

        return auth()->user()?->hasRole('superadmin')
            ? $roles
            : $roles->reject(fn ($r) => in_array($r, self::PROTECTED_ROLES, true))->values();
    }

    /** A non-superadmin may not take over (link / reset / re-role / delete) a privileged account. */
    protected function canManageUser(User $user): bool
    {
        return auth()->user()?->hasRole('superadmin') || ! $user->hasAnyRole(self::PROTECTED_ROLES);
    }

    /** Superadmins and your own account can never be deleted. */
    protected function canDeleteUser(User $user): bool
    {
        return auth()->user()?->can('user.delete')
            && $this->canManageUser($user)
            && ! $user->hasRole('superadmin')
            && $user->id !== auth()->id();
    }

    protected function trashUser(User $user): bool
    {
        abort_unless(auth()->user()?->can('user.delete'), 403);

        if (! $this->canDeleteUser($user)) {
            $this->dispatch('toast', type: 'error', message: 'This account cannot be deleted by you.');
            return false;
        }

        app(LoginUserService::class)->delete($user);
        $this->dispatch('toast', type: 'success', message: 'User deleted. You can restore it any time.');

        return true;
    }

    protected function restoreTrashedUser(User $user): bool
    {
        abort_unless(auth()->user()?->can('user.delete'), 403);

        if (! $this->canManageUser($user)) {
            $this->dispatch('toast', type: 'error', message: 'Only a superadmin can restore an admin account.');
            return false;
        }

        app(LoginUserService::class)->restore($user);
        $this->dispatch('toast', type: 'success', message: 'User restored with the previous password, role and panels.');

        return true;
    }

    /** Permanent delete works only on a trashed user that nothing else refers to. */
    protected function destroyTrashedUser(User $user): bool
    {
        abort_unless(auth()->user()?->can('user.delete'), 403);

        if (! $this->canDeleteUser($user)) {
            $this->dispatch('toast', type: 'error', message: 'This account cannot be deleted by you.');
            return false;
        }

        $service = app(LoginUserService::class);
        if ($usage = $service->usage($user)) {
            $list = collect($usage)->take(4)->map(fn ($count, $table) => "{$table} ({$count})")->join(', ');
            $more = count($usage) > 4 ? ' and ' . (count($usage) - 4) . ' more' : '';
            $this->dispatch('toast', type: 'error', message: "Cannot delete permanently. Still linked to: {$list}{$more}. The user stays in Deleted.");
            return false;
        }

        $service->forceDelete($user);
        $this->dispatch('toast', type: 'success', message: 'User permanently deleted');

        return true;
    }
}
