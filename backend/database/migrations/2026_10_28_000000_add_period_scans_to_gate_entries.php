<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasPeriod = Schema::hasColumn('gate_entries', 'period');
        $hasScanType = Schema::hasColumn('gate_entries', 'scan_type');
        $hasScanNumber = Schema::hasColumn('gate_entries', 'scan_number');

        if (! $hasPeriod || ! $hasScanType || ! $hasScanNumber) {
            Schema::table('gate_entries', function (Blueprint $table) use ($hasPeriod, $hasScanType, $hasScanNumber) {
                if (! $hasPeriod) {
                    $table->string('period')->default('morning');
                }

                if (! $hasScanType) {
                    $table->string('scan_type')->default('in');
                }

                if (! $hasScanNumber) {
                    $table->unsignedTinyInteger('scan_number')->default(1);
                }
            });

            DB::table('gate_entries')->update([
                'period' => 'morning',
                'scan_type' => 'in',
                'scan_number' => 1,
            ]);
        }

        if (! Schema::hasIndex('gate_entries', 'gate_entries_period_scan_unique')) {
            Schema::table('gate_entries', function (Blueprint $table) {
                $table->unique(
                    ['student_id', 'scan_date', 'period', 'scan_number'],
                    'gate_entries_period_scan_unique',
                );
            });
        }

        if (! Schema::hasIndex('gate_entries', 'gate_entries_student_id_scan_date_period_index')) {
            Schema::table('gate_entries', function (Blueprint $table) {
                $table->index(['student_id', 'scan_date', 'period']);
            });
        }

        if (Schema::hasIndex('gate_entries', 'gate_entries_student_id_scan_date_unique')) {
            Schema::table('gate_entries', function (Blueprint $table) {
                $table->dropUnique('gate_entries_student_id_scan_date_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('gate_entries', function (Blueprint $table) {
            $table->dropUnique('gate_entries_period_scan_unique');
            $table->dropIndex(['student_id', 'scan_date', 'period']);
            $table->dropColumn(['period', 'scan_type', 'scan_number']);
            $table->unique(['student_id', 'scan_date']);
        });
    }
};
