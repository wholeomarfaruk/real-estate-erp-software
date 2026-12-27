<?php

namespace App\Services\Reports\Marketing;

use App\Models\Campaign;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\MarketingAudience;
use App\Models\Message;
use App\Models\Project;
use App\Services\Reports\TableReportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Leads are counted in the period they came in, whatever happened to them later. */
class MarketingReportService extends TableReportService
{
    private const MESSAGE_COLUMNS = ['total' => 'Messages', 'sent' => 'Sent', 'delivered' => 'Delivered', 'failed' => 'Failed', 'queued' => 'Waiting'];

    protected function definitions(): array
    {
        return [
            'lead-source'          => ['build' => 'leadSource', 'filters' => ['project'], 'dates' => true, 'from' => 'year'],
            'project-leads'        => ['build' => 'projectLeads', 'filters' => ['source'], 'dates' => true, 'from' => 'year'],
            'monthly-leads'        => ['build' => 'monthlyLeads', 'filters' => ['source', 'project'], 'dates' => true, 'from' => 'year'],
            'lost-leads'           => ['build' => 'lostLeads', 'filters' => ['source', 'project'], 'dates' => true, 'from' => 'year'],
            'campaign-performance' => ['build' => 'campaignPerformance', 'filters' => ['message_type'], 'dates' => true, 'from' => 'year'],
            'message-delivery'     => ['build' => 'messageDelivery', 'filters' => ['message_type'], 'dates' => true],
            'audience-summary'     => ['build' => 'audienceSummary'],
        ];
    }

    protected function filterOptions(string $filter): array
    {
        return match ($filter) {
            'project'      => ['Project', Project::query()->orderBy('name')->pluck('name', 'id')->all()],
            'source'       => ['Lead Source', LeadSource::query()->orderBy('name')->pluck('name', 'id')->all()],
            'message_type' => ['Type', ['sms' => 'SMS', 'email' => 'Email']],
        };
    }

    /** Which channel brings leads that buy. */
    protected function leadSource(array $filters): array
    {
        return $this->leadTable($this->leads($filters)->with('source:id,name')->get(), 'Lead Source', fn (Lead $lead): string => $lead->source?->name ?? 'No source');
    }

    protected function projectLeads(array $filters): array
    {
        return $this->leadTable($this->leads($filters)->with('project:id,name')->get(), 'Project', fn (Lead $lead): string => $lead->project?->name ?? 'No project');
    }

    protected function monthlyLeads(array $filters): array
    {
        return $this->leadTable($this->leads($filters)->orderBy('created_at')->get(), 'Month', fn (Lead $lead): string => $lead->created_at->format('M Y'), byCount: false);
    }

    protected function lostLeads(array $filters): array
    {
        $lost = $this->leads($filters)->where('status', 'lost')->with(['source:id,name', 'project:id,name', 'assignedUser:id,name'])->orderBy('created_at')->get();

        return $this->table($lost->map(fn (Lead $lead): array => [
            'date'    => $lead->created_at->format('d M Y'),
            'lead'    => $lead->lead_no,
            'name'    => $lead->name,
            'phone'   => $lead->phone,
            'source'  => $lead->source?->name,
            'project' => $lead->project?->name,
            'agent'   => $lead->assignedUser?->name,
            'reason'  => $lead->closed_reason ?: 'Not written',
        ]), ['date' => 'Came In', 'lead' => 'Lead No', 'name' => 'Name', 'phone' => 'Phone', 'source' => 'Source', 'project' => 'Project', 'agent' => 'Assigned To', 'reason' => 'Reason']);
    }

    protected function campaignPerformance(array $filters): array
    {
        $campaigns = Campaign::query()->with('audience:id,name')
            ->whereBetween(DB::raw('COALESCE(started_at, created_at)'), [$filters['from']->toDateTimeString(), $filters['to']->toDateTimeString()])
            ->when($filters['message_type'], fn (Builder $query, string $type) => $query->whereIn('type', [$type, 'both']))
            ->orderByRaw('COALESCE(started_at, created_at)')->orderBy('id')
            ->get();

        $messages = Message::query()->whereIn('campaign_id', $campaigns->pluck('id'))
            ->when($filters['message_type'], fn (Builder $query, string $type) => $query->where('type', $type))
            ->groupBy('campaign_id', 'status')->selectRaw('campaign_id, status, COUNT(*) as messages')
            ->toBase()->get()->groupBy('campaign_id');

        return $this->messageTable($campaigns->map(fn (Campaign $campaign): array => [
            'date'     => ($campaign->started_at ?? $campaign->created_at)->format('d M Y'),
            'name'     => $campaign->name,
            'type'     => $campaign->type === 'both' ? 'SMS + Email' : ($campaign->type === 'sms' ? 'SMS' : 'Email'),
            'audience' => $campaign->audience?->name,
            'status'   => $campaign->status_label,
        ] + $this->messageCounts($messages->get($campaign->id, collect()))),
            ['date' => 'Date', 'name' => 'Campaign', 'type' => 'Type', 'audience' => 'Audience', 'status' => 'Status']);
    }

