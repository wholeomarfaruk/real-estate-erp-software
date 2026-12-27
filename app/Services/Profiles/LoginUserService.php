<?php

namespace App\Services\Profiles;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\MasterProfile;
use App\Models\MasterProfileRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Lifecycle of login users managed from Master Profiles: delete (trash), restore,
 * permanent delete, and giving an existing user its master profile.
 */
class LoginUserService
{
    /** Rows that belong to the account itself and disappear with it. */
    private const OWNED_TABLES = [
        'sessions', 'panel_user', 'personal_access_tokens', 'push_subscriptions',
        'model_has_roles', 'model_has_permissions', 'notifications',
    ];

    public function __construct(private MasterProfileService $profiles) {}

    /** Move the user to the trash. The profile keeps its link, so a restore reconnects it. */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->delete();
        });
    }

    public function restore(User $user): void
    {
        $user->restore();
    }

    /** Permanently delete a trashed user. Call usage() first: linked users must stay in the trash. */
    public function forceDelete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->forceDelete();
        });
    }

    /**
     * Tables that still refer to the user: foreign keys, plain *_by / user id columns
     * and polymorphic links. The master profile's own login link does not count.
     *
     * @return array<string,int> table label => number of rows
     */
    public function usage(User $user): array
    {
        $usage = [];

        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), false) as $table) {
            if ($table === 'users' || in_array($table, self::OWNED_TABLES, true)) {
                continue;
            }

            $columns = collect(Schema::getColumns($table))->keyBy('name');
            $userColumns = collect(Schema::getForeignKeys($table))
                ->where('foreign_table', 'users')
                ->flatMap(fn ($key) => $key['columns'])
                ->merge($columns
                    ->filter(fn ($c, $name) => str_contains($c['type_name'], 'int')
                        && (str_ends_with($name, '_by') || str_ends_with($name, 'user_id')))
                    ->keys())
                ->unique()
                ->reject(fn ($name) => $table === 'master_profiles' && $name === 'user_id');
            $morphs = $columns->keys()
                ->filter(fn ($name) => str_ends_with($name, '_type'))
                ->map(fn ($name) => Str::beforeLast($name, '_type'))
                ->filter(fn ($name) => $columns->has($name . '_id'));

            if ($userColumns->isEmpty() && $morphs->isEmpty()) {
                continue;
            }

            $count = DB::table($table)->where(function ($q) use ($userColumns, $morphs, $user) {
                foreach ($userColumns as $column) {
                    $q->orWhere($column, $user->id);
                }
                foreach ($morphs as $morph) {
                    $q->orWhere(fn ($w) => $w->where($morph . '_type', $user->getMorphClass())->where($morph . '_id', $user->id));
                }
            })->count();

            if ($count > 0) {
                $usage[str_replace('_', ' ', $table)] = $count;
            }
        }

        return $usage;
    }

    /**
     * Give a user its master profile: the profile of its employee / customer record, else one
     * without a login that has the same email or phone, else a new profile.
     */
    public function ensureProfile(User $user): MasterProfile
    {
        return DB::transaction(function () use ($user) {
            if ($linked = MasterProfile::where('user_id', $user->id)->first()) {
                return $linked;
            }

            $email = $user->email ? Str::lower(trim($user->email)) : null;
            $phone = $this->profiles->normalizePhone($user->phone);

            $profile = $this->profileOfModuleRecord($user)
                ?? ($email ? MasterProfile::whereNull('user_id')->where('email', $email)->first() : null)
                ?? ($phone ? MasterProfile::whereNull('user_id')->where('phone', $phone)->first() : null)
                ?? MasterProfile::create([
                    'name'       => $user->name,
                    'email'      => $email,
                    'phone'      => $phone,
                    'address'    => $user->address,
                    'created_by' => auth()->id(),
                ]);

            $this->profiles->attachUser($profile, $user);

            return $profile;
        });
    }

    private function profileOfModuleRecord(User $user): ?MasterProfile
    {
        foreach ([Employee::class, Customer::class] as $class) {
            $role = MasterProfileRole::where('linkable_type', $class)
                ->whereIn('linkable_id', $class::where('user_id', $user->id)->select('id'))
                ->first();
            $profile = $role ? MasterProfile::whereNull('user_id')->find($role->master_profile_id) : null;

            if ($profile) {
                return $profile;
            }
        }

        return null;
    }
}
