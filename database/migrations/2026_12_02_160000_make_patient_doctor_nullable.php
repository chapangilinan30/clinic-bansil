<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('patients', 'doctor_id')) {
            Schema::table('patients', function (Blueprint $table) {
                $table->foreignId('doctor_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('patients', 'doctor_id')) {
            if (DB::table('patients')->whereNull('doctor_id')->exists()) {
                throw new RuntimeException('Cannot make patients.doctor_id required while unassigned patient profiles exist.');
            }

            Schema::table('patients', function (Blueprint $table) {
                $table->foreignId('doctor_id')->nullable(false)->change();
            });
        }
    }
};
