<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE audit_logs ALTER COLUMN auditable_id TYPE varchar(36) USING auditable_id::varchar');
        } elseif (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE audit_logs MODIFY auditable_id varchar(36) NULL');
        } elseif (DB::getDriverName() === 'sqlite') {
            Schema::table('audit_logs', function (Blueprint $table): void {
                $table->string('auditable_id', 36)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE audit_logs ALTER COLUMN auditable_id TYPE bigint USING NULLIF(auditable_id, \'\')::bigint');
        } elseif (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE audit_logs MODIFY auditable_id bigint unsigned NULL');
        } elseif (DB::getDriverName() === 'sqlite') {
            Schema::table('audit_logs', function (Blueprint $table): void {
                $table->unsignedBigInteger('auditable_id')->nullable()->change();
            });
        }
    }
};
