<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->unsignedInteger('damaged_quantity')->default(0);
            $table->string('source_state')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE transactions DROP CONSTRAINT IF EXISTS transactions_type_check');
            DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_type_check CHECK (type IN ('borrow', 'return', 'transfer', 'issue', 'donation', 'receive', 'adjust', 'send_to_repair', 'mark_repaired', 'write_off'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("DELETE FROM transactions WHERE type IN ('send_to_repair', 'mark_repaired', 'write_off')");
            DB::statement('ALTER TABLE transactions DROP CONSTRAINT IF EXISTS transactions_type_check');
            DB::statement("ALTER TABLE transactions ADD CONSTRAINT transactions_type_check CHECK (type IN ('borrow', 'return', 'transfer', 'issue', 'donation', 'receive', 'adjust'))");
        }

        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropColumn(['damaged_quantity', 'source_state']);
        });
    }
};
