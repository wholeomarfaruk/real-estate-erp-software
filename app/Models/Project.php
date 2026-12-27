<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Project extends Model
{
    protected $fillable = [
        'name',
        'code',
        'project_type',
        'location',
        'land_area',
        'building_area',
        'start_date',
        'end_date',
        'handover_date',
        'budget',
        'status',
        'progress_pct',
        'description',
        'documents',
        'image',
        'chief_engineer_id',
        'site_engineer_id',
        'created_by',
    ];

    protected $casts = [
        'start_date'    => 'date',
        'end_date'      => 'date',
        'handover_date' => 'date',
        'budget'        => 'decimal:2',
        'land_area'     => 'decimal:2',
        'building_area' => 'decimal:2',
        'progress_pct'  => 'integer',
        'documents'    => 'array',
        'project_type' => 'array',
        'status'       => \App\Enums\Project\Status::class,
    ];

    protected static function booted(): void
    {
        // Store access and stock requests go by the engineers list, so the site engineer must be on it.
        static::saved(function (Project $project): void {
            if ($project->site_engineer_id && ($project->wasRecentlyCreated || $project->wasChanged('site_engineer_id'))) {
                $project->engineers()->syncWithoutDetaching([$project->site_engineer_id]);
            }
        });
    }

    /** Returns display labels for all project types */
    public function typeLabels(): array
    {
        if (empty($this->project_type)) {
            return [];
        }
        return array_map(
            fn($v) => \App\Enums\Project\Type::tryFrom($v)?->label() ?? ucfirst($v),
            (array) $this->project_type
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function siteEngineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'site_engineer_id');
    }

    public function chiefEngineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chief_engineer_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function floors(): HasMany
    {
        return $this->hasMany(Floor::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function planning(): HasMany
    {
        return $this->hasMany(ProjectPlanning::class);
    }

    public function estimates(): HasMany
    {
        return $this->hasMany(ProjectEstimate::class);
    }

    public function timelinePhases(): HasMany
    {
        return $this->hasMany(TimelinePhase::class);
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    public function stockConsumptions(): HasMany
    {
        return $this->hasMany(StockConsumption::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** Projects the user may look at, on top of the project.view permission. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->seesOnlyAssignedProjects()
            ? $query->where(fn (Builder $q) => $q
                ->where('chief_engineer_id', $user->id)
                ->orWhere('site_engineer_id', $user->id)
                ->orWhereHas('engineers', fn (Builder $e) => $e->whereKey($user->id)))
            : $query;
    }

    public function isVisibleTo(User $user): bool
    {
        return ! $user->seesOnlyAssignedProjects() || static::query()->visibleTo($user)->whereKey($this->id)->exists();
    }

    public function engineers()
    {
        return $this->belongsToMany(User::class, 'engineer_projects', 'project_id', 'user_id');
    }

    /**
     * Set who works on this project: the site engineer plus the given others. Anyone else
     * is taken off, and can no longer send stock requests for it.
     */
    public function syncEngineers(array $otherUserIds): void
    {
        $this->engineers()->sync(
            collect($otherUserIds)->push($this->site_engineer_id)->filter()->map(fn ($id) => (int) $id)->unique()->all()
        );
    }

    /** Engineers on the project besides the site engineer, as form values. */
    public function otherEngineerIds(): array
    {
        return $this->engineers()->pluck('users.id')->reject(fn ($id) => $id === $this->site_engineer_id)
            ->unique()->map(fn ($id) => (string) $id)->values()->all();
    }

    /** Expense banking requests linked via the sourceable morph (request holders). */
    public function expenseRequests(): MorphMany
    {
        return $this->morphMany(BankingPaymentRequest::class, 'sourceable')
            ->where('source_type', 'expense');
    }

    /**
     * Actual posted project expenses live in the transactions ledger as single entries
     * (type=expense) that reference this project directly with the amount on the credit side
     * (money leaving the account).
     */
    public function expenseTransactions()
    {
        return Transaction::query()
            ->where('type', 'expense')
            ->whereHas('lines', fn ($l) => $l->where('credit', '>', 0))
            ->where('reference_type', self::class)
            ->where('reference_id', $this->id);
    }

    public function daysToHandover(): ?int
    {
        if (!$this->handover_date) {
            return null;
        }
        return max(0, now()->startOfDay()->diffInDays($this->handover_date->startOfDay(), false));
    }

    /** Actual money spent = posted expense transactions + material consumptions. */
    public function totalSpent(): float
    {
        $expenseSpent = (float) \App\Models\TransactionLine::query()
            ->whereHas('transaction', fn ($t) => $t->where('type', 'expense')
                ->where('reference_type', self::class)
                ->where('reference_id', $this->id))
            ->sum('credit');

        $materialSpent = (float) \App\Models\StockConsumptionItem::query()
            ->whereHas('stockConsumption', fn ($q) => $q
                ->where('project_id', $this->id)
                ->where('status', 'posted'))
            ->sum('total_price');

        return $expenseSpent + $materialSpent;
    }

    public function materialConsumptionCost(): float
    {
        return (float) \App\Models\StockConsumptionItem::query()
            ->whereHas('stockConsumption', fn ($q) => $q
                ->where('project_id', $this->id)
                ->where('status', 'posted'))
            ->sum('total_price');
    }

    public function approvedEstimate(): ?ProjectEstimate
    {
        return $this->estimates()->where('status', 'approved')->latest('version')->first();
    }
}
