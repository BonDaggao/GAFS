<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });

        Schema::table('students', function (Blueprint $table) {
            $table->string('student_number')->nullable()->change();
            $table->string('grade_level')->nullable()->change();
            $table->foreignId('section_id')->nullable()->change();
            $table->string('parent_email')->nullable()->change();
        });
    }

    public function down(): void
    {
        $hasIncompleteStudents = DB::table('users')->whereNull('email')->exists()
            || DB::table('students')
                ->whereNull('student_number')
                ->orWhereNull('grade_level')
                ->orWhereNull('section_id')
                ->orWhereNull('parent_email')
                ->exists();

        if ($hasIncompleteStudents) {
            throw new \RuntimeException('Cannot make student roster fields required while incomplete student records exist.');
        }

        Schema::table('students', function (Blueprint $table) {
            $table->string('parent_email')->nullable(false)->change();
            $table->foreignId('section_id')->nullable(false)->change();
            $table->string('grade_level')->nullable(false)->change();
            $table->string('student_number')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });
    }
};
