<?php

namespace App\Console\Commands;

use App\Models\ClassSession;
use App\Models\ParentModel;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use JsonException;

class CleanupSampleDataCommand extends Command
{
    protected $signature = 'gafs:cleanup-sample-data
        {--apply : Apply the cleanup after reviewing the dry-run counts}
        {--confirm= : Must be DELETE-SAMPLE-DATA when using --apply}';

    protected $description = 'Preview or remove records matching the local sample dataset';

    /**
     * @throws JsonException
     */
    public function handle(): int
    {
        $path = database_path('seeders/sample-data.json');

        if (! is_file($path)) {
            $this->error("Sample data file not found: {$path}");

            return self::FAILURE;
        }

        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $plan = $this->buildPlan($data);
        $this->displayPlan($plan);

        if (! $this->option('apply')) {
            $this->info('Dry run only. No records were changed.');
            $this->line('To apply, use --apply --confirm=DELETE-SAMPLE-DATA after reviewing these counts.');

            return self::SUCCESS;
        }

        if ($this->option('confirm') !== 'DELETE-SAMPLE-DATA') {
            $this->error('Cleanup not applied. The exact confirmation token is required.');

            return self::FAILURE;
        }

        if (! app()->environment('production', 'testing')) {
            $this->error('Applying sample data cleanup is only allowed in production or testing.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($plan): void {
            if ($plan['session_ids'] !== []) {
                ClassSession::whereIn('id', $plan['session_ids'])->delete();
            }

            if ($plan['student_ids'] !== []) {
                Student::whereIn('id', $plan['student_ids'])->delete();
            }

            if ($plan['user_ids'] !== []) {
                User::whereIn('id', $plan['user_ids'])->delete();
            }

            if ($plan['section_ids'] !== []) {
                Section::whereIn('id', $plan['section_ids'])->delete();
            }

            if ($plan['subject_ids'] !== []) {
                Subject::whereIn('id', $plan['subject_ids'])->delete();
            }
        });

        $this->info('Sample data cleanup completed. Admin accounts were preserved.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildPlan(array $data): array
    {
        $userRows = collect($data['users'] ?? [])
            ->filter(fn (array $row) => $row['role'] !== 'admin')
            ->values();
        $usersByKey = collect($data['users'] ?? [])->keyBy('key');

        $users = $userRows->isEmpty()
            ? collect()
            : User::query()
                ->where(function ($query) use ($userRows): void {
                    foreach ($userRows as $row) {
                        $query->orWhere(function ($query) use ($row): void {
                            $query->where('email', $row['email'])
                                ->where('role', $row['role']);
                        });
                    }
                })
                ->get(['id', 'email', 'role']);

        $userIds = $users->modelKeys();
        $userIdByEmail = $users->mapWithKeys(fn (User $user) => [$user->email => $user->id]);

        $studentRows = collect($data['students'] ?? []);
        $studentUserIds = $this->sampleUserIds($studentRows, $usersByKey, $userIdByEmail);
        $studentNumbers = $studentRows->pluck('student_number')->all();
        $students = $studentUserIds === [] || $studentNumbers === []
            ? collect()
            : Student::query()
                ->whereIn('user_id', $studentUserIds)
                ->whereIn('student_number', $studentNumbers)
                ->get(['id', 'section_id']);

        $teacherRows = collect($data['teachers'] ?? []);
        $teacherUserIds = $this->sampleUserIds($teacherRows, $usersByKey, $userIdByEmail);
        $teacherIds = $teacherUserIds === []
            ? []
            : Teacher::whereIn('user_id', $teacherUserIds)->pluck('id')->all();

        $parentRows = collect($data['parents'] ?? []);
        $parentUserIds = $this->sampleUserIds($parentRows, $usersByKey, $userIdByEmail);
        $parentIds = $parentUserIds === []
            ? []
            : ParentModel::whereIn('user_id', $parentUserIds)->pluck('id')->all();

        $assignments = $teacherIds === []
            ? collect()
            : TeachingAssignment::query()
                ->whereIn('teacher_id', $teacherIds)
                ->get(['id', 'section_id', 'subject_id']);

        $sessionTokens = collect($data['class_sessions'] ?? [])
            ->pluck('session_qr_token')
            ->filter()
            ->all();
        $sessions = $sessionTokens === [] && $teacherUserIds === []
            ? collect()
            : ClassSession::query()
                ->where(function ($query) use ($sessionTokens, $teacherUserIds): void {
                    if ($sessionTokens !== []) {
                        $query->whereIn('session_qr_token', $sessionTokens);
                    }
                    if ($teacherUserIds !== []) {
                        $query->orWhereIn('teacher_id', $teacherUserIds);
                    }
                })
                ->get(['id', 'section_id', 'subject_id']);

        $studentIds = $students->modelKeys();
        $assignmentIds = $assignments->modelKeys();
        $sessionIds = $sessions->modelKeys();
        $candidateSectionIds = $students->pluck('section_id')
            ->merge($assignments->pluck('section_id'))
            ->merge($sessions->pluck('section_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $candidateSubjectIds = $assignments->pluck('subject_id')
            ->merge($sessions->pluck('subject_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $safeSectionIds = collect($candidateSectionIds)
            ->reject(fn (int $sectionId) => $this->sectionHasOtherRecords(
                $sectionId,
                $studentIds,
                $assignmentIds,
                $sessionIds,
                $teacherIds,
            ))
            ->all();
        $safeSubjectIds = collect($candidateSubjectIds)
            ->reject(fn (int $subjectId) => $this->subjectHasOtherRecords(
                $subjectId,
                $assignmentIds,
                $sessionIds,
            ))
            ->all();

        return [
            'user_ids' => $userIds,
            'student_ids' => $studentIds,
            'teacher_user_ids' => $teacherUserIds,
            'teacher_ids' => $teacherIds,
            'parent_ids' => $parentIds,
            'assignment_ids' => $assignmentIds,
            'session_ids' => $sessionIds,
            'candidate_section_ids' => $candidateSectionIds,
            'candidate_subject_ids' => $candidateSubjectIds,
            'section_ids' => $safeSectionIds,
            'subject_ids' => $safeSubjectIds,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  Collection<string, array<string, mixed>>  $usersByKey
     * @param  Collection<string, int>  $userIdByEmail
     * @return array<int, int>
     */
    private function sampleUserIds(Collection $rows, Collection $usersByKey, Collection $userIdByEmail): array
    {
        return $rows
            ->map(function (array $row) use ($usersByKey, $userIdByEmail) {
                $user = $usersByKey->get($row['user_key']);

                return $user ? $userIdByEmail->get($user['email']) : null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int>  $studentIds
     * @param  array<int, int>  $assignmentIds
     * @param  array<int, int>  $sessionIds
     * @param  array<int, int>  $teacherIds
     */
    private function sectionHasOtherRecords(
        int $sectionId,
        array $studentIds,
        array $assignmentIds,
        array $sessionIds,
        array $teacherIds,
    ): bool {
        $students = Student::where('section_id', $sectionId);
        if ($studentIds !== []) {
            $students->whereNotIn('id', $studentIds);
        }
        if ($students->exists()) {
            return true;
        }

        $assignments = TeachingAssignment::where('section_id', $sectionId);
        if ($assignmentIds !== []) {
            $assignments->whereNotIn('id', $assignmentIds);
        }
        if ($assignments->exists()) {
            return true;
        }

        $sessions = ClassSession::where('section_id', $sectionId);
        if ($sessionIds !== []) {
            $sessions->whereNotIn('id', $sessionIds);
        }
        if ($sessions->exists()) {
            return true;
        }

        $teacherSections = DB::table('teacher_section')->where('section_id', $sectionId);
        if ($teacherIds !== []) {
            $teacherSections->whereNotIn('teacher_id', $teacherIds);
        }

        return $teacherSections->exists();
    }

    /**
     * @param  array<int, int>  $assignmentIds
     * @param  array<int, int>  $sessionIds
     */
    private function subjectHasOtherRecords(int $subjectId, array $assignmentIds, array $sessionIds): bool
    {
        $assignments = TeachingAssignment::where('subject_id', $subjectId);
        if ($assignmentIds !== []) {
            $assignments->whereNotIn('id', $assignmentIds);
        }
        if ($assignments->exists()) {
            return true;
        }

        $sessions = ClassSession::where('subject_id', $subjectId);
        if ($sessionIds !== []) {
            $sessions->whereNotIn('id', $sessionIds);
        }

        return $sessions->exists();
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function displayPlan(array $plan): void
    {
        $this->table(
            ['Record type', 'Matched sample records', 'Safe to remove'],
            [
                ['Non-admin user accounts', count($plan['user_ids']), count($plan['user_ids'])],
                ['Students', count($plan['student_ids']), count($plan['student_ids'])],
                ['Teachers', count($plan['teacher_ids']), count($plan['teacher_ids'])],
                ['Parents', count($plan['parent_ids']), count($plan['parent_ids'])],
                ['Teaching assignments', count($plan['assignment_ids']), count($plan['assignment_ids'])],
                ['Class sessions', count($plan['session_ids']), count($plan['session_ids'])],
                ['Program blocks', count($plan['candidate_section_ids']), count($plan['section_ids'])],
                ['Subjects', count($plan['candidate_subject_ids']), count($plan['subject_ids'])],
            ],
        );
    }
}
