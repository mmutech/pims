<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_requisitions', function (Blueprint $table) {
            $table->dropForeign(['destination_warehouse_id']);
            $table->unsignedBigInteger('destination_warehouse_id')->nullable()->change();
            $table->foreign('destination_warehouse_id')
                ->references('id')
                ->on('warehouses')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_requisitions', function (Blueprint $table) {
            $table->dropForeign(['destination_warehouse_id']);
            $table->unsignedBigInteger('destination_warehouse_id')->nullable(false)->change();
            $table->foreign('destination_warehouse_id')
                ->references('id')
                ->on('warehouses')
                ->restrictOnDelete();
        });
    }
};
