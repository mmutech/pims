<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Procurement and Inventory Management System for electricity distribution: warehouses, catalog, suppliers, and procurement controls.">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">

        <title>{{ isset($title) ? $title.' · '.config('app.name') : config('app.name') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @fluxAppearance
    </head>
    <body class="min-h-dvh bg-zinc-50 text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-200">
        <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-zinc-900 focus:shadow-lg dark:focus:bg-zinc-800 dark:focus:text-white">Skip to content</a>

        @php
            $user = auth()->user();
            $initials = str($user->name)
                ->explode(' ')
                ->filter()
                ->map(fn ($part) => str($part)->substr(0, 1))
                ->take(2)
                ->implode('');

            $breadcrumbs = collect(explode('.', request()->route()?->getName() ?? 'dashboard'))
                ->reject(fn (string $segment): bool => in_array($segment, ['index', 'show', 'create', 'edit'], true))
                ->map(fn (string $segment): string => str($segment)->headline()->toString())
                ->filter()
                ->values();

            if ($breadcrumbs->isEmpty()) {
                $breadcrumbs = collect(['Dashboard']);
            }
        @endphp

        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200/80 bg-white/95 dark:border-zinc-800 dark:bg-zinc-900">
            <a
                href="{{ route('dashboard') }}"
                wire:navigate
                class="mx-1 flex items-center gap-3 rounded-xl border border-zinc-200/80 bg-white p-3 shadow-xs transition hover:border-zinc-300 hover:shadow-sm dark:border-zinc-700/70 dark:bg-zinc-800/60 dark:hover:border-zinc-600"
            >
                <span class="relative grid size-10 shrink-0 place-items-center rounded-xl bg-navy-900 text-white shadow-sm dark:bg-navy-700">
                    <flux:icon name="cube" variant="micro" class="size-5" />
                    <span aria-hidden="true" class="absolute -bottom-1 -end-1 size-2.5 rounded-full bg-secondary-400 ring-2 ring-white dark:ring-zinc-800"></span>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ config('app.name') }}</span>
                    <span class="block truncate text-[11px] font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Procurement &amp; Inventory</span>
                </span>
            </a>

            <flux:sidebar.nav>
                @can('dashboard.view')
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        Dashboard
                    </flux:sidebar.item>
                @endcan

                <!-- <flux:sidebar.item icon="bell" :href="route('notifications.index')" :current="request()->routeIs('notifications.*')" wire:navigate>
                    Notifications
                </flux:sidebar.item> -->

                @can('viewAny', App\Domain\Organization\Models\BusinessUnit::class || 'viewAny', App\Domain\Organization\Models\Department::class || 'viewAny', App\Domain\Organization\Models\CostCenter::class || 'viewAny', App\Domain\Organization\Models\Project::class || 'viewAny', App\Domain\Warehouse\Models\Warehouse::class)
                    <flux:sidebar.group heading="Organization" expandable :expanded="request()->routeIs('organization.*')">
                        <flux:sidebar.item icon="building-office-2" :href="route('organization.business-units.index')" :current="request()->routeIs('organization.business-units.*')" wire:navigate>Business Units</flux:sidebar.item>
                        <flux:sidebar.item icon="building-office" :href="route('organization.departments.index')" :current="request()->routeIs('organization.departments.*')" wire:navigate>Departments</flux:sidebar.item>
                        <flux:sidebar.item icon="calculator" :href="route('organization.cost-centers.index')" :current="request()->routeIs('organization.cost-centers.*')" wire:navigate>Cost Centres</flux:sidebar.item>
                        <flux:sidebar.item icon="briefcase" :href="route('organization.projects.index')" :current="request()->routeIs('organization.projects.*')" wire:navigate>Projects</flux:sidebar.item>
                        <flux:sidebar.item icon="building-storefront" :href="route('warehouses.index')" :current="request()->routeIs('warehouses.*')" wire:navigate>
                            Warehouses
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('viewAny', App\Domain\Catalog\Models\Item::class)
                    <flux:sidebar.group heading="Catalog" expandable :expanded="request()->routeIs('catalog.*')">
                        <flux:sidebar.item icon="cube" :href="route('catalog.items.index')" :current="request()->routeIs('catalog.items.*')" wire:navigate>Items</flux:sidebar.item>
                        <flux:sidebar.item icon="tag" :href="route('catalog.categories.index')" :current="request()->routeIs('catalog.categories.*')" wire:navigate>Categories</flux:sidebar.item>
                        <flux:sidebar.item icon="scale" :href="route('catalog.units.index')" :current="request()->routeIs('catalog.units.*')" wire:navigate>Units of Measure</flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('viewAny', App\Domain\Supplier\Models\Supplier::class)
                    <flux:sidebar.item icon="truck" :href="route('suppliers.index')" :current="request()->routeIs('suppliers.*')" wire:navigate>
                        Suppliers
                    </flux:sidebar.item>
                @endcan

                @if (
                    auth()->user()->can('viewAny', App\Domain\Procurement\Models\PurchaseRequisition::class)
                    || auth()->user()->can('viewAny', App\Domain\Procurement\Models\RequestForQuotation::class)
                    || auth()->user()->can('viewAny', App\Domain\Procurement\Models\SupplierQuotation::class)
                    || auth()->user()->can('viewAny', App\Domain\Procurement\Models\PurchaseOrder::class)
                )
                    <flux:sidebar.group heading="Procurement" expandable :expanded="request()->routeIs('procurement.*')">
                        @can('viewAny', App\Domain\Procurement\Models\PurchaseRequisition::class)
                            <flux:sidebar.item icon="clipboard-document-list" :href="route('procurement.requisitions.index')" :current="request()->routeIs('procurement.requisitions.*')" wire:navigate>Requisitions</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Procurement\Models\RequestForQuotation::class)
                            <flux:sidebar.item icon="document-magnifying-glass" :href="route('procurement.rfqs.index')" :current="request()->routeIs('procurement.rfqs.*')" wire:navigate>Requests for Quotation</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Procurement\Models\SupplierQuotation::class)
                            <flux:sidebar.item icon="receipt-percent" :href="route('procurement.quotations.index')" :current="request()->routeIs('procurement.quotations.*') || request()->routeIs('procurement.evaluations.*')" wire:navigate>Supplier Quotations</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Procurement\Models\PurchaseOrder::class)
                            <flux:sidebar.item icon="shopping-cart" :href="route('procurement.orders.index')" :current="request()->routeIs('procurement.orders.*')" wire:navigate>Purchase Orders</flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endif

                @if (
                    auth()->user()->can('viewAny', App\Domain\Receiving\Models\StoreReceiptAdvice::class)
                    || auth()->user()->can('viewAny', App\Domain\Receiving\Models\GoodsReceivedNote::class)
                    || auth()->user()->can('viewAny', App\Domain\Receiving\Models\SupplierReturn::class)
                )
                    <flux:sidebar.group heading="Receiving" expandable :expanded="request()->routeIs('receiving.*')">
                        @can('viewAny', App\Domain\Receiving\Models\StoreReceiptAdvice::class)
                            <flux:sidebar.item icon="inbox-arrow-down" :href="route('receiving.sra.index')" :current="request()->routeIs('receiving.sra.*')" wire:navigate>Receipt Advices</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Receiving\Models\GoodsReceivedNote::class)
                            <flux:sidebar.item icon="document-check" :href="route('receiving.grn.index')" :current="request()->routeIs('receiving.grn.*')" wire:navigate>Goods Received Notes</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Receiving\Models\SupplierReturn::class)
                            <flux:sidebar.item icon="arrow-uturn-left" :href="route('receiving.returns.index')" :current="request()->routeIs('receiving.returns.*')" wire:navigate>Supplier Returns</flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endif

                @if (
                    auth()->user()->can('viewAny', App\Domain\Inventory\Models\InventoryBalance::class)
                    || auth()->user()->can('viewAny', App\Domain\Inventory\Models\StockTransaction::class)
                )
                    <flux:sidebar.group heading="Inventory" expandable :expanded="request()->routeIs('inventory.*')">
                        @can('viewAny', App\Domain\Inventory\Models\InventoryBalance::class)
                            <flux:sidebar.item icon="squares-2x2" :href="route('inventory.balances.index')" :current="request()->routeIs('inventory.balances.*')" wire:navigate>Balances</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Inventory\Models\StockTransaction::class)
                            <flux:sidebar.item icon="arrows-right-left" :href="route('inventory.transactions.index')" :current="request()->routeIs('inventory.transactions.*')" wire:navigate>Stock Transactions</flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endif

                @if (
                    auth()->user()->can('viewAny', App\Domain\Stocktaking\Models\StockAdjustment::class)
                    || auth()->user()->can('viewAny', App\Domain\Stocktaking\Models\StockCount::class)
                    || auth()->user()->can('viewAny', App\Domain\Stocktaking\Models\StockReconciliation::class)
                )
                    <flux:sidebar.group heading="Inventory Control" expandable :expanded="request()->routeIs('stocktaking.*')">
                        @can('viewAny', App\Domain\Stocktaking\Models\StockAdjustment::class)
                            <flux:sidebar.item icon="adjustments-horizontal" :href="route('stocktaking.adjustments.index')" :current="request()->routeIs('stocktaking.adjustments.*')" wire:navigate>Stock Adjustments</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Stocktaking\Models\StockCount::class)
                            <flux:sidebar.item icon="clipboard-document-check" :href="route('stocktaking.counts.index')" :current="request()->routeIs('stocktaking.counts.*')" wire:navigate>Stock Counts</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Stocktaking\Models\StockReconciliation::class)
                            <flux:sidebar.item icon="calculator" :href="route('stocktaking.reconciliations.index')" :current="request()->routeIs('stocktaking.reconciliations.*')" wire:navigate>Reconciliations</flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endif

                @if (
                    auth()->user()->can('viewAny', App\Domain\Distribution\Models\MaterialRequisition::class)
                    || auth()->user()->can('viewAny', App\Domain\Distribution\Models\StockIssue::class)
                    || auth()->user()->can('viewAny', App\Domain\Distribution\Models\StockTransfer::class)
                    || auth()->user()->can('viewAny', App\Domain\Distribution\Models\MaterialReturn::class)
                    || auth()->user()->can('distribution.project_consumption.view')
                )
                    <flux:sidebar.group heading="Distribution" expandable :expanded="request()->routeIs('distribution.*')">
                        @can('viewAny', App\Domain\Distribution\Models\MaterialRequisition::class)
                            <flux:sidebar.item icon="clipboard-document-list" :href="route('distribution.requisitions.index')" :current="request()->routeIs('distribution.requisitions.*')" wire:navigate>Material Requisitions</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Distribution\Models\StockIssue::class)
                            <flux:sidebar.item icon="arrow-up-tray" :href="route('distribution.issues.index')" :current="request()->routeIs('distribution.issues.*')" wire:navigate>Stock Issues</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Distribution\Models\StockTransfer::class)
                            <flux:sidebar.item icon="arrows-right-left" :href="route('distribution.transfers.index')" :current="request()->routeIs('distribution.transfers.*')" wire:navigate>Stock Transfers</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Distribution\Models\MaterialReturn::class)
                            <flux:sidebar.item icon="arrow-uturn-left" :href="route('distribution.returns.index')" :current="request()->routeIs('distribution.returns.*')" wire:navigate>Material Returns</flux:sidebar.item>
                        @endcan
                        @can('distribution.project_consumption.view')
                            <flux:sidebar.item icon="chart-bar" :href="route('distribution.project-consumption.index')" :current="request()->routeIs('distribution.project-consumption.*')" wire:navigate>Project Consumption</flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endif

                @can('viewAny', App\Domain\Workflow\Models\ApprovalRequest::class)
                    <flux:sidebar.group heading="Approvals" expandable :expanded="request()->routeIs('approvals.*') || request()->routeIs('delegations.*') || request()->routeIs('workflows.*')">
                        <flux:sidebar.item icon="inbox" :href="route('approvals.index')" :current="request()->routeIs('approvals.index') || request()->routeIs('approvals.show')" wire:navigate>My Approvals</flux:sidebar.item>
                        <flux:sidebar.item icon="clock" :href="route('approvals.history')" :current="request()->routeIs('approvals.history')" wire:navigate>History</flux:sidebar.item>
                        <flux:sidebar.item icon="user-plus" :href="route('delegations.index')" :current="request()->routeIs('delegations.*')" wire:navigate>Delegations</flux:sidebar.item>
                        @can('viewAny', App\Domain\Workflow\Models\ApprovalFlow::class)
                            <flux:sidebar.item icon="arrows-right-left" :href="route('workflows.index')" :current="request()->routeIs('workflows.*')" wire:navigate>Workflows</flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcan

                @if (
                    auth()->user()->can('reports.inventory.view')
                    || auth()->user()->can('reports.procurement.view')
                    || auth()->user()->can('reports.warehouse.view')
                    || auth()->user()->can('reports.project.view')
                    || auth()->user()->can('reports.audit.view')
                )
                    <flux:sidebar.group heading="Reports" expandable :expanded="request()->routeIs('reports.*')">
                        <flux:sidebar.item icon="chart-bar" :href="route('reports.index')" :current="request()->routeIs('reports.index')" wire:navigate>Report Centre</flux:sidebar.item>
                        @can('reports.inventory.view')
                            <flux:sidebar.item icon="squares-2x2" :href="route('reports.inventory')" :current="request()->routeIs('reports.inventory')" wire:navigate>Inventory</flux:sidebar.item>
                        @endcan
                        @can('reports.procurement.view')
                            <flux:sidebar.item icon="shopping-cart" :href="route('reports.procurement')" :current="request()->routeIs('reports.procurement')" wire:navigate>Procurement</flux:sidebar.item>
                        @endcan
                        @can('reports.warehouse.view')
                            <flux:sidebar.item icon="building-storefront" :href="route('reports.warehouses')" :current="request()->routeIs('reports.warehouses')" wire:navigate>Warehouses</flux:sidebar.item>
                        @endcan
                        @can('reports.project.view')
                            <flux:sidebar.item icon="briefcase" :href="route('reports.projects')" :current="request()->routeIs('reports.projects')" wire:navigate>Projects</flux:sidebar.item>
                        @endcan
                        @can('reports.audit.view')
                            <flux:sidebar.item icon="shield-check" :href="route('reports.audit')" :current="request()->routeIs('reports.audit')" wire:navigate>Audit</flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endif

                @if (auth()->user()->can('viewAny', App\Models\User::class) || auth()->user()->can('viewAny', Spatie\Permission\Models\Role::class) || auth()->user()->can('audit.view'))
                    <flux:sidebar.group heading="Administration" expandable :expanded="request()->routeIs('administration.*')">
                        @can('viewAny', App\Models\User::class)
                            <flux:sidebar.item icon="users" :href="route('administration.users.index')" :current="request()->routeIs('administration.users.*')" wire:navigate>Users</flux:sidebar.item>
                        @endcan
                        @can('viewAny', Spatie\Permission\Models\Role::class)
                            <flux:sidebar.item icon="shield-check" :href="route('administration.roles.index')" :current="request()->routeIs('administration.roles.*')" wire:navigate>Roles</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Administration\Models\DocumentSequence::class)
                            <flux:sidebar.item icon="document-text" :href="route('administration.sequences.index')" :current="request()->routeIs('administration.sequences.*')" wire:navigate>Document Sequences</flux:sidebar.item>
                        @endcan
                        @can('viewAny', App\Domain\Administration\Models\SystemSetting::class)
                            <flux:sidebar.item icon="cog-6-tooth" :href="route('administration.settings.index')" :current="request()->routeIs('administration.settings.*')" wire:navigate>Settings</flux:sidebar.item>
                        @endcan
                        @can('audit.view')
                            <flux:sidebar.item icon="clipboard-document-list" :href="route('administration.activity.index')" :current="request()->routeIs('administration.activity.*')" wire:navigate>Activity Log</flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            <div class="border-t border-zinc-200/80 pt-3 dark:border-zinc-800">
                <flux:dropdown position="top" align="start">
                    <flux:profile
                        :name="$user->name"
                        :initials="$initials"
                        class="w-full rounded-xl px-2 py-2 hover:bg-zinc-100 dark:hover:bg-white/5"
                    />
                    <flux:menu>
                        <flux:menu.heading>{{ $user->email }}</flux:menu.heading>
                        <flux:menu.separator />
                        <flux:menu.item icon="bell" :href="route('notifications.index')" wire:navigate>Notifications</flux:menu.item>
                        <flux:menu.item icon="user-circle" :href="route('profile')" wire:navigate>My Profile</flux:menu.item>
                        <flux:menu.item icon="key" :href="route('profile.password')" wire:navigate>Change Password</flux:menu.item>
                        <flux:menu.separator />
                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">Log Out</flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            </div>
        </flux:sidebar>

        <flux:header sticky class="border-b border-zinc-200/80 bg-white/90 backdrop-blur-md dark:border-zinc-800 dark:bg-zinc-900/90">
            <div class="flex min-h-14 w-full min-w-0 items-center gap-1.5 sm:gap-3">
                <flux:sidebar.toggle class="lg:hidden" icon="bars-3" />

                <span class="mx-1 hidden h-6 w-px shrink-0 bg-zinc-200 sm:block dark:bg-zinc-700" aria-hidden="true"></span>

                <nav aria-label="Breadcrumb" class="min-w-0 flex-1">
                    <ol class="flex min-w-0 items-center gap-1.5">
                        <li class="hidden shrink-0 sm:block">
                            <a
                                href="{{ route('dashboard') }}"
                                wire:navigate
                                class="flex size-7 items-center justify-center rounded-md text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-white/5 dark:hover:text-zinc-200"
                                aria-label="Dashboard"
                            >
                                <flux:icon name="home" variant="micro" class="size-4" />
                            </a>
                        </li>

                        @foreach ($breadcrumbs as $crumb)
                            <li class="hidden shrink-0 sm:block" aria-hidden="true">
                                <flux:icon name="chevron-right" variant="micro" class="size-3.5 text-zinc-400 dark:text-zinc-500" />
                            </li>
                            <li @class(['min-w-0', 'hidden sm:block' => ! $loop->last])>
                                <span @class([
                                    'block truncate text-sm',
                                    'text-zinc-500 dark:text-zinc-400' => ! $loop->last,
                                    'font-semibold text-zinc-900 dark:text-zinc-100' => $loop->last,
                                ])>{{ $crumb }}</span>
                            </li>
                        @endforeach
                    </ol>
                </nav>

                <livewire:notifications.bell />

                <flux:dropdown position="bottom" align="end">
                    <flux:button variant="ghost" square icon="sun" aria-label="Change appearance" />
                    <flux:menu>
                        <flux:menu.radio.group>
                            <flux:menu.radio x-on:click="$flux.appearance = 'light'">Light</flux:menu.radio>
                            <flux:menu.radio x-on:click="$flux.appearance = 'dark'">Dark</flux:menu.radio>
                            <flux:menu.radio x-on:click="$flux.appearance = 'system'">System</flux:menu.radio>
                        </flux:menu.radio.group>
                    </flux:menu>
                </flux:dropdown>

                <span class="hidden h-6 w-px shrink-0 bg-zinc-200 sm:block dark:bg-zinc-700" aria-hidden="true"></span>

                <flux:dropdown position="bottom" align="end">
                    <flux:profile
                        :name="$user->name"
                        :initials="$initials"
                        class="rounded-lg p-1 hover:bg-zinc-100 sm:p-1.5 dark:hover:bg-white/5 [&>span]:hidden sm:[&>span]:block"
                    />
                    <flux:menu class="min-w-56">
                        <flux:menu.heading>{{ $user->email }}</flux:menu.heading>
                        <flux:menu.separator />
                        <flux:menu.item icon="bell" :href="route('notifications.index')" wire:navigate>Notifications</flux:menu.item>
                        <flux:menu.item icon="user-circle" :href="route('profile')" wire:navigate>My Profile</flux:menu.item>
                        <flux:menu.item icon="key" :href="route('profile.password')" wire:navigate>Change Password</flux:menu.item>
                        <flux:menu.separator />
                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">Log Out</flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            </div>
        </flux:header>

        <flux:main role="main" id="main-content" tabindex="-1">
            <div class="mx-auto w-full max-w-[1600px]">
                {{ $slot }}

                <footer class="mt-12 border-t border-zinc-200/70 pt-5 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                    <div class="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between">
                        <p>&copy; {{ now()->year }} {{ config('app.name') }}. All rights reserved.</p>
                        <p class="text-zinc-400 dark:text-zinc-400">Procurement &amp; Inventory Management System</p>
                    </div>
                </footer>
            </div>
        </flux:main>

        <x-confirm-dialog />

        @fluxScripts
    </body>
</html>
