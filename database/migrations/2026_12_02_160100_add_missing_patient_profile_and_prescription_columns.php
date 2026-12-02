<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            $missingUserColumns = [
                'surname' => fn (Blueprint $table) => $table->string('surname')->nullable(),
                'mi' => fn (Blueprint $table) => $table->string('mi', 2)->nullable(),
                'birthdate' => fn (Blueprint $table) => $table->date('birthdate')->nullable(),
                'sex' => fn (Blueprint $table) => $table->string('sex', 1)->nullable(),
                'contact' => fn (Blueprint $table) => $table->string('contact')->nullable(),
                'address' => fn (Blueprint $table) => $table->text('address')->nullable(),
            ];

            $missingUserColumns = array_filter(
                $missingUserColumns,
                fn ($addColumn, $column) => !Schema::hasColumn('users', $column),
                ARRAY_FILTER_USE_BOTH
            );

            if ($missingUserColumns) {
                Schema::table('users', function (Blueprint $table) use ($missingUserColumns) {
                    foreach ($missingUserColumns as $addColumn) {
                        $addColumn($table);
                    }
                });
            }
        }

        if (Schema::hasTable('patients') && !Schema::hasColumn('patients', 'mi')) {
            Schema::table('patients', function (Blueprint $table) {
                $table->string('mi', 2)->nullable()->after('last_name');
            });
        }

        if (Schema::hasTable('prescriptions') && !Schema::hasColumn('prescriptions', 'next_appointment_date')) {
            Schema::table('prescriptions', function (Blueprint $table) {
                $table->date('next_appointment_date')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Keep these compatibility columns to avoid dropping data on rollback.
    }
};
