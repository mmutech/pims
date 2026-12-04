<div class="space-y-6">
    <section class="overflow-hidden rounded-2xl bg-navy-900 text-white shadow-sm ring-1 ring-navy-950/20">
        <div class="flex flex-col gap-6 p-6 sm:p-8 xl:flex-row xl:items-center xl:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2 text-[11px] font-medium uppercase tracking-[0.18em] text-navy-200">
                    <span class="inline-flex items-center gap-2">
                        <span class="size-1.5 rounded-full bg-secondary-400"></span>
                        Dashboard
                    </span>
                    <span class="hidden text-navy-400 sm:inline">/</span>
                    <span class="hidden sm:inline">{{ now()->format('l, j F Y') }}</span>
                </div>

                <h1 class="mt-3 text-2xl font-semibold tracking-tight sm:text-3xl">
                    Welcome back, {{ auth()->user()->name }}
                </h1>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-navy-100/80">
                    A live view of procurement, inventory and approvals. Scope: {{ $warehouseScope }}.
                </p>

                <div class="mt-5 flex flex-wrap items-center gap-2">
                    @can('viewAny', App\Domain\Stocktaking\Models\StockCount::class)
                        <a href="{{ route('stocktaking.counts.index') }}" wire:navigate class="inline-flex items-center gap-2 rounded-lg border border-white/15 bg-white/10 px-3 py-2 text-xs font-medium text-white transition hover:bg-white/20">
                            <flux:icon name="clipboard-document-check" variant="micro" class="size-4" />
                            Stock counts
                        </a>
                    @endcan

                    @can('viewAny', App\Domain\Procurement\Models\PurchaseOrder::class)
                        <a href="{{ route('procurement.orders.index') }}" wire:navigate class="inline-flex items-center gap-2 rounded-lg border border-white/15 bg-white/10 px-3 py-2 text-xs font-medium text-white transition hover:bg-white/20">
                            <flux:icon name="shopping-cart" variant="micro" class="size-4" />
                            Purchase orders
                        </a>
                    @endcan

                    @can('viewAny', App\Domain\Workflow\Models\ApprovalRequest::class)
                        <a href="{{ route('approvals.index') }}" wire:navigate class="inline-flex items-center gap-2 rounded-lg border border-white/15 bg-white/10 px-3 py-2 text-xs font-medium text-white transition hover:bg-white/20">
                            <flux:icon name="inbox" variant="micro" class="size-4" />
                            My approvals
                        </a>
                    @endcan

                    @if (auth()->user()->canAny(['reports.inventory.view', 'reports.procurement.view', 'reports.warehouse.view', 'reports.project.view', 'reports.audit.view']))
                        <a href="{{ route('reports.index') }}" wire:navigate class="inline-flex items-center gap-2 rounded-lg bg-secondary-400 px-3 py-2 text-xs font-semibold text-navy-950 transition hover:bg-secondary-300">
                            <flux:icon name="chart-bar" variant="micro" class="size-4" />
                            Report centre
                        </a>
                    @endif
                </div>
            </div>

            <div class="grid shrink-0 grid-cols-2 gap-3 xl:w-[310px]">
                <div class="rounded-xl border border-white/10 bg-white/10 p-4 backdrop-blur">
                    <p class="text-[10px] font-medium uppercase tracking-wider text-navy-200">Today</p>
                    <p class="mt-1 text-2xl font-semibold tracking-tight">{{ now()->format('j M') }}</p>
                    <p class="mt-0.5 text-xs text-navy-200">{{ now()->format('D, Y') }}</p>
                </div>
                <div class="rounded-xl border border-white/10 bg-white/10 p-4 backdrop-blur">
                    <p class="text-[10px] font-medium uppercase tracking-wider text-navy-200">Your access</p>
                    <p class="mt-1 truncate text-sm font-semibold">{{ $userRole }}</p>
                    <p class="mt-0.5 truncate text-xs text-navy-200">{{ $warehouseScope }}</p>
                </div>
            </div>
        </div>
    </section>

    @php
        $kpiAccents = [
            ['bar' => 'bg-navy-500', 'tile' => 'bg-navy-50 text-navy-700 ring-navy-200/70 dark:bg-navy-400/10 dark:text-navy-200 dark:ring-navy-300/20'],
            ['bar' => 'bg-secondary-500', 'tile' => 'bg-secondary-50 text-secondary-700 ring-secondary-200/70 dark:bg-secondary-400/10 dark:text-secondary-300 dark:ring-secondary-300/20'],
            ['bar' => 'bg-emerald-500', 'tile' => 'bg-emerald-50 text-emerald-700 ring-emerald-200/70 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-300/20'],
            ['bar' => 'bg-sky-500', 'tile' => 'bg-sky-50 text-sky-700 ring-sky-200/70 dark:bg-sky-400/10 dark:text-sky-300 dark:ring-sky-300/20'],
            ['bar' => 'bg-violet-500', 'tile' => 'bg-violet-50 text-violet-700 ring-violet-200/70 dark:bg-violet-400/10 dark:text-violet-300 dark:ring-violet-300/20'],
            ['bar' => 'bg-orange-500', 'tile' => 'bg-orange-50 text-orange-700 ring-orange-200/70 dark:bg-orange-400/10 dark:text-orange-300 dark:ring-orange-300/20'],
        ];
    @endphp

    <section class="space-y-3">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <flux:heading size="lg">Key performance indicators</flux:heading>
                <flux:subheading>Live figures scoped to your warehouse, project and business-unit access.</flux:subheading>
            </div>
            @if (auth()->user()->canAny(['reports.inventory.view', 'reports.procurement.view', 'reports.warehouse.view', 'reports.project.view', 'reports.audit.view']))
                <flux:button size="sm" variant="ghost" :href="route('reports.index')" wire:navigate icon="chart-bar">Open report centre</flux:button>
            @endif
        </div>

        @if (! empty($kpis))
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($kpis as $index => $kpi)
                    @php
                        $accent = $kpiAccents[$index % count($kpiAccents)];
                    @endphp
                    <a
                        href="{{ route($kpi['route']) }}"
                        wire:navigate
                        class="group relative flex h-full flex-col overflow-hidden rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs transition duration-200 hover:-translate-y-0.5 hover:border-zinc-300 hover:shadow-md dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-white/20"
                    >
                        <span aria-hidden="true" class="absolute inset-x-0 top-0 h-0.5 {{ $accent['bar'] }}"></span>

                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-300">{{ $kpi['label'] }}</p>
                                <p class="mt-2 text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ $kpi['value'] }}</p>
                            </div>
                            <span class="grid size-10 shrink-0 place-items-center rounded-lg ring-1 {{ $accent['tile'] }}">
                                <flux:icon :name="$kpi['icon']" variant="outline" class="size-5" />
                            </span>
                        </div>

                        <div class="mt-4 flex items-end justify-between gap-3">
                            <p class="text-xs leading-relaxed text-zinc-500 dark:text-zinc-300">{{ $kpi['hint'] }}</p>
                            <flux:icon name="arrow-up-right" variant="micro" class="size-4 shrink-0 text-zinc-300 transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-zinc-600 dark:text-zinc-600 dark:group-hover:text-zinc-300" />
                        </div>
                    </a>
                @endforeach
            </div>
        @else
            <div class="rounded-xl border border-dashed border-zinc-200 bg-white px-6 py-10 text-center dark:border-zinc-700 dark:bg-white/[0.02]">
                <p class="text-sm font-medium text-zinc-700 dark:text-zinc-200">No indicators available</p>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-300">Your role does not include any reporting permissions yet.</p>
            </div>
        @endif
    </section>

    <div class="grid gap-6 xl:grid-cols-3">
        @if ($stockMovementChart !== null)
            @php
                $chartPoints = $stockMovementChart['points'];
                $chartMaximum = 0.0;

                foreach ($chartPoints as $point) {
                    $chartMaximum = max($chartMaximum, (float) $point['inbound'], (float) $point['outbound']);
                }

                $formatQuantity = function (float $value): string {
                    if ($value >= 1_000_000) {
                        return rtrim(rtrim(number_format($value / 1_000_000, 1), '0'), '.').'M';
                    }

                    if ($value >= 1_000) {
                        return rtrim(rtrim(number_format($value / 1_000, 1), '0'), '.').'K';
                    }

                    return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0';
                };

                $axisTicks = [1, 0.75, 0.5, 0.25, 0];
            @endphp

            <flux:card class="min-w-0 xl:col-span-2">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <flux:heading>Stock movement</flux:heading>
                        <flux:subheading>Inbound and outbound quantities over the last six months</flux:subheading>
                    </div>
                    <div class="flex items-center gap-4 text-xs text-zinc-600 dark:text-zinc-300">
                        <span class="inline-flex items-center gap-2">
                            <span class="size-2.5 rounded-sm bg-navy-600 dark:bg-navy-300"></span>
                            Inbound
                        </span>
                        <span class="inline-flex items-center gap-2">
                            <span class="size-2.5 rounded-sm bg-secondary-500"></span>
                            Outbound
                        </span>
                    </div>
                </div>

                @if ($stockMovementChart['has_data'])
                    <div
                        class="mt-6 flex gap-3"
                        role="img"
                        aria-label="Monthly inbound and outbound stock quantities"
                        aria-describedby="stock-movement-data"
                        data-chart="stock-movements"
                    >
                        <div class="flex h-52 shrink-0 flex-col justify-between text-right text-[10px] tabular-nums text-zinc-400 dark:text-zinc-400" aria-hidden="true">
                            @foreach ($axisTicks as $tick)
                                <span>{{ $formatQuantity($chartMaximum * $tick) }}</span>
                            @endforeach
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="relative h-52">
                                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                                    @foreach ($axisTicks as $index => $tick)
                                        <div @class([
                                            'absolute inset-x-0 border-t',
                                            'border-zinc-200 dark:border-zinc-700' => $index === 0,
                                            'border-dashed border-zinc-200/80 dark:border-zinc-700/60' => $index !== 0,
                                        ]) style="top: {{ (1 - $tick) * 100 }}%"></div>
                                    @endforeach
                                </div>

                                <div class="relative grid h-full grid-cols-6 items-end gap-2 sm:gap-4">
                                    @foreach ($chartPoints as $point)
                                        <div class="flex h-full min-w-0 items-end justify-center gap-1 sm:gap-1.5">
                                            <span
                                                class="w-2.5 rounded-t-sm bg-navy-600 transition-all duration-300 hover:bg-navy-500 sm:w-3.5 dark:bg-navy-300 dark:hover:bg-navy-200"
                                                style="height: {{ $point['inbound_height'] }}%"
                                                title="Inbound: {{ $point['inbound'] }} units"
                                            ></span>
                                            <span
                                                class="w-2.5 rounded-t-sm bg-secondary-500 transition-all duration-300 hover:bg-secondary-400 sm:w-3.5"
                                                style="height: {{ $point['outbound_height'] }}%"
                                                title="Outbound: {{ $point['outbound'] }} units"
                                            ></span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="mt-2 grid grid-cols-6 gap-2 sm:gap-4">
                                @foreach ($chartPoints as $point)
                                    <span class="truncate text-center text-xs text-zinc-500 dark:text-zinc-300">{{ $point['label'] }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <ul id="stock-movement-data" class="sr-only">
                        @foreach ($chartPoints as $point)
                            <li>{{ $point['label'] }}: {{ $point['inbound'] }} units inbound, {{ $point['outbound'] }} units outbound</li>
                        @endforeach
                    </ul>
                @else
                    <div class="mt-6 flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-zinc-200 bg-zinc-50/60 px-4 py-12 text-center dark:border-zinc-700 dark:bg-white/[0.02]">
                        <span class="grid size-10 place-items-center rounded-full bg-white text-zinc-400 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-500 dark:ring-zinc-700">
                            <flux:icon name="chart-bar" variant="outline" class="size-5" />
                        </span>
                        <p class="text-sm font-medium text-zinc-700 dark:text-zinc-200">No stock movements yet</p>
                        <p class="max-w-sm text-xs text-zinc-500 dark:text-zinc-300">Posted receipts and issues from the last six months will appear here.</p>
                    </div>
                @endif
            </flux:card>
        @endif

        @can('audit.view')
            <flux:card class="min-w-0 {{ $stockMovementChart !== null ? '' : 'xl:col-span-3' }}">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <flux:heading>Recent activity</flux:heading>
                        <flux:subheading>Latest changes across the system</flux:subheading>
                    </div>
                    <flux:button size="sm" variant="ghost" :href="route('administration.activity.index')" wire:navigate>View all</flux:button>
                </div>

                @if ($recentActivity->isNotEmpty())
                    <ol class="mt-5 space-y-4">
                        @foreach ($recentActivity as $activity)
                            @php
                                [$eventIcon, $eventTone] = match ($activity->event) {
                                    'created' => ['plus-circle', 'bg-emerald-50 text-emerald-600 ring-emerald-100 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-300/20'],
                                    'updated' => ['pencil-square', 'bg-sky-50 text-sky-600 ring-sky-100 dark:bg-sky-400/10 dark:text-sky-300 dark:ring-sky-300/20'],
                                    'deleted' => ['trash', 'bg-rose-50 text-rose-600 ring-rose-100 dark:bg-rose-400/10 dark:text-rose-300 dark:ring-rose-300/20'],
                                    default => ['bolt', 'bg-zinc-100 text-zinc-600 ring-zinc-200 dark:bg-white/10 dark:text-zinc-300 dark:ring-white/10'],
                                };
                            @endphp

                            <li class="flex gap-3">
                                <span class="grid size-8 shrink-0 place-items-center rounded-full ring-1 {{ $eventTone }}">
                                    <flux:icon :name="$eventIcon" variant="micro" class="size-4" />
                                </span>
                                <div @class([
                                    'min-w-0 flex-1',
                                    'border-b border-zinc-100 pb-4 dark:border-white/10' => ! $loop->last,
                                ])>
                                    <p class="text-sm leading-snug text-zinc-600 dark:text-zinc-300">
                                        <span class="font-medium text-zinc-900 dark:text-white">{{ $activity->causer?->name ?? 'System' }}</span>
                                        {{ $activity->description }}
                                    </p>
                                    <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-zinc-500 dark:text-zinc-300">
                                        <span>{{ $activity->created_at?->diffForHumans() }}</span>
                                        @if ($activity->log_name)
                                            <span class="text-zinc-300 dark:text-zinc-600">·</span>
                                            <span>{{ str($activity->log_name)->headline() }}</span>
                                        @endif
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <div class="mt-6 flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-zinc-200 bg-zinc-50/60 px-4 py-10 text-center dark:border-zinc-700 dark:bg-white/[0.02]">
                        <span class="grid size-10 place-items-center rounded-full bg-white text-zinc-400 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-500 dark:ring-zinc-700">
                            <flux:icon name="clock" variant="outline" class="size-5" />
                        </span>
                        <p class="text-sm font-medium text-zinc-700 dark:text-zinc-200">No activity recorded</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-300">Changes will appear here as soon as work starts.</p>
                    </div>
                @endif
            </flux:card>
        @endcan
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        @if ($warehouseSummary->isNotEmpty())
            <flux:card class="min-w-0">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <flux:heading>Warehouse overview</flux:heading>
                        <flux:subheading>Locations and access for the stores you can see</flux:subheading>
                    </div>
                    <flux:button size="sm" variant="ghost" :href="route('warehouses.index')" wire:navigate>View all</flux:button>
                </div>

                <div class="mt-4 space-y-1">
                    @foreach ($warehouseSummary as $warehouse)
                        <a
                            href="{{ route('warehouses.show', $warehouse) }}"
                            wire:navigate
                            class="group -mx-2 flex items-center gap-3 rounded-xl border border-transparent px-2 py-3 transition hover:border-zinc-200 hover:bg-zinc-50 dark:hover:border-white/10 dark:hover:bg-white/5"
                        >
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-navy-50 text-navy-700 ring-1 ring-navy-100 dark:bg-navy-400/10 dark:text-navy-200 dark:ring-navy-300/15">
                                <flux:icon name="building-storefront" variant="outline" class="size-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-zinc-800 dark:text-zinc-100">{{ $warehouse->name }}</p>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-300">{{ $warehouse->code }} · {{ $warehouse->city ?? 'No city' }}</p>
                            </div>
                            <div class="hidden shrink-0 items-center gap-1.5 sm:flex">
                                <flux:badge size="sm" color="zinc">{{ $warehouse->locations_count }} locations</flux:badge>
                                <flux:badge size="sm" color="zinc">{{ $warehouse->access_grants_count }} users</flux:badge>
                            </div>
                            <flux:icon name="chevron-right" variant="micro" class="size-4 shrink-0 text-zinc-300 transition group-hover:translate-x-0.5 group-hover:text-zinc-500 dark:text-zinc-600 dark:group-hover:text-zinc-300" />
                        </a>
                    @endforeach
                </div>
            </flux:card>
        @endif

        @if ($lowStockItems->isNotEmpty())
            <flux:card class="min-w-0">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <flux:heading>Reorder watchlist</flux:heading>
                        <flux:subheading>Catalog items with a reorder threshold</flux:subheading>
                    </div>
                    <flux:button size="sm" variant="ghost" :href="route('catalog.items.index')" wire:navigate>Open catalog</flux:button>
                </div>

                <div class="mt-4 space-y-1">
                    @foreach ($lowStockItems as $item)
                        <a
                            href="{{ route('catalog.items.show', $item) }}"
                            wire:navigate
                            class="group -mx-2 flex items-center gap-3 rounded-xl border border-transparent px-2 py-3 transition hover:border-zinc-200 hover:bg-zinc-50 dark:hover:border-white/10 dark:hover:bg-white/5"
                        >
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-orange-50 text-orange-600 ring-1 ring-orange-100 dark:bg-orange-400/10 dark:text-orange-300 dark:ring-orange-300/20">
                                <flux:icon name="cube" variant="outline" class="size-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-zinc-800 dark:text-zinc-100">{{ $item->name }}</p>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-300">{{ $item->code }} · reorder at {{ $item->reorder_level }}</p>
                            </div>
                            <flux:badge size="sm" color="orange">{{ $item->tracking_type->label() }}</flux:badge>
                            <flux:icon name="chevron-right" variant="micro" class="size-4 shrink-0 text-zinc-300 transition group-hover:translate-x-0.5 group-hover:text-zinc-500 dark:text-zinc-600 dark:group-hover:text-zinc-300" />
                        </a>
                    @endforeach
                </div>
            </flux:card>
        @endif
    </div>
</div>
