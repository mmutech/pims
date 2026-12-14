<?php

namespace App\Domain\Distribution\Models;

use App\Domain\Warehouse\Models\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialRequisitionDestination extends Model
{
    protected $fillable = [
        'material_requisition_id',
        'warehouse_id',
        'material_requisition_item_id',
        'allocated_quantity',
        'assigned_by',
        'assigned_at',
    ];

    protected function casts(): array
    {
        return [
            'allocated_quantity' => 'decimal:4',
            'assigned_at' => 'datetime',
        ];
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(MaterialRequisition::class, 'material_requisition_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function requisitionItem(): BelongsTo
    {
        return $this->belongsTo(MaterialRequisitionItem::class, 'material_requisition_item_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