    /** All messages per day: campaigns, automations and the ones sent by hand. */
    protected function messageDelivery(array $filters): array
    {
        $days = Message::query()->whereBetween('created_at', [$filters['from'], $filters['to']])
            ->when($filters['message_type'], fn (Builder $query, string $type) => $query->where('type', $type))
            ->groupByRaw('DATE(created_at), type, status')->selectRaw('DATE(created_at) as day, type, status, COUNT(*) as messages')
            ->toBase()->get()->sortBy(['day', 'type'])->groupBy(fn (object $row): string => $row->day.$row->type);

        return $this->messageTable($days->map(fn (Collection $rows): array => [
            'date' => \Carbon\Carbon::parse($rows->first()->day)->format('d M Y'),
            'type' => $rows->first()->type === 'sms' ? 'SMS' : 'Email',
        ] + $this->messageCounts($rows)), ['date' => 'Date', 'type' => 'Type']);
    }

    protected function audienceSummary(array $filters): array
    {
        $audiences = MarketingAudience::query()->withCount('campaigns')->withMax('campaigns', 'started_at')->orderBy('name')->get();

        return $this->table($audiences->map(fn (MarketingAudience $audience): array => [
            'name'      => $audience->name,
            'type'      => Str::headline($audience->type),
            'status'    => $audience->is_active ? 'Active' : 'Inactive',
            'last'      => $audience->campaigns_max_started_at ? \Carbon\Carbon::parse($audience->campaigns_max_started_at)->format('d M Y') : 'Never used',
            // People can be in more than one audience, so a total would count them twice.
            'members'   => number_format($audience->member_count),
            'campaigns' => (string) $audience->campaigns_count,
        ]), ['name' => 'Audience', 'type' => 'Type', 'status' => 'Status', 'last' => 'Last Campaign', 'members' => 'People', 'campaigns' => 'Campaigns']);
    }

    // ── Shared ───────────────────────────────────────────────────────────────

    private function leads(array $filters): Builder
    {
        return Lead::query()->whereBetween('created_at', [$filters['from'], $filters['to']])
            ->when($filters['project'] ?? null, fn (Builder $query, mixed $id) => $query->where('project_id', $id))
            ->when($filters['source'] ?? null, fn (Builder $query, mixed $id) => $query->where('lead_source_id', $id));
    }

    /** Leads by stage per group, with the share that was won. */
    private function leadTable(Collection $leads, string $heading, callable $group, bool $byCount = true): array
    {
        $figures = fn (Collection $items): array => [
            'total'       => $items->count(),
            'new'         => $items->where('status', 'new')->count(),
            'in_progress' => $items->whereIn('status', ['contacted', 'qualified', 'site_visit', 'negotiation'])->count(),
            'won'         => $won = $items->where('status', 'won')->count(),
            'lost'        => $items->where('status', 'lost')->count(),
            'rate'        => $this->percent($won, $items->count()),
        ];
        $groups = $leads->groupBy($group);

        $table = $this->table(
            ($byCount ? $groups->sortByDesc(fn (Collection $items): int => $items->count()) : $groups)->map(fn (Collection $items, string $name): array => ['name' => $name] + $figures($items)),
            ['name' => $heading],
            ['total' => 'Leads', 'new' => 'New', 'in_progress' => 'In Progress', 'won' => 'Won', 'lost' => 'Lost'],
        );

        return $this->withRate($table, 'Won %', $figures($leads)['rate']);
    }

    /** @param  Collection<int, object{status: string, messages: int}>  $rows */
    private function messageCounts(Collection $rows): array
    {
        $count = fn (string ...$statuses): int => (int) $rows->whereIn('status', $statuses)->sum('messages');

        return [
            'total'     => (int) $rows->sum('messages'),
            'sent'      => $sent = $count('sent', 'delivered', 'opened'),
            'delivered' => $count('delivered', 'opened'),
            'failed'    => $failed = $count('failed'),
            'queued'    => $count('queued'),
            'rate'      => $this->percent($sent, $sent + $failed),
        ];
    }

    private function messageTable(Collection $rows, array $texts): array
    {
        return $this->withRate($this->table($rows, $texts, self::MESSAGE_COLUMNS), 'Sent %', $this->percent($rows->sum('sent'), $rows->sum('sent') + $rows->sum('failed')));
    }

    /** Percentages cannot be added up, so the footer gets the overall one. */
    private function withRate(array $table, string $label, string $overall): array
    {
        $table['columns'][] = ['key' => 'rate', 'label' => $label, 'align' => 'right'];

        if ($table['footer']) {
            $table['footer']['rate'] = $overall;
        }

        return $table;
    }
}
