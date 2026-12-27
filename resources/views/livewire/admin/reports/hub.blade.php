@php
    // Categories without a report the user may open are left out, except the one that was asked for.
    $shown = collect($categories)->filter(fn (array $cat): bool => $cat['items'] !== [])->values();
    $asked = collect($categories)->firstWhere('key', $active);
    $total = $shown->sum(fn (array $cat): int => count($cat['items']));
    $search = $shown->flatMap(fn (array $cat) => collect($cat['items'])->map(fn (array $item): array => [
        'id'    => $item['id'],
        'cat'   => $cat['key'],
        'group' => $cat['key'].'|'.$item['group'],
        'name'  => $item['name'],
        'text'  => Str::lower(implode(' ', [$item['name'], $item['desc'], $cat['name']])),
    ]))->values();
@endphp

<div class="mx-auto max-w-6xl" x-data="reportsHub">

    {{-- Search and the reports opened last --}}
    <header class="rounded-2xl bg-[#067a3d] px-5 py-6 text-white sm:px-8 sm:py-8">
        <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">Reports</h1>

        <div class="relative mt-4">
            <svg class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
            <input type="search" x-ref="q" x-model="q" aria-label="Search reports" autocomplete="off"
                   placeholder="Search {{ $total }} reports, like supplier due or salary"
                   @keydown.window="focusSearch($event)" @keydown.escape="q = ''" @keydown.enter.prevent="openFirst()"
                   class="h-14 w-full rounded-xl! border-0! bg-white pl-12! pr-4! text-base! text-gray-900 placeholder:text-gray-500! focus:outline-none! focus:ring-4! focus:ring-[#f58220]!">
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2 text-sm" x-cloak x-show="recent.length">
            <span class="text-white/80">Opened last</span>
            <template x-for="item in recent" :key="item.id">
                <a :href="urlOf(item.id)" @click="remember(item.id)" x-text="item.name"
                   class="rounded-lg bg-white/15 px-3 py-1.5 font-medium text-white hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-white"></a>
            </template>
        </div>
    </header>

    <div class="mt-5 gap-6 lg:flex lg:items-start">

        {{-- Categories --}}
        <nav aria-label="Report categories" class="-mx-3 flex gap-1 overflow-x-auto px-3 pb-3 lg:sticky lg:top-6 lg:mx-0 lg:w-56 lg:shrink-0 lg:flex-col lg:overflow-visible lg:p-0">
            @foreach ($shown->map(fn (array $cat): array => [$cat['key'], Str::beforeLast($cat['name'], ' Reports'), count($cat['items']), $cat['icon'], route('admin.reports.category', $cat['key'])])
                ->prepend(['', 'All reports', $total, null, route('admin.reports.index')]) as [$key, $name, $count, $icon, $url])
                <a href="{{ $url }}" @click="pick($event, @js($key))"
                   class="flex shrink-0 items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-[#067a3d]"
                   :class="active === @js($key) && !q.trim() ? 'bg-white text-[#067a3d]' : 'text-gray-600 hover:bg-white hover:text-gray-900'"
                   :aria-current="active === @js($key) && !q.trim() ? 'page' : false">
                    <span class="hidden h-5 w-5 shrink-0 lg:block [&>svg]:h-5 [&>svg]:w-5" aria-hidden="true">
                        {!! $icon ?? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>' !!}
                    </span>
                    <span class="whitespace-nowrap">{{ $name }}</span>
                    <span class="ml-auto text-xs tabular-nums text-gray-500" x-text="countIn(@js($key))">{{ $count }}</span>
                </a>
            @endforeach
        </nav>

        {{-- Reports --}}
        <div class="min-w-0 flex-1 space-y-4">
            @foreach ($shown as $cat)
                <section class="rounded-2xl bg-white px-3 py-5 sm:px-5" aria-labelledby="cat-{{ $cat['key'] }}"
                         :hidden="!hits.cats.has(@js($cat['key']))" @if ($active !== '' && $active !== $cat['key']) hidden @endif>
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 px-3">
                        <h2 id="cat-{{ $cat['key'] }}" class="text-lg font-semibold text-gray-900">{{ $cat['name'] }}</h2>
                        <p class="text-sm text-gray-500"><span x-text="q.trim() ? countIn(@js($cat['key'])) + ' of ' : ''"></span>{{ count($cat['items']) }} {{ Str::plural('report', count($cat['items'])) }}</p>
                    </div>

                    @foreach (collect($cat['items'])->groupBy('group') as $group => $items)
                        <div class="mt-4" :hidden="!hits.groups.has(@js($cat['key'].'|'.$group))">
                            @if ($group !== '')
                                <h3 class="px-3 text-sm font-medium text-[#067a3d]">{{ $group }}</h3>
                            @endif
                            <ul class="mt-1 grid gap-x-4 sm:grid-cols-2">
                                @foreach ($items as $item)
                                    <li :hidden="!hits.ids.has(@js($item['id']))">
                                        <a href="{{ $item['route'] }}" data-report="{{ $item['id'] }}" @click="remember(@js($item['id']))"
                                           class="group block h-full rounded-lg px-3 py-2.5 hover:bg-[#067a3d]/8 focus-visible:outline-2 focus-visible:outline-[#067a3d]">
                                            <span class="block text-sm font-medium text-gray-900 group-hover:text-[#067a3d]">{{ $item['name'] }}</span>
                                            <span class="mt-0.5 block text-[13px] leading-snug text-gray-500">{{ $item['desc'] }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </section>
            @endforeach

            @if ($asked && $asked['items'] === [])
                <p class="rounded-2xl bg-white px-6 py-10 text-center text-sm text-gray-600" x-show="active === @js($active) && !q.trim()">
                    There are no {{ $asked['name'] }} you can open yet. Pick another category or search above.
                </p>
            @endif

            <p class="rounded-2xl bg-white px-6 py-10 text-center text-sm text-gray-600" x-cloak x-show="q.trim() && !hits.ids.size" role="status">
                No report matches “<span x-text="q.trim()"></span>”. Try one word, like stock, due or salary.
            </p>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('reportsHub', () => ({
        q: '',
        active: @js($active),
        reports: @js($search),
        hits: { ids: new Set(), groups: new Set(), cats: new Set() },
        recent: [],
        storeKey: @js('reports.recent.'.auth()->id()),

        init() {
            this.filter();
            this.$watch('q', () => this.filter());
            this.$watch('active', () => this.filter());
            this.loadRecent();
            // Coming back with the browser's back button shows the page as it was left.
            window.addEventListener('pageshow', () => this.loadRecent());
        },

        // A search looks in every category; without one the picked category is shown.
        filter() {
            const words = this.words();
            const found = this.reports.filter(r => words.length ? this.matches(r, words) : !this.active || r.cat === this.active);
            this.hits = {
                ids: new Set(found.map(r => r.id)),
                groups: new Set(found.map(r => r.group)),
                cats: new Set(found.map(r => r.cat)),
            };
        },
        words() {
            return this.q.toLowerCase().split(/\s+/).filter(Boolean);
        },
        matches(report, words) {
            return words.every(word => report.text.includes(word));
        },
        countIn(key) {
            const words = this.words();
            return this.reports.filter(r => (!key || r.cat === key) && this.matches(r, words)).length;
        },

        pick(event, key) {
            if (event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            this.q = '';
            this.active = key;
            history.replaceState(history.state, '', event.currentTarget.href);
        },
        focusSearch(event) {
            if (event.key !== '/' || event.target.closest('input, textarea, select, [contenteditable]')) return;
            event.preventDefault();
            this.$refs.q.focus();
        },
        openFirst() {
            const words = this.words();
            const found = words.length ? this.reports.filter(r => this.matches(r, words)) : [];
            // A word in the name is a better guess than one in the description.
            const first = found.find(r => words.every(word => r.name.toLowerCase().includes(word))) ?? found[0];
            if (!first) return;
            this.remember(first.id);
            window.location.href = this.urlOf(first.id);
        },

        // The links come from the list on this page, so a report the user lost access to drops out.
        urlOf(id) {
            return document.querySelector(`[data-report="${id}"]`)?.href;
        },
        recentIds() {
            try {
                const ids = JSON.parse(localStorage.getItem(this.storeKey));
                return Array.isArray(ids) ? ids : [];
            } catch {
                return [];
            }
        },
        loadRecent() {
            this.recent = this.recentIds().map(id => this.reports.find(r => r.id === id)).filter(Boolean);
        },
        remember(id) {
            try {
                localStorage.setItem(this.storeKey, JSON.stringify([id, ...this.recentIds().filter(other => other !== id)].slice(0, 5)));
            } catch {}
        },
    }));
});
</script>
@endpush
