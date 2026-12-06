<div class="space-y-6">
    <x-page-header title="Stock count" description="Review count progress, variances, adjustments, and reconciliation.">
        <x-slot name="actions" class="flex flex-wrap items-center gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('stocktaking.counts.index')" wire:navigate>All counts</flux:button>
            @can('update', $count)
                <flux:button icon="pencil-square" :href="route('stocktaking.counts.edit', $count)" wire:navigate>Edit</flux:button>
            @endcan
            @can('start', $count)
                <flux:button variant="primary" icon="play" wire:click="start" data-confirm="Start this count and freeze the current on-hand snapshot?">Start count</flux:button>
            @endcan
            @can('count', $count)
                <flux:button variant="primary" icon="clipboard-document-check" wire:click="openCountModal">Record counts</flux:button>
                <flux:button variant="ghost" icon="arrow-up-tray" wire:click="openUploadModal">Upload counts</flux:button>
            @endcan
            @can('adjust', $count)
                <flux:button icon="adjustments-horizontal" wire:click="createAdjustments" data-confirm="Create one adjustment per open variance?">Create adjustments</flux:button>
            @endcan
            @can('complete', $count)
                <flux:button variant="primary" icon="check-circle" wire:click="complete" data-confirm="Complete this stock count? A posted reconciliation is required.">Complete count</flux:button>
            @endcan
            @can('cancel', $count)
                <flux:button variant="danger" icon="x-circle" wire:click="$set('showCancelModal', true)">Cancel</flux:button>
            @endcan
            <!-- @can('delete', $count)
                <flux:button variant="danger" icon="trash" wire:click="delete" data-confirm="Delete this draft stock count?">Delete</flux:button>
            @endcan -->
        </x-slot>
    </x-page-header>

    <x-domain-feedback :message="$feedback" :type="$feedbackType" />

    @if ($uploadSummary !== '' || $uploadErrors !== [])
        <div class="space-y-2 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            @if ($uploadSummary !== '')
                <p class="text-sm font-medium text-zinc-800 dark:text-zinc-100">{{ $uploadSummary }}</p>
            @endif
            @if ($uploadErrors !== [])
                <ul class="list-disc space-y-1 pl-5 text-sm text-red-700 dark:text-red-300" role="alert">
                    @foreach ($uploadErrors as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @if ($hideSystemQuantities)
        <flux:callout icon="eye-slash" color="blue">
            <flux:callout.heading>Blind count in progress</flux:callout.heading>
            <flux:callout.text>System quantities and variances are hidden while this blind count is open.</flux:callout.text>
        </flux:callout>
    @endif

    @php($countProgress = $lineTotal > 0 ? (int) round(($countedTotal / $lineTotal) * 100) : 0)

    <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <div class="bg-navy-900 px-6 py-6 text-white sm:px-8">
            <div class="flex flex-wrap items-start justify-between gap-5">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-navy-200">{{ $count->warehouse?->name ?? '—' }}</p>
                    <h2 class="mt-2 truncate text-2xl font-semibold tracking-tight sm:text-3xl">{{ $count->document_number }}</h2>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-navy-100">{{ $count->scope_description }}</p>
                </div>
                <flux:badge :color="match ($count->status) {
                    App\Enums\CountStatus::Draft => 'zinc',
                    App\Enums\CountStatus::Counting => 'blue',
                    App\Enums\CountStatus::Recount => 'purple',
                    App\Enums\CountStatus::VarianceReview => 'amber',
                    App\Enums\CountStatus::AdjustmentPending => 'orange',
                    App\Enums\CountStatus::Completed => 'green',
                    App\Enums\CountStatus::Cancelled => 'red',
                }">{{ $count->status->label() }}</flux:badge>
            </div>
        </div>
        <div class="px-6 py-5 sm:px-8">
            <div class="mb-2 flex items-center justify-between gap-3 text-sm">
                <span class="font-medium text-zinc-700 dark:text-zinc-200">Count progress</span>
                <span class="tabular-nums text-zinc-500 dark:text-zinc-400">{{ $countedTotal }} of {{ $lineTotal }} lines · {{ $countProgress }}%</span>
            </div>
            <div
                class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"
                role="progressbar"
                aria-label="Count progress"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow="{{ $countProgress }}"
            >
                <div class="h-full rounded-full bg-accent transition-[width] duration-300" style="width: {{ $countProgress }}%"></div>
            </div>
        </div>
    </section>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <flux:card class="flex items-center gap-4">
            <span class="grid size-11 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300">
                <flux:icon name="squares-2x2" class="size-5" />
            </span>
            <div>
                <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">Count lines</flux:text>
                <flux:heading size="xl" class="mt-1 tabular-nums">{{ number_format($lineTotal) }}</flux:heading>
            </div>
        </flux:card>

        <flux:card class="flex items-center gap-4">
            <span class="grid size-11 shrink-0 place-items-center rounded-lg bg-green-50 text-green-700 dark:bg-green-950/50 dark:text-green-300">
                <flux:icon name="clipboard-document-check" class="size-5" />
            </span>
            <div>
                <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">Counted</flux:text>
                <flux:heading size="xl" class="mt-1 tabular-nums">{{ number_format($countedTotal) }}</flux:heading>
            </div>
        </flux:card>

        @unless ($hideSystemQuantities)
            <flux:card class="flex items-center gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-lg bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300">
                    <flux:icon name="exclamation-triangle" class="size-5" />
                </span>
                <div>
                    <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">Open variances</flux:text>
                    <flux:heading size="xl" class="mt-1 tabular-nums">{{ number_format($openVariances->count()) }}</flux:heading>
                </div>
            </flux:card>
        @endunless

        <flux:card class="flex items-center gap-4">
            <span class="grid size-11 shrink-0 place-items-center rounded-lg bg-purple-50 text-purple-700 dark:bg-purple-950/50 dark:text-purple-300">
                <flux:icon name="adjustments-horizontal" class="size-5" />
            </span>
            <div>
                <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">Adjustments raised</flux:text>
                <flux:heading size="xl" class="mt-1 tabular-nums">{{ number_format($count->adjustments->count()) }}</flux:heading>
            </div>
        </flux:card>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <flux:card class="space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <flux:heading>Count details</flux:heading>
                    <flux:subheading>Scope, timing, and accountability</flux:subheading>
                </div>
            </div>

            <dl class="grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Count type</dt>
                    <dd class="text-sm font-medium">{{ $count->count_type->label() }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Snapshot</dt>
                    <dd class="text-sm font-medium">{{ $count->snapshot_at?->format('d M Y H:i') ?? 'Not started' }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Scheduled by</dt>
                    <dd class="text-sm font-medium">{{ $count->creator?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Tolerances</dt>
                    <dd class="text-sm font-medium">{{ rtrim(rtrim($count->tolerance_quantity, '0'), '.') }} qty / {{ number_format((float) $count->tolerance_value, 2) }} value</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Completed</dt>
                    <dd class="text-sm font-medium">{{ $count->completed_at?->format('d M Y H:i') ?? 'Not completed' }}</dd>
                </div>
                @if ($count->cancelled_at)
                    <div class="sm:col-span-2">
                        <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Cancellation</dt>
                        <dd class="text-sm font-medium">{{ $count->cancellation_reason }}</dd>
                    </div>
                @endif
            </dl>

            <div>
                <flux:heading size="sm">Scope</flux:heading>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($count->scopes as $scope)
                        <flux:badge size="sm" color="zinc">
                            {{ $scope->location?->name ?? $scope->category?->name ?? $scope->item?->name ?? 'All warehouse stock' }}
                            @if ($scope->include_zero_balances)
                                · zero balances
                            @endif
                        </flux:badge>
                    @endforeach
                </div>
            </div>
        </flux:card>
        <!-- // Adjustment approval & posting card -->
        @unless ($hideSystemQuantities)
            <flux:card class="space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <flux:heading>Adjustment approval &amp; posting</flux:heading>
                        <flux:subheading>Review the linked adjustment workflow before it reaches the inventory ledger.</flux:subheading>
                    </div>
                    <flux:badge size="sm" :color="$adjustmentStatusColor">{{ $adjustmentStatus }}</flux:badge>
                </div>

                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                        <dt class="text-xs text-zinc-500 dark:text-zinc-400">Documents</dt>
                        <dd class="mt-1 text-sm font-semibold">{{ $count->adjustments->count() }}</dd>
                    </div>
                    <div class="rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                        <dt class="text-xs text-zinc-500 dark:text-zinc-400">Pending approval</dt>
                        <dd class="mt-1 text-sm font-semibold">{{ $pendingAdjustmentCount }}</dd>
                    </div>
                    <div class="rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                        <dt class="text-xs text-zinc-500 dark:text-zinc-400">Approved</dt>
                        <dd class="mt-1 text-sm font-semibold">{{ $approvedAdjustmentCount }}</dd>
                    </div>
                    <div class="rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                        <dt class="text-xs text-zinc-500 dark:text-zinc-400">Posted</dt>
                        <dd class="mt-1 text-sm font-semibold">{{ $postedAdjustmentCount }}</dd>
                    </div>
                </dl>

                <div class="flex items-center justify-between border-t border-zinc-200 pt-3 text-sm dark:border-zinc-700">
                    <span class="text-zinc-500 dark:text-zinc-400">Total adjustment value</span>
                    <span class="font-mono font-semibold">{{ number_format($adjustmentValue, 2) }}</span>
                </div>

                <div class="flex flex-wrap gap-2">
                    @if ($approvableAdjustmentCount > 0)
                        <flux:button
                            size="sm"
                            variant="primary"
                            icon="check"
                            wire:click="approveCountAdjustments"
                            data-confirm="Approve all pending count adjustments assigned to you? Completed approvals post automatically."
                        >
                            Approve count adjustments ({{ $approvableAdjustmentCount }})
                        </flux:button>
                    @endif
                    @if ($postableAdjustmentCount > 0)
                        <flux:button
                            size="sm"
                            variant="primary"
                            icon="arrow-down-tray"
                            wire:click="$set('showPostAdjustmentsModal', true)"
                        >
                            Post count adjustments ({{ $postableAdjustmentCount }})
                        </flux:button>
                    @endif
                    @if ($postedAdjustmentCount === $count->adjustments->count() && $count->adjustments->isNotEmpty())
                        <flux:text class="self-center text-xs text-green-600 dark:text-green-400">
                            All adjustments are posted to the inventory ledger.
                        </flux:text>
                    @endif
                </div>
            </flux:card>
        @endunless

        <!-- // Reconciliation card -->
        @if($postableAdjustmentCount > 0 || $reconciliation)
        <flux:card class="space-y-4">
            <div class="flex items-center justify-between">
                <flux:heading>Reconciliation</flux:heading>
                @if ($reconciliation)
                    <flux:badge size="sm" :color="match ($reconciliation->status) {
                        App\Enums\ReconciliationStatus::Draft => 'amber',
                        App\Enums\ReconciliationStatus::Approved => 'blue',
                        App\Enums\ReconciliationStatus::Posted => 'green',
                    }">{{ $reconciliation->status->label() }}</flux:badge>
                @endif
            </div>

            @if ($reconciliation)
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Snapshot</dt><dd class="font-mono">{{ rtrim(rtrim($reconciliation->snapshot_quantity, '0'), '.') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Movements</dt><dd class="font-mono">{{ rtrim(rtrim($reconciliation->movement_quantity, '0'), '.') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Adjustments</dt><dd class="font-mono">{{ rtrim(rtrim($reconciliation->adjustment_quantity, '0'), '.') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Ledger</dt><dd class="font-mono">{{ rtrim(rtrim($reconciliation->final_quantity, '0'), '.') }}</dd></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-2 dark:border-zinc-700"><dt class="text-zinc-500 dark:text-zinc-400">Difference</dt><dd class="font-mono font-semibold">{{ rtrim(rtrim($reconciliation->difference_quantity, '0'), '.') }}</dd></div>
                </dl>

                <div class="space-y-2 text-xs text-zinc-500 dark:text-zinc-400">
                    <div>Prepared by {{ $reconciliation->preparedBy?->name ?? '—' }} on {{ $reconciliation->approved_at?->format('d M Y H:i') ?? $reconciliation->posted_at?->format('d M Y H:i') ?? '—' }}</div>
                    @if ($reconciliation->approvedBy)
                        <div>Approved by {{ $reconciliation->approvedBy->name }}</div>
                    @endif
                </div>

                <div class="flex flex-col gap-2">
                    @if ($count->snapshot_at !== null && $reconciliation->status === App\Enums\ReconciliationStatus::Draft)
                        @can('reconcile', $count)
                            <flux:button size="sm" icon="arrow-path" wire:click="prepareReconciliation" data-confirm="Recalculate this reconciliation from the current ledger?">Recalculate</flux:button>
                        @endcan
                        @can('approve', $reconciliation)
                            <flux:button size="sm" variant="primary" icon="check" wire:click="approveReconciliation({{ $reconciliation->id }})" data-confirm="Approve this reconciliation?">Approve</flux:button>
                        @endcan
                    @endif
                    @if ($reconciliation->status === App\Enums\ReconciliationStatus::Approved)
                        @can('post', $reconciliation)
                            <flux:button size="sm" variant="primary" icon="lock-closed" wire:click="postReconciliation({{ $reconciliation->id }})" data-confirm="Post this reconciliation? The count can then be completed.">Post reconciliation</flux:button>
                        @endcan
                    @endif
                    @if ($reconciliation->status === App\Enums\ReconciliationStatus::Posted)
                        <flux:text class="text-xs text-green-600 dark:text-green-400">Reconciliation posted on {{ $reconciliation->posted_at?->format('d M Y H:i') }}.</flux:text>
                    @endif
                </div>
            @else
                <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">
                    No reconciliation has been prepared. The equation is snapshot + post-snapshot movements + posted adjustments = current ledger.
                </flux:text>
                @if ($count->snapshot_at !== null)
                    @can('reconcile', $count)
                        <flux:button class="w-full" size="sm" variant="primary" icon="calculator" wire:click="prepareReconciliation">Prepare reconciliation</flux:button>
                    @endcan
                @endif
            @endif
        </flux:card>
        @endif
    </div>

    <flux:card class="space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <flux:heading>Count lines</flux:heading>
                <flux:subheading>Search, review, and page through the counted items. Expected quantities include ledger movements since the snapshot.</flux:subheading>
            </div>
            <flux:badge size="sm" :color="$countProgress === 100 ? 'green' : 'zinc'">{{ $countedTotal }}/{{ $lineTotal }} counted</flux:badge>
        </div>

        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_10rem]">
            <flux:input
                wire:model.live.debounce.300ms="lineSearch"
                placeholder="Search item, code, batch, or serial"
                icon="magnifying-glass"
                aria-label="Search count lines"
            />
            <div>
                <flux:select wire:model.live="linePerPage" aria-label="Rows per page">
                    <option value="10">10 rows</option>
                    <option value="25">25 rows</option>
                    <option value="50">50 rows</option>
                </flux:select>
                @error('linePerPage')
                    <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <flux:table :paginate="$countItems" class="w-full table-fixed">
            <flux:table.columns>
                <flux:table.column class="w-[28%]">Item</flux:table.column>
                @unless ($hideSystemQuantities)
                    <flux:table.column class="hidden w-[12%] sm:table-cell" align="end">System</flux:table.column>
                @endunless
                <flux:table.column class="w-[14%]" align="end">Counted</flux:table.column>
                @unless ($hideSystemQuantities)
                    <flux:table.column class="hidden w-[12%] sm:table-cell" align="end">Variance</flux:table.column>
                @endunless
                <flux:table.column class="hidden w-[18%] md:table-cell">Counted by</flux:table.column>
                <flux:table.column class="hidden w-[7%] lg:table-cell" align="end">Recounts</flux:table.column>
                <flux:table.column class="w-[9%]" align="end">Actions</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($countItems as $item)
                    <flux:table.row :key="$item->id">
                        <flux:table.cell class="whitespace-normal">
                            <div class="break-words font-medium">{{ $item->item?->name }}</div>
                            <div class="break-words text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $item->item?->code }}
                                · {{ $item->item?->baseUnit?->code ?? '—' }}
                                @if ($item->batch)
                                    · {{ $item->batch->batch_number }}
                                @elseif ($item->serialNumber)
                                    · {{ $item->serialNumber->serial_number }}
                                @endif
                            </div>
                        </flux:table.cell>
                        @unless ($hideSystemQuantities)
                            <flux:table.cell class="hidden sm:table-cell" align="end">{{ rtrim(rtrim($item->system_quantity, '0'), '.') }}</flux:table.cell>
                        @endunless
                        <flux:table.cell class="tabular-nums" align="end">
                            {{ $item->counted_quantity !== null ? rtrim(rtrim($item->counted_quantity, '0'), '.') : '—' }}
                        </flux:table.cell>
                        @unless ($hideSystemQuantities)
                            <flux:table.cell class="hidden sm:table-cell" align="end">
                                @if ($item->variance_quantity !== null)
                                    <span @class([
                                        'font-medium',
                                        'text-red-600 dark:text-red-400' => (float) $item->variance_quantity < 0,
                                        'text-green-600 dark:text-green-400' => (float) $item->variance_quantity > 0,
                                    ])>{{ rtrim(rtrim($item->variance_quantity, '0'), '.') }}</span>
                                @else
                                    —
                                @endif
                            </flux:table.cell>
                        @endunless
                        <flux:table.cell class="hidden whitespace-normal md:table-cell">
                            @if ($item->countedBy)
                                <div class="break-words text-sm">{{ $item->countedBy->name }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $item->counted_at?->format('d M Y H:i') }}</div>
                            @else
                                <span class="text-zinc-500 dark:text-zinc-400">Not counted</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="hidden lg:table-cell" align="end">{{ $item->recounts->count() }}</flux:table.cell>
                        <flux:table.cell align="end">
                            @can('recount', $count)
                                <flux:button size="sm" variant="ghost" icon="arrow-path" aria-label="Record recount" wire:click="openRecountModal({{ $item->id }})" />
                            @endcan
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="{{ $hideSystemQuantities ? 5 : 7 }}" class="py-10 text-center text-zinc-500 dark:text-zinc-400">
                            {{ $lineSearch !== '' ? 'No count lines match your search.' : 'This count has no lines yet. Start the count to capture the current snapshot.' }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    @unless ($hideSystemQuantities)
        <flux:card class="space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <flux:heading>Variance analysis</flux:heading>
                    <flux:subheading>{{ $openVariances->count() }} open variances.</flux:subheading>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_10rem]">
                <flux:input
                    wire:model.live.debounce.300ms="varianceSearch"
                    placeholder="Search variance item or code"
                    icon="magnifying-glass"
                    aria-label="Search variance analysis"
                />
                <div>
                    <flux:select wire:model.live="variancePerPage" aria-label="Variance rows per page">
                        <option value="10">10 rows</option>
                        <option value="25">25 rows</option>
                        <option value="50">50 rows</option>
                    </flux:select>
                    @error('variancePerPage')
                        <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <flux:table :paginate="$variances">
                <flux:table.columns>
                    <flux:table.column>Item</flux:table.column>
                    <flux:table.column>Type</flux:table.column>
                    <flux:table.column align="end">Quantity</flux:table.column>
                    <flux:table.column align="end">Value</flux:table.column>
                    <flux:table.column>Tolerance</flux:table.column>
                    <flux:table.column>Resolution</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($variances as $variance)
                        <flux:table.row :key="$variance->id">
                            <flux:table.cell>{{ $variance->stockCountItem?->item?->name ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $variance->variance_type->label() }}</flux:table.cell>
                            <flux:table.cell align="end">{{ rtrim(rtrim($variance->quantity, '0'), '.') }}</flux:table.cell>
                            <flux:table.cell align="end">{{ number_format((float) $variance->value, 2) }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($variance->tolerance_breached)
                                    <flux:badge size="sm" color="red">Breached</flux:badge>
                                @else
                                    <flux:badge size="sm" color="green">Within</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm">{{ $variance->resolution->label() }}</flux:badge>
                                @if ($variance->adjustment)
                                    <a href="{{ route('stocktaking.adjustments.show', $variance->adjustment) }}" wire:navigate class="ml-1 text-xs hover:underline">{{ $variance->adjustment->document_number }}</a>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="py-8 text-center text-zinc-500 dark:text-zinc-400">
                                {{ $varianceSearch !== '' ? 'No variances match your search.' : 'No variances have been identified.' }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endunless

    <flux:modal wire:model="showCountModal" class="md:w-[64rem]">
        <form wire:submit="saveCounts" class="space-y-4">
            <div>
                <flux:heading size="lg">Record counted quantities</flux:heading>
                <flux:subheading>Leave a line blank to skip it. Recording quantities moves the count into variance review.</flux:subheading>
            </div>

            <div class="max-h-[28rem] overflow-y-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Item</flux:table.column>
                        <flux:table.column>Batch</flux:table.column>
                        @unless ($hideSystemQuantities)
                            <flux:table.column align="end">System</flux:table.column>
                        @endunless
                        <flux:table.column align="end">Counted</flux:table.column>
                        <flux:table.column>Notes</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($countLines as $index => $line)
                            <flux:table.row :key="$line['stock_count_item_id']">
                                <flux:table.cell>
                                    <div class="font-medium">{{ $line['item'] }}</div>
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $line['code'] }}</div>
                                </flux:table.cell>
                                <flux:table.cell>{{ $line['batch'] }}</flux:table.cell>
                                @unless ($hideSystemQuantities)
                                    <flux:table.cell align="end">{{ rtrim(rtrim($line['system_quantity'], '0'), '.') }}</flux:table.cell>
                                @endunless
                                <flux:table.cell align="end">
                                    <flux:input wire:model="countLines.{{ $index }}.counted_quantity" type="number" step="0.0001" min="0" class="ml-auto w-28" />
                                </flux:table.cell>
                                <flux:table.cell>
                                    <flux:input wire:model="countLines.{{ $index }}.notes" placeholder="Optional note" />
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showCountModal', false)">Cancel</flux:button>
                <flux:button type="submit" variant="primary">Save counted quantities</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model="showUploadModal" class="md:w-[44rem]">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Upload counted quantities</flux:heading>
                <flux:subheading>
                    Import XLSX or CSV rows for this count. Rows are matched by item code and optional batch number; the count line is resolved automatically. Blank counted quantities are skipped.
                </flux:subheading>
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" wire:click="downloadTemplate('xlsx')">XLSX template</flux:button>
                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" wire:click="downloadTemplate('csv')">CSV template</flux:button>
            </div>

            <div>
                <label class="block text-sm font-medium text-zinc-700 dark:text-zinc-200" for="count-import-file">Spreadsheet</label>
                <input id="count-import-file" type="file" wire:model="upload" accept=".xlsx,.csv,.txt"
                    class="mt-2 block w-full text-sm text-zinc-600 file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:font-medium dark:text-zinc-300 dark:file:bg-zinc-700" />
                @error('upload')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    Maximum 5 MB. Use the downloaded sheet as the template and enter quantities against the prefilled item codes. Batch numbers are only needed for batch-tracked lines.
                </p>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showUploadModal', false)">Close</flux:button>
                <flux:button type="button" variant="primary" icon="arrow-up-tray" wire:click="importCounts">Upload counts</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal wire:model="showPostAdjustmentsModal" class="md:w-[30rem]">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Post count adjustments</flux:heading>
                <flux:subheading>
                    Post {{ $postableAdjustmentCount }} {{ \Illuminate\Support\Str::plural('adjustment', $postableAdjustmentCount) }} to the inventory ledger? Approved adjustments must pass all required checks before posting.
                </flux:subheading>
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showPostAdjustmentsModal', false)">
                    Cancel
                </flux:button>
                <flux:button type="button" variant="primary" icon="arrow-down-tray" wire:click="postCountAdjustments">
                    Confirm posting
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal wire:model="showRecountModal" class="md:w-96">
        <form wire:submit="saveRecount" class="space-y-4">
            <div>
                <flux:heading size="lg">Record recount</flux:heading>
                <flux:subheading>
                    {{ $recountItem?->item?->name ?? 'Count line' }}
                    @if ($recountItem?->batch)
                        · {{ $recountItem->batch->batch_number }}
                    @endif
                </flux:subheading>
            </div>
            <flux:input wire:model="recountQuantity" type="number" step="0.0001" min="0" label="Recounted quantity" required />
            <flux:textarea wire:model="recountNotes" label="Notes" rows="3" />
            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showRecountModal', false)">Cancel</flux:button>
                <flux:button type="submit" variant="primary">Save recount</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model="showCancelModal" class="md:w-96">
        <form wire:submit="cancel" class="space-y-4">
            <div>
                <flux:heading size="lg">Cancel stock count</flux:heading>
                <flux:subheading>The count will be cancelled and remain auditable.</flux:subheading>
            </div>
            <flux:textarea wire:model="cancellationReason" label="Reason" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showCancelModal', false)">Keep count</flux:button>
                <flux:button type="submit" variant="danger">Cancel count</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
