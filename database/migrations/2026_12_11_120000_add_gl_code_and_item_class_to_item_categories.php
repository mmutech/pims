<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_categories', function (Blueprint $table) {
            $table->string('gl_code', 50)->nullable()->unique()->after('name');
            $table->string('item_class', 50)->nullable()->after('gl_code');
        });
    }

    public function down(): void
    {
        Schema::table('item_categories', function (Blueprint $table) {
            $table->dropUnique('item_categories_gl_code_unique');
            $table->dropColumn(['gl_code', 'item_class']);
        });
    }
};
