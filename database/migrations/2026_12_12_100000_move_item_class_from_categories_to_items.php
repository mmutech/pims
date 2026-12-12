<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('item_class', 50)->nullable()->after('name');
        });

        // Preserve the classification already configured on each item's
        // category before the category column is removed.
        DB::table('items')
            ->whereNull('item_class')
            ->orderBy('id')
            ->chunkById(500, function ($items): void {
                $classes = DB::table('item_categories')
                    ->whereIn('id', $items->pluck('category_id')->unique()->all())
                    ->pluck('item_class', 'id');

                foreach ($items as $item) {
                    $class = $classes[$item->category_id] ?? null;

                    if ($class !== null) {
                        DB::table('items')
                            ->where('id', $item->id)
                            ->update(['item_class' => $class]);
                    }
                }
            });

        Schema::table('item_categories', function (Blueprint $table) {
            $table->dropColumn('item_class');
        });
    }

    public function down(): void
    {
        Schema::table('item_categories', function (Blueprint $table) {
            $table->string('item_class', 50)->nullable()->after('gl_code');
        });

        // Restore the category classification from any item that inherited it.
        DB::table('item_categories')
            ->orderBy('id')
            ->chunkById(500, function ($categories): void {
                foreach ($categories as $category) {
                    $class = DB::table('items')
                        ->where('category_id', $category->id)
                        ->whereNotNull('item_class')
                        ->value('item_class');

                    if ($class !== null) {
                        DB::table('item_categories')
                            ->where('id', $category->id)
                            ->update(['item_class' => $class]);
                    }
                }
            });

        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('item_class');
        });
    }
};
