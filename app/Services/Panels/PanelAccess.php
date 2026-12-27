<?php

namespace App\Services\Panels;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/** Which panels a login may enter, and which one it is in now. */
class PanelAccess
{
    private const SESSION_KEY = 'panel';

    /** @return array<string,array<string,mixed>> slug => config, in config order */
    public function for(?User $user, ?string $area = null): array
    {
        if (! $user || ! $user->roleName()) {
            return [];
        }

        $assigned = $user->panels()->pluck('slug')->all();

        return array_filter(
            config('panels', []),
            fn (array $panel, string $slug): bool => in_array($slug, $assigned, true) && ($area === null || $panel['area'] === $area),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** The chosen panel, as long as the user still has it. */
    public function current(?User $user, ?string $area = null): ?string
    {
        $slug = session(self::SESSION_KEY);

        return $slug && array_key_exists($slug, $this->for($user, $area)) ? $slug : null;
    }

    public function enter(string $slug): void
    {
        session([self::SESSION_KEY => $slug]);
    }

    public function homeUrl(string $slug): string
    {
        return route(config("panels.{$slug}.home"));
    }

    /**
     * Sidebar of the current panel, or null for the full one.
     *
     * @return array<string,array<int,array{label:string,url:string,active:bool}>>|null
     */
    public function menu(?User $user): ?array
    {
        $menu = config('panels.' . $this->current($user) . '.menu');
        if (! $menu) {
            return null;
        }

        return $this->links($user, $menu);
    }

    /** Stock and project report links, for a login on the full sidebar that has no Reports menu of its own. */
    public function reportLinks(?User $user): array
    {
        return $user && ! $user->can('module.reports.access')
            ? $this->links($user, ['Reports' => config('panels.engineers.menu.Reports')])
            : [];
    }

    /** Menu sections with only the entries the user may open. */
    private function links(User $user, array $menu): array
    {
        return array_filter(array_map(fn (array $items): array => array_values(array_filter(array_map(
            fn (array $item): ?array => Route::has($item[1]) && ($item[2] === null || $user->can($item[2])) ? [
                'label'  => $item[0],
                'url'    => route($item[1]),
                'active' => Route::is($item[1], preg_replace('/\.(index|list)$/', '.*', $item[1])),
            ] : null,
            $items,
        ))), $menu));
    }

    /** Panel ids to pre-tick for a new login with this role. */
    public function defaultIdsFor(?string $role): array
    {
        $slugs = array_keys(array_filter(config('panels', []), fn (array $panel): bool => in_array($role, $panel['default_for'] ?? [], true)));

        return \App\Models\Panel::whereIn('slug', $slugs)->pluck('id')->map(fn ($id): string => (string) $id)->all();
    }
}
