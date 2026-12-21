<div class="space-y-6">
    <x-page-header :title="$requisition->document_number" :description="$requisition->purpose">
        <x-slot name="actions">
            <flux:button variant="ghost" icon="arrow-left" :href="route('distribution.requisitions.index')" wire:navigate>All requisitions</flux:button>
            @can('update', $requisition)
                <flux:button icon="pencil-square" :href="route('distribution.requisitions.edit', $requisition)" wire:navigate>Edit</flux:button>
            @endcan
            @can('submit', $requisition)
                <flux:button variant="primary" icon="paper-airplane" wire:click="submit" data-confirm="Submit this requisition for approval?">Submit</flux:button>
            @endcan
            @if ($canReserve)
                @can('reserve', $requisition)
                    @if ($hasOpenReservation)
                        <flux:button variant="primary" icon="document-plus" wire:click="reserve">Create draft issues</flux:button>
                    @else
                        <flux:button variant="primary" icon="lock-closed" wire:click="reserve" data-confirm="Reserve available stock for the approved quantities? Shortfalls become backorders.">Reserve stock</flux:button>
                    @endif
                @endcan
            @endif
            @can('cancel', $requisition)
                <flux:button variant="danger" icon="x-circle" wire:click="$set('showCancelModal', true)">Cancel</flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <x-domain-feedback :message="$feedback" :type="$feedbackType" />

    <div class="grid gap-6 lg:grid-cols-3">
        <flux:card class="space-y-4 lg:col-span-2">
            <div class="flex items-center justify-between">
                <flux:heading>Requisition summary</flux:heading>
                <flux:badge :color="match ($requisition->status) {
                    App\Enums\RequisitionStatus::Draft => 'zinc',
                    App\Enums\RequisitionStatus::Submitted => 'blue',
                    App\Enums\RequisitionStatus::Approved => 'green',
                    App\Enums\RequisitionStatus::PartiallyApproved => 'lime',
                    App\Enums\RequisitionStatus::Rejected => 'red',
                    App\Enums\RequisitionStatus::Returned => 'amber',
                    App\Enums\RequisitionStatus::Reserved => 'purple',
                    App\Enums\RequisitionStatus::PartiallyIssued => 'purple',
                    App\Enums\RequisitionStatus::Issued => 'green',
                    App\Enums\RequisitionStatus::Acknowledged => 'green',
                    App\Enums\RequisitionStatus::Closed => 'zinc',
                    App\Enums\RequisitionStatus::Cancelled => 'zinc',
                }">{{ $requisition->status->label() }}</flux:badge>
            </div>

            <dl class="grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Department</dt>
                    <dd class="text-sm font-medium">{{ $requisition->requestingDepartment?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Requester</dt>
                    <dd class="text-sm font-medium">{{ $requisition->requester?->name ?? '—' }}</dd>
                </div>
                @if ($canViewDestinationWarehouse)
                    @php
                        $assignedWarehouses = $requisition->destinations
                            ->groupBy('warehouse_id')
                            ->map(function ($rows) {
                                $warehouse = $rows->first()?->warehouse;
                                $total = $rows->reduce(
                                    fn (string $carry, $row): string => App\Support\Decimal::add($carry, (string) $row->allocated_quantity, App\Support\Decimal::QUANTITY_SCALE),
                                    '0.0000',
                                );

                                return ($warehouse?->name ?? 'Warehouse').' ('.(rtrim(rtrim($total, '0'), '.') ?: '0').')';
                            })
                            ->values();
                    @endphp
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Destination warehouse(s)</dt>
                        <dd class="text-sm font-medium">
                            @if ($assignedWarehouses->isNotEmpty())
                                {{ $assignedWarehouses->implode(', ') }}
                            @else
                                {{ $requisition->destinationWarehouse?->name ?? 'Pending inventory officer assignment' }}
                            @endif
                        </dd>
                    </div>
                @endif
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Project</dt>
                    <dd class="text-sm font-medium">{{ $requisition->project?->name ?? 'Not project-funded' }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Cost centre</dt>
                    <dd class="text-sm font-medium">{{ $requisition->costCenter?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Required by</dt>
                    <dd class="text-sm font-medium">{{ $requisition->required_by?->format('d M Y') ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Priority</dt>
                    <dd class="text-sm font-medium">{{ ucfirst($requisition->priority) }}</dd>
                </div>
            </dl>

            @if ($requisition->cancellation_reason)
                <flux:callout variant="danger" icon="x-circle" heading="Cancelled">
                    {{ $requisition->cancellation_reason }}
                </flux:callout>
            @endif
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading>Approval</flux:heading>

            @if ($approval)
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between"><span class="text-zinc-500 dark:text-zinc-400">Status</span><flux:badge size="sm">{{ $approval->status->label() }}</flux:badge></div>
                    <div class="flex justify-between"><span class="text-zinc-500 dark:text-zinc-400">Requested</span><span>{{ $approval->requested_at?->format('d M Y H:i') ?? '—' }}</span></div>
                    <div class="flex justify-between"><span class="text-zinc-500 dark:text-zinc-400">Approved by</span><span>{{ $requisition->approvedBy?->name ?? '—' }}</span></div>
                </div>
                <flux:button class="w-full" icon="inbox" :href="route('approvals.show', $approval)" wire:navigate>Open approval</flux:button>
            @else
                <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">No approval request has been raised.</flux:text>
            @endif

            @can('create', App\Domain\Distribution\Models\StockIssue::class)
                @if ($requisition->destination_warehouse_id !== null && in_array($requisition->status, [App\Enums\RequisitionStatus::Reserved, App\Enums\RequisitionStatus::PartiallyIssued, App\Enums\RequisitionStatus::PartiallyApproved, App\Enums\RequisitionStatus::Approved], true))
                    <flux:button class="w-full" variant="primary" icon="arrow-up-tray" :href="route('distribution.issues.create', ['requisition' => $requisition->id])" wire:navigate>Issue stock</flux:button>
                @endif
            @endcan
        </flux:card>
    </div>

    @if ($canAssignWarehouse)
        <flux:card class="space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <flux:heading>Issuing store selection</flux:heading>
                    <flux:subheading>
                        Select the store(s) that will issue the items and the quantity to provide from each. Saving automatically reserves the selected quantities from available stock; no physical stock movement occurs until the issue is posted.
                    </flux:subheading>
                </div>
                @if ($requisition->destinations->isEmpty() && $requisition->destination_warehouse_id === null)
                    <flux:badge color="amber">Issuing store required before approval</flux:badge>
                @endif
            </div>

            <div class="grid gap-2 rounded-lg border border-zinc-200 bg-zinc-50 p-3 text-xs sm:grid-cols-2 lg:grid-cols-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                @foreach ($requisition->items as $reqItem)
                    @php
                        $unreserved = $reqItem->unreservedQuantity();
                        $allocatedNow = $allocatedByItem[$reqItem->id] ?? '0.0000';
                    @endphp
                    @if (App\Support\Decimal::isPositive($unreserved))
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium">{{ $reqItem->item?->code }} — {{ $reqItem->item?->name }}</span>
                            <span class="shrink-0">
                                <span class="font-semibold">{{ rtrim(rtrim($allocatedNow, '0'), '.') ?: '0' }}</span>
                                / {{ rtrim(rtrim($unreserved, '0'), '.') }} {{ $reqItem->unitOfMeasure?->code }}
                            </span>
                        </div>
                    @endif
                @endforeach
            </div>

            <form wire:submit="assignDestinations" class="space-y-4">
                @if ($availableDestinations !== [])
                    <div class="grid gap-3 md:grid-cols-2">
                        @foreach ($availableDestinations as $option)
                            @php
                                $whId = (int) $option['warehouse_id'];
                                $isSelected = (bool) ($selectedWarehouses[$whId] ?? false);
                            @endphp
                            <div class="rounded-lg border p-3 {{ $isSelected ? 'border-zinc-900 bg-zinc-50 dark:border-zinc-200 dark:bg-zinc-800/60' : 'border-zinc-200 dark:border-zinc-700' }}" wire:key="destination-option-{{ $whId }}">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="flex cursor-pointer items-center gap-2">
                                        <input
                                            type="checkbox"
                                            wire:model.live="selectedWarehouses.{{ $whId }}"
                                            @disabled($option['already_assigned'] || $option['matched_items_count'] === 0)
                                            class="h-4 w-4 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-500"
                                        />
                                        <div>
                                            <div class="text-sm font-semibold">{{ $option['code'] }} — {{ $option['name'] }}</div>
                                            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                                {{ $option['fulfilled_items_count'] }}/{{ $option['total_items_count'] }} fully covered
                                            </div>
                                        </div>
                                    </label>
                                    <div class="flex items-center gap-1.5">
                                        @if ($option['already_assigned'])
                                            <flux:badge size="sm" color="blue">Already issued</flux:badge>
                                        @else
                                            <flux:badge size="sm" :color="match ($option['fulfillment_status']) {
                                                'full' => 'green',
                                                'partial' => 'amber',
                                                default => 'zinc',
                                            }">
                                                {{ match ($option['fulfillment_status']) {
                                                    'full' => 'Full stock',
                                                    'partial' => 'Partial stock',
                                                    default => 'No stock',
                                                } }}
                                            </flux:badge>
                                        @endif
                                    </div>
                                </div>

                                <div class="mt-3 space-y-2 border-t border-zinc-200 pt-2 text-xs dark:border-zinc-700">
                                    @foreach ($option['items'] as $line)
                                        @php
                                            $reqItemId = (int) $line['material_requisition_item_id'];
                                        @endphp
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="min-w-0">
                                                <div class="truncate font-medium">{{ $line['item_code'] }} — {{ $line['item_name'] }}</div>
                                                <div class="{{ $line['is_sufficient'] ? 'text-emerald-600 dark:text-emerald-400' : (App\Support\Decimal::isPositive($line['available_quantity']) ? 'text-amber-600 dark:text-amber-400' : 'text-zinc-500 dark:text-zinc-400') }}">
                                                    Available: {{ rtrim(rtrim($line['available_quantity'], '0'), '.') ?: '0' }} / Needed: {{ rtrim(rtrim($line['required_quantity'], '0'), '.') }} {{ $line['unit'] }}
                                                </div>
                                            </div>
                                            @if ($isSelected && App\Support\Decimal::isPositive($line['available_quantity']))
                                                <div class="w-28 shrink-0">
                                                    <flux:input
                                                        wire:model.live="allocationQuantities.{{ $whId }}.{{ $reqItemId }}"
                                                        type="number"
                                                        step="0.0001"
                                                        min="0"
                                                        :max="$line['available_quantity']"
                                                        size="sm"
                                                        aria-label="Quantity from {{ $option['name'] }} for {{ $line['item_name'] }}"
                                                    />
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="flex justify-end">
                        <flux:button type="submit" variant="primary" icon="building-storefront">
                            {{ $requisition->status === App\Enums\RequisitionStatus::Submitted ? 'Save issuing store & reserve stock' : 'Assign destinations & create issues' }}
                        </flux:button>
                    </div>
                @else
                    <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">
                        No active warehouses with operate access are available.
                    </flux:text>
                @endif
            </form>
        </flux:card>
    @endif

    <flux:card class="space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <flux:heading>Lines</flux:heading>
                <flux:subheading>Approvers may reduce quantities before the requisition is approved.</flux:subheading>
            </div>
            @can('adjustApprovedQuantities', $requisition)
                <flux:button size="sm" icon="check" wire:click="saveApprovedQuantities">Save approved quantities</flux:button>
            @endcan
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Item</flux:table.column>
                <flux:table.column>Unit</flux:table.column>
                <flux:table.column align="end">Requested</flux:table.column>
                <flux:table.column align="end">Approved</flux:table.column>
                <flux:table.column align="end">Reserved</flux:table.column>
                <flux:table.column align="end">Issued</flux:table.column>
                <flux:table.column align="end">Outstanding</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($requisition->items as $item)
                    <flux:table.row :key="$item->id">
                        <flux:table.cell>
                            <div class="font-medium">{{ $item->item?->name }}</div>
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $item->item?->code }}@if ($item->notes) — {{ $item->notes }}@endif</div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $item->unitOfMeasure?->code }}</flux:table.cell>
                        <flux:table.cell align="end">{{ rtrim(rtrim($item->requested_quantity, '0'), '.') }}</flux:table.cell>
                        <flux:table.cell align="end">
                            @can('adjustApprovedQuantities', $requisition)
                                <flux:input wire:model="approvedQuantities.{{ $item->id }}" type="number" step="0.0001" min="0" class="ml-auto w-28" />
                            @else
                                {{ rtrim(rtrim($item->approved_quantity, '0'), '.') }}
                            @endcan
                        </flux:table.cell>
                        <flux:table.cell align="end">{{ rtrim(rtrim($item->reserved_quantity, '0'), '.') }}</flux:table.cell>
                        <flux:table.cell align="end">{{ rtrim(rtrim($item->issued_quantity, '0'), '.') }}</flux:table.cell>
                        <flux:table.cell align="end">{{ rtrim(rtrim($item->outstanding_quantity, '0'), '.') }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>

    @php
        $backorders = $requisition->items->flatMap->backorders->filter(fn ($backorder) => $backorder->status === App\Enums\MaterialBackorderStatus::Open);
    @endphp

    @if ($backorders->isNotEmpty())
        <flux:card class="space-y-3">
            <div>
                <flux:heading>Open backorders</flux:heading>
                <flux:subheading>These quantities could not be covered by available stock at reservation time.</flux:subheading>
            </div>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Item</flux:table.column>
                    @if ($canViewDestinationWarehouse)
                        <flux:table.column>Warehouse</flux:table.column>
                    @endif
                    <flux:table.column align="end">Outstanding</flux:table.column>
                    <flux:table.column>Expected date</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($backorders as $backorder)
                        <flux:table.row :key="$backorder->id">
                            <flux:table.cell>{{ $backorder->requisitionItem?->item?->name ?? '—' }}</flux:table.cell>
                            @if ($canViewDestinationWarehouse)
                                <flux:table.cell>{{ $backorder->warehouse?->name ?? '—' }}</flux:table.cell>
                            @endif
                            <flux:table.cell align="end">{{ rtrim(rtrim($backorder->outstanding_quantity, '0'), '.') }}</flux:table.cell>
                            <flux:table.cell>{{ $backorder->expected_date?->format('d M Y') ?? '—' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endif

    <flux:card class="space-y-3">
        <flux:heading>Stock issues</flux:heading>

        @forelse ($requisition->issues as $issue)
            <div class="flex items-center justify-between rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-700">
                <div>
                    <a href="{{ route('distribution.issues.show', $issue) }}" wire:navigate class="font-medium hover:underline">{{ $issue->document_number }}</a>
                    @if ($canViewDestinationWarehouse && $issue->warehouse)
                        <span class="ml-2 text-xs text-zinc-500 dark:text-zinc-400">{{ $issue->warehouse->name }}</span>
                    @endif
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-zinc-500 dark:text-zinc-400">{{ $issue->issue_date?->format('d M Y') }}</span>
                    <flux:badge size="sm">{{ $issue->status->label() }}</flux:badge>
                </div>
            </div>
        @empty
            <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">No stock has been issued against this requisition.</flux:text>
        @endforelse
    </flux:card>

    <flux:modal wire:model="showCancelModal" class="md:w-96">
        <form wire:submit="cancel" class="space-y-4">
            <div>
                <flux:heading size="lg">Cancel requisition</flux:heading>
                <flux:subheading>Open reservations and backorders are released. This cannot be undone.</flux:subheading>
            </div>
            <flux:textarea wire:model="cancellationReason" label="Reason" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showCancelModal', false)">Keep</flux:button>
                <flux:button type="submit" variant="danger">Cancel requisition</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
