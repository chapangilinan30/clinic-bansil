<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appointments') && ! Schema::hasColumn('appointments', 'patient_cancelled_at')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->timestamp('patient_cancelled_at')->nullable();
                $table->index(['user_id', 'patient_cancelled_at']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('appointments') && Schema::hasColumn('appointments', 'patient_cancelled_at')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->dropIndex(['user_id', 'patient_cancelled_at']);
                $table->dropColumn('patient_cancelled_at');
            });
        }
    }
};
