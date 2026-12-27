<?php

namespace App\Services\Inventory;

use App\Enums\Inventory\StoreType;
use App\Models\Project;
use App\Models\Store;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Every project has its own store, which central stores send materials to. */
class ProjectStoreService
{
    public function ensureFor(Project $project): Store
    {
        return Store::query()->project()->where('project_id', $project->id)->first()
            ?? Store::query()->create([
                'name' => Str::limit($project->name, 240, '').' Store',
                'code' => $this->nextCode(),
                'type' => StoreType::PROJECT->value,
                'project_id' => $project->id,
                'address' => $project->location ? Str::limit($project->location, 255, '') : null,
                'status' => true,
            ]);
    }

    /** Projects that have no store yet. */
    public function missing(): Builder
    {
        return Project::query()->whereNotIn('id', Store::query()->project()->whereNotNull('project_id')->select('project_id'));
    }

    public function createMissing(): int
    {
        return DB::transaction(fn (): int => $this->missing()->get()
            ->each(fn (Project $project): Store => $this->ensureFor($project))
            ->count());
    }

    private function nextCode(): string
    {
        $number = (int) Store::query()->max('id') + 1;

        do {
            $code = 'ST'.str_pad((string) $number++, 3, '0', STR_PAD_LEFT);
        } while (Store::query()->where('code', $code)->exists());

        return $code;
    }
}
