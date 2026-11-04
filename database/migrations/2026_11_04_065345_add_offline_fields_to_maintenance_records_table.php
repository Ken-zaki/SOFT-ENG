<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('maintenance_records', function (Blueprint $table)         {
            Schema::table('maintenance_records', function (Blueprint $table): void {
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->timestamp('occurred_at')->nullable()->index();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('maintenance_records', function (Blueprint $table)         {
            Schema::table('maintenance_records', function (Blueprint $table): void {
                $table->dropUnique(['idempotency_key']);
                $table->dropColumn(['idempotency_key', 'occurred_at']);
            });
        });
    }
};
