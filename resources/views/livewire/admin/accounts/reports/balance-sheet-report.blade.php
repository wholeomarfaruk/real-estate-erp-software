@php
    $assets = $data['sections']['asset'];
    $liabilities = $data['sections']['liability'];
    $equity = $data['sections']['equity'];
    $otherSide = $liabilities['total'] + $equity['total'];
    $money = fn (float $value): string => number_format(abs($value) < 0.005 ? 0 : $value, 2);
@endphp

<div x-data x-init="$store.pageName = { name: 'Balance Sheet', slug: 'accounts-reports' }">
    <div class="space-y-4">

        {{-- Header --}}
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-gray-500">{{ $data['meta']['company_name'] }}</p>
                <h1 class="mt-1 text-xl font-bold text-gray-900">Balance Sheet</h1>
                <p class="mt-1 text-sm text-gray-500">{{ $data['meta']['period_label'] }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ $excelUrl }}" class="inline-flex h-10 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50">
                    Export Excel
                </a>

                @if ($supportsPdfExport)
                    <a href="{{ $pdfUrl }}" class="inline-flex h-10 items-center rounded-lg bg-gray-900 px-4 text-sm font-medium text-white transition hover:bg-gray-800">
                        Export PDF
                    </a>
                @endif
            </div>
        </div>

        {{-- Filters --}}
        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-gray-500">As of Date</label>
                    <input type="date" wire:model.live="to_date" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm flatpickr-only-date">
                </div>
                <button type="button" wire:click="resetFilters" class="inline-flex h-10 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50">
                    Reset
                </button>
            </div>
        </div>

        {{-- Does it balance? --}}
        <div class="rounded-xl border px-5 py-3 text-sm {{ $data['is_balanced'] ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-700' }}">
            @if ($data['is_balanced'])
                <span class="font-semibold">Balanced.</span> Assets {{ $money($assets['total']) }} = Liabilities + Equity {{ $money($otherSide) }}
            @else
                <span class="font-semibold">Not balanced.</span>
                Assets {{ $money($assets['total']) }}, Liabilities + Equity {{ $money($otherSide) }}, difference {{ $money($assets['total'] - $otherSide) }}.
            @endif
        </div>

        @if ($data['unclassified'] !== [])
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-3 text-sm text-amber-700">
                <p class="font-semibold">These accounts have no group, so they are not counted above. Set their group in Chart of Accounts.</p>
                @foreach ($data['unclassified'] as $item)
                    <div class="mt-1 flex items-center justify-between">
                        <span>{{ $item['name'] }}</span>
                        <span>{{ $money(abs($item['balance'])) }} {{ $item['balance'] < 0 ? 'Cr' : 'Dr' }}</span>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            @foreach ([['Assets' => $assets], ['Liabilities' => $liabilities, 'Equity' => $equity]] as $side)
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white">
                    @foreach ($side as $label => $section)
                        <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $label }}</div>

                        @forelse ($section['items'] as $item)
                            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 text-sm text-gray-700">
                                <span>{{ $item['name'] }}</span>
                                <span class="whitespace-nowrap">{{ $money($item['balance']) }}</span>
                            </div>
                        @empty
                            <div class="border-b border-gray-100 px-4 py-3 text-sm text-gray-500">Nothing here on this date.</div>
                        @endforelse

                        <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900">
                            <span>Total {{ $label }}</span>
                            <span class="whitespace-nowrap">{{ $money($section['total']) }}</span>
                        </div>
                    @endforeach

                    @if (count($side) > 1)
                        <div class="flex items-center justify-between bg-gray-50 px-4 py-3 text-sm font-semibold text-gray-900">
                            <span>Total Liabilities + Equity</span>
                            <span class="whitespace-nowrap">{{ $money($otherSide) }}</span>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
