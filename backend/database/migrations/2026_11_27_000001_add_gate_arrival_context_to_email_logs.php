<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->foreignId('gate_entry_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('student_name')->nullable();
            $table->string('student_number')->nullable();
            $table->text('parent_names')->nullable();
            $table->text('failure_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropForeign(['gate_entry_id']);
            $table->dropForeign(['student_id']);
            $table->dropUnique(['gate_entry_id']);
            $table->dropColumn([
                'gate_entry_id',
                'student_id',
                'student_name',
                'student_number',
                'parent_names',
                'failure_reason',
            ]);
        });
    }
};
