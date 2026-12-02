<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('doctor_schedules') && ! Schema::hasColumn('doctor_schedules', 'day')) {
            Schema::table('doctor_schedules', function (Blueprint $table) {
                $table->string('day')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('doctor_schedules') && Schema::hasColumn('doctor_schedules', 'day')) {
            Schema::table('doctor_schedules', function (Blueprint $table) {
                $table->dropColumn('day');
            });
        }
    }
};
