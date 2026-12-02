<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_searches', function (Blueprint $table) {
            $table->index(['user_id', 'deleted_at', 'created_at', 'id'], 'saved_searches_owner_order_index');
            $table->dropIndex(['user_id', 'deleted_at']);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->index('region');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropIndex(['region']);
        });

        Schema::table('saved_searches', function (Blueprint $table) {
            $table->index(['user_id', 'deleted_at']);
            $table->dropIndex('saved_searches_owner_order_index');
        });
    }
};
