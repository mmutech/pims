<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_requisition_destinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_requisition_id')
                ->constrained('material_requisitions', 'id', 'mat_req_dest_requisition_fk')
                ->cascadeOnDelete();
            $table->foreignId('warehouse_id')
                ->constrained('warehouses', 'id', 'mat_req_dest_warehouse_fk')
                ->restrictOnDelete();
            $table->foreignId('material_requisition_item_id')
                ->constrained('material_requisition_items', 'id', 'mat_req_dest_item_fk')
                ->cascadeOnDelete();
            $table->decimal('allocated_quantity', 18, 4);
            $table->foreignId('assigned_by')
                ->nullable()
                ->constrained('users', 'id', 'mat_req_dest_assigned_by_fk')
                ->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['material_requisition_id', 'warehouse_id', 'material_requisition_item_id'],
                'mat_req_dest_req_wh_item_unique',
            );
            $table->index(['material_requisition_id', 'warehouse_id'], 'mat_req_dest_req_wh_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_requisition_destinations');
    }
};
