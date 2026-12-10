<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gate_entries', function (Blueprint $table) {
            $table->string('period')->default('morning');
            $table->string('scan_type')->default('in');
            $table->unsignedTinyInteger('scan_number')->default(1);
        });

        DB::table('gate_entries')->update([
            'period' => 'morning',
            'scan_type' => 'in',
            'scan_number' => 1,
        ]);

        Schema::table('gate_entries', function (Blueprint $table) {
            $table->dropUnique('gate_entries_student_id_scan_date_unique');
            $table->unique(
                ['student_id', 'scan_date', 'period', 'scan_number'],
                'gate_entries_period_scan_unique',
            );
            $table->index(['student_id', 'scan_date', 'period']);
        });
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
