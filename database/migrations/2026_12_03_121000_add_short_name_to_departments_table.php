<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('departments') || Schema::hasColumn('departments', 'short_name')) {
            return;
        }

        Schema::table('departments', function (Blueprint $table) {
            $table->string('short_name', 100)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('departments') || ! Schema::hasColumn('departments', 'short_name')) {
            return;
        }

        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn('short_name');
        });
    }
};
