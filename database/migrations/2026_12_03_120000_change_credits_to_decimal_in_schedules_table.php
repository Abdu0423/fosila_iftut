<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('schedules') || ! Schema::hasColumn('schedules', 'credits')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `schedules` MODIFY `credits` DECIMAL(5,2) NOT NULL DEFAULT 3.00');

            return;
        }

        Schema::table('schedules', function (Blueprint $table) {
            $table->decimal('credits', 5, 2)->default(3)->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('schedules') || ! Schema::hasColumn('schedules', 'credits')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `schedules` MODIFY `credits` INT NOT NULL DEFAULT 3');

            return;
        }

        Schema::table('schedules', function (Blueprint $table) {
            $table->integer('credits')->default(3)->change();
        });
    }
};
