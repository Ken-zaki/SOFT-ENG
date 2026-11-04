<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->unsignedInteger('total_quantity')->default(1);
            $table->unsignedInteger('available_quantity')->default(1);
            $table->unsignedInteger('borrowed_quantity')->default(0);
            $table->unsignedInteger('maintenance_quantity')->default(0);
            $table->unsignedInteger('damaged_quantity')->default(0);
            $table->string('qr_token', 64)->nullable()->unique();
        });

        DB::table('assets')->orderBy('id')->eachById(function (object $asset): void {
            $borrowed = $asset->status === 'borrowed' ? 1 : 0;
            $maintenance = $asset->status === 'maintenance' ? 1 : 0;

            DB::table('assets')->where('id', $asset->id)->update([
                'available_quantity' => 1 - $borrowed - $maintenance,
                'borrowed_quantity' => $borrowed,
                'maintenance_quantity' => $maintenance,
                'qr_token' => Str::random(48),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->dropUnique(['qr_token']);
            $table->dropColumn(['total_quantity', 'available_quantity', 'borrowed_quantity', 'maintenance_quantity', 'damaged_quantity', 'qr_token']);
        });
    }
};
