<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // One-time cleanup of accounts created during testing/review.
        // Cascade foreign keys remove related posts, ratings, comments, etc.
        $names = ['Re Reviewer', 'Hisham Mohamed'];

        DB::table('users')
            ->whereIn('name', $names)
            ->whereIn('user_type', ['salesEngineer', 'farmer', 'shop', 'agriculturalToolsMerchant'])
            ->delete();
    }

    public function down(): void
    {
        // Data cleanup is not reversible.
    }
};
