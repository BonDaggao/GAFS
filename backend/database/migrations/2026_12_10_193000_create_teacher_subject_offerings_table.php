<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_subject_offerings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['teacher_id', 'subject_id']);
        });

        $assignments = DB::table('teaching_assignments')
            ->select('teacher_id', 'subject_id')
            ->distinct()
            ->get();

        foreach ($assignments as $assignment) {
            DB::table('teacher_subject_offerings')->insertOrIgnore([
                'teacher_id' => $assignment->teacher_id,
                'subject_id' => $assignment->subject_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_subject_offerings');
    }
};
