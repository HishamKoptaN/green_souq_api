<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_orders')) {
            return;
        }
        Schema::table('product_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('product_orders', 'reason')) {
                $table->string('reason', 500)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('product_orders') && Schema::hasColumn('product_orders', 'reason')) {
            Schema::table('product_orders', function (Blueprint $table) {
                $table->dropColumn('reason');
            });
        }
    }
};
