@php
    $rp = fn ($v) => 'Rp ' . number_format($v, 0, ',', '.');
    $short = function ($v) {
        if ($v >= 1_000_000) return 'Rp ' . rtrim(rtrim(number_format($v / 1_000_000, 1, '.', ''), '0'), '.') . 'M';
        if ($v >= 1_000) return 'Rp ' . round($v / 1_000) . 'K';
        return 'Rp ' . (int) $v;
    };
    $user = auth()->user();
    $roleLabel = ucwords(str_replace('-', ' ', $user->role));
    $max = max(1, $chart->max(fn ($d) => max($d['sales'], $d['purchases'])));
    // round the axis top up to a "nice" number
    $mag = 10 ** floor(log10($max));
    $axisMax = collect([1, 2, 2.5, 5, 10])->map(fn ($m) => $m * $mag)->first(fn ($v) => $v >= $max);
    $ticks = [1, 0.75, 0.5, 0.25, 0];
    $hasSales = $sales !== null;
    $hasPurchases = $purchases !== null;
@endphp

<x-app-layout>
    <x-slot name="headerNav">
        {{ __('Dashboard') }}
    </x-slot>


    <div class="dash space-y-6">
        {{-- Greeting --}}
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Hello, {{ $user->name }}</h1>
                <p class="grow-0 text-sm opacity-70">
                    {{ $seesAll ? 'Overview of all inventory activity' : 'Overview of the transactions you recorded' }}
                    &middot; last 30 days
                </p>
            </div>
            <span class="badge badge-outline badge-lg">{{ $roleLabel }}</span>
        </div>

        {{-- KPI tiles --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach (array_filter(['Sales' => $sales, 'Purchases' => $purchases]) as $label => $s)
                <div class="card bg-base-100 shadow">
                    <div class="card-body justify-start p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-sm opacity-70">{{ $label === 'Sales' ? 'Sales revenue' : 'Purchase spending' }}</span>
                            @if ($s['change'] !== null)
                                <span class="badge badge-sm {{ $s['change'] >= 0 ? 'badge-success' : 'badge-error' }}">
                                    {{ $s['change'] >= 0 ? '▲' : '▼' }} {{ abs($s['change']) }}%
                                </span>
                            @endif
                        </div>
                        <div class="text-2xl font-bold">{{ $rp($s['total']) }}</div>
                        <div class="text-xs opacity-60">
                            {{ $s['count'] }} {{ $label === 'Sales' ? 'sales' : 'purchases' }}
                            @if ($s['change'] !== null) &middot; vs previous 30 days @endif
                        </div>
                    </div>
                </div>
            @endforeach

            @if ($hasSales && $hasPurchases)
                @php $margin = $sales['total'] - $purchases['total']; @endphp
                <div class="card bg-base-100 shadow">
                    <div class="card-body justify-start p-5">
                        <span class="text-sm opacity-70">Sales minus purchases</span>
                        <div class="text-2xl font-bold {{ $margin < 0 ? 'text-error' : '' }}">{{ ($margin < 0 ? '−' : '') . $rp(abs($margin)) }}</div>
                        <div class="text-xs opacity-60">Cash in vs cash out, last 30 days</div>
                    </div>
                </div>
            @endif

            <div class="card bg-base-100 shadow">
                <div class="card-body justify-start p-5">
                    <span class="text-sm opacity-70">Stock value</span>
                    <div class="text-2xl font-bold">{{ $rp($stock['value']) }}</div>
                    <div class="text-xs opacity-60">{{ number_format($stock['units'], 0, ',', '.') }} units across {{ $stock['items'] }} items</div>
                </div>
            </div>

            @unless ($hasSales && $hasPurchases)
                <div class="card bg-base-100 shadow">
                    <div class="card-body justify-start p-5">
                        <span class="text-sm opacity-70">Low stock items</span>
                        <div class="text-2xl font-bold {{ $stock['low'] ? 'text-warning' : '' }}">{{ $stock['low'] }}</div>
                        <div class="text-xs opacity-60">{{ $lowStockLimit }} units or fewer left</div>
                    </div>
                </div>
            @endunless
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Daily chart --}}
            <div class="card bg-base-100 shadow lg:col-span-2">
                <div class="card-body justify-start p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="card-title text-base">Daily {{ $hasSales && $hasPurchases ? 'sales and purchases' : ($hasSales ? 'sales' : 'purchases') }}</h2>
                        <div class="flex gap-4 text-xs">
                            @if ($hasSales)<span class="flex items-center gap-1.5"><span class="s1 inline-block h-2.5 w-2.5 rounded-sm"></span>Sales</span>@endif
                            @if ($hasPurchases)<span class="flex items-center gap-1.5"><span class="s2 inline-block h-2.5 w-2.5 rounded-sm"></span>Purchases</span>@endif
                        </div>
                    </div>
                    <p class="grow-0 text-xs opacity-60">Transaction value per day, last 14 days</p>

                    <div class="mt-4 flex">
                        <div class="relative w-14 shrink-0 text-right text-[11px] opacity-60" style="height: 15.5rem">
                            @foreach ($ticks as $t)
                                <span class="absolute right-2 -translate-y-1/2" style="top: {{ (1 - $t) * 100 }}%">{{ $short($axisMax * $t) }}</span>
                            @endforeach
                        </div>
                        <div class="flex-1">
                            <div class="relative" style="height: 15.5rem">
                                @foreach ($ticks as $t)
                                    <div class="absolute inset-x-0 border-t {{ $t == 0 ? 'border-base-content/30' : 'border-base-content/10' }}" style="top: {{ (1 - $t) * 100 }}%"></div>
                                @endforeach
                                <div class="absolute inset-0 flex">
                                    @foreach ($chart as $i => $d)
                                        <div class="day relative flex h-full flex-1 items-end justify-center gap-[2px] rounded-t px-[3px]">
                                            @if ($hasSales)<div class="bar s1 w-full max-w-[14px]" style="height: {{ $d['sales'] / $axisMax * 100 }}%"></div>@endif
                                            @if ($hasPurchases)<div class="bar s2 w-full max-w-[14px]" style="height: {{ $d['purchases'] / $axisMax * 100 }}%"></div>@endif
                                            <div class="tip absolute bottom-full z-10 mb-1 whitespace-nowrap rounded-lg bg-base-300 px-3 py-2 text-xs shadow-lg {{ $i > 9 ? 'right-0' : ($i < 4 ? 'left-0' : 'left-1/2 -translate-x-1/2') }}">
                                                <div class="mb-1 font-semibold">{{ \Illuminate\Support\Carbon::parse($d['date'])->format('D, d M Y') }}</div>
                                                @if ($hasSales)<div class="flex items-center gap-1.5"><span class="s1 inline-block h-2 w-2 rounded-sm"></span>Sales <b class="ml-auto pl-3">{{ $rp($d['sales']) }}</b></div>@endif
                                                @if ($hasPurchases)<div class="flex items-center gap-1.5"><span class="s2 inline-block h-2 w-2 rounded-sm"></span>Purchases <b class="ml-auto pl-3">{{ $rp($d['purchases']) }}</b></div>@endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            <div class="mt-1 flex text-[11px] opacity-60">
                                @foreach ($chart as $i => $d)
                                    <div class="flex-1 text-center">{{ $i % 2 === 0 ? \Illuminate\Support\Carbon::parse($d['date'])->format('d M') : '' }}</div>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <details class="mt-3 text-sm">
                        <summary class="cursor-pointer text-xs opacity-70">Show as table</summary>
                        <div class="mt-2 max-h-60 overflow-auto">
                            <table class="table table-xs">
                                <thead><tr><th>Date</th>@if ($hasSales)<th class="text-right">Sales</th>@endif @if ($hasPurchases)<th class="text-right">Purchases</th>@endif</tr></thead>
                                <tbody>
                                    @foreach ($chart as $d)
                                        <tr><td>{{ \Illuminate\Support\Carbon::parse($d['date'])->format('d M Y') }}</td>@if ($hasSales)<td class="text-right">{{ $rp($d['sales']) }}</td>@endif @if ($hasPurchases)<td class="text-right">{{ $rp($d['purchases']) }}</td>@endif</tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                </div>
            </div>

            {{-- Lowest stock --}}
            <div class="card bg-base-100 shadow">
                <div class="card-body justify-start p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="card-title text-base">Lowest stock</h2>
                        <span class="badge {{ $stock['low'] ? 'badge-warning' : 'badge-ghost' }}">{{ $stock['low'] }} low</span>
                    </div>
                    <p class="grow-0 text-xs opacity-60">Items with {{ $lowStockLimit }} units or fewer are flagged</p>
                    @php $stockMax = max($lowStockLimit * 5, $lowStock->max('stock')); @endphp
                    <div class="mt-1 space-y-3">
                        @forelse ($lowStock as $item)
                            @php $isLow = $item->stock <= $lowStockLimit; @endphp
                            <div>
                                <div class="flex justify-between text-sm">
                                    <span class="truncate pr-2">{{ $item->name }}</span>
                                    <span class="shrink-0 {{ $isLow ? 'font-semibold' : 'opacity-70' }} {{ $item->stock == 0 ? 'text-error' : '' }}">
                                        @if ($isLow)<span class="text-warning">⚠</span>@endif
                                        {{ $item->stock == 0 ? 'Out of stock' : $item->stock . ' left' }}
                                    </span>
                                </div>
                                <progress class="progress {{ $item->stock <= 3 ? 'progress-error' : ($isLow ? 'progress-warning' : 'progress-success') }} h-1.5 w-full" value="{{ $item->stock }}" max="{{ $stockMax }}"></progress>
                            </div>
                        @empty
                            <p class="grow-0 text-sm opacity-70">No items yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            @if ($hasSales)
                {{-- Top selling --}}
                <div class="card bg-base-100 shadow">
                    <div class="card-body justify-start p-5">
                        <h2 class="card-title text-base">Best-selling items</h2>
                        <p class="grow-0 text-xs opacity-60">By units sold, last 30 days</p>
                        @php $topMax = max(1, $topItems->max('qty')); @endphp
                        @forelse ($topItems as $rank => $item)
                            <div class="mt-2">
                                <div class="flex justify-between gap-2 text-sm">
                                    <span class="truncate"><span class="opacity-50">{{ $rank + 1 }}.</span> {{ $item->name }}</span>
                                    <span class="shrink-0 font-semibold">{{ $item->qty }} pcs</span>
                                </div>
                                <div class="mt-1 h-1.5 w-full rounded-full bg-base-200">
                                    <div class="s1 h-1.5 rounded-full" style="width: {{ $item->qty / $topMax * 100 }}%"></div>
                                </div>
                                <div class="mt-0.5 text-[11px] opacity-60">{{ $rp($item->revenue) }}</div>
                            </div>
                        @empty
                            <p class="mt-4 grow-0 text-sm opacity-70">No sales in the last 30 days.</p>
                        @endforelse
                    </div>
                </div>
            @endif

            {{-- Recent transactions --}}
            <div class="card bg-base-100 shadow {{ $hasSales ? 'lg:col-span-2' : 'lg:col-span-3' }}">
                <div class="card-body justify-start p-5">
                    <h2 class="card-title text-base">Recent transactions</h2>
                    <div class="overflow-x-auto">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Number</th>
                                    <th>Type</th>
                                    <th>Date</th>
                                    @if ($seesAll)<th>By</th>@endif
                                    <th class="text-right">Items</th>
                                    <th class="text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($recent as $trx)
                                    <tr class="hover">
                                        <td><a href="{{ $trx['url'] }}" class="link-hover font-mono text-xs">{{ $trx['number'] }}</a></td>
                                        <td>
                                            <span class="flex items-center gap-1.5 text-xs">
                                                <span class="{{ $trx['type'] === 'Sale' ? 's1' : 's2' }} inline-block h-2 w-2 rounded-sm"></span>{{ $trx['type'] }}
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap text-xs">{{ \Illuminate\Support\Carbon::parse($trx['date'])->format('d M Y') }}</td>
                                        @if ($seesAll)<td class="text-xs">{{ $trx['user'] }}</td>@endif
                                        <td class="text-right">{{ $trx['items'] }}</td>
                                        <td class="whitespace-nowrap text-right font-semibold">{{ $rp($trx['total']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center opacity-70">No transactions yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
