<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Parser;

class StudentController extends Controller
{
    public function index(): JsonResponse
    {
        $students = Student::with(['user', 'section', 'enrollments.teachingAssignment.subject'])
            ->withCount('enrollments')
            ->latest()
            ->get();

        return response()->json(['data' => $students]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'student_number' => ['required', 'string', 'regex:/^\d{12}$/', 'unique:students,student_number'],
            'grade_level' => ['required', 'string', 'max:50'],
            'section_id' => ['required', 'exists:sections,id'],
            'student_type' => ['nullable', 'in:regular,irregular'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'parent_name' => ['nullable', 'string', 'max:255'],
            'parent_guardian_number' => ['nullable', 'string', 'max:30'],
            'parent_email' => ['required', 'email'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'student',
        ]);

        $student = Student::create([
            'user_id' => $user->id,
            'student_number' => $validated['student_number'],
            'grade_level' => $validated['grade_level'],
            'section_id' => $validated['section_id'],
            'student_type' => $validated['student_type'] ?? 'regular',
            'contact_number' => $validated['contact_number'] ?? null,
            'parent_name' => $validated['parent_name'] ?? null,
            'parent_guardian_number' => $validated['parent_guardian_number'] ?? null,
            'parent_email' => $validated['parent_email'],
            'qr_token' => Str::uuid()->toString(),
        ]);

        return response()->json([
            'message' => 'Student created successfully.',
            'data' => $student->load(['user', 'section', 'enrollments.teachingAssignment.subject']),
        ], 201);
    }

    public function show(Student $student): JsonResponse
    {
        return response()->json([
            'data' => $student->load(['user', 'section', 'attendanceRecords.classSession.subject']),
        ]);
    }

    public function update(Request $request, Student $student): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'unique:users,email,'.$student->user_id],
            'password' => ['sometimes', 'string', 'min:8'],
            'student_number' => ['sometimes', 'nullable', 'string', 'regex:/^\d{12}$/', 'unique:students,student_number,'.$student->id],
            'grade_level' => ['sometimes', 'nullable', 'string', 'max:50'],
            'section_id' => ['sometimes', 'nullable', 'exists:sections,id'],
            'student_type' => ['sometimes', 'in:regular,irregular'],
            'contact_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'parent_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'parent_guardian_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'parent_email' => ['sometimes', 'nullable', 'email'],
        ]);

        if (isset($validated['name']) || isset($validated['email']) || isset($validated['password'])) {
            $student->user->update(array_filter([
                'name' => $validated['name'] ?? null,
                'email' => $validated['email'] ?? null,
                'password' => $validated['password'] ?? null,
            ]));
        }

        $student->update(collect($validated)->only([
            'student_number', 'grade_level', 'section_id', 'student_type', 'contact_number', 'parent_name',
            'parent_guardian_number', 'parent_email',
        ])->filter()->all());

        return response()->json([
            'message' => 'Student updated successfully.',
            'data' => $student->fresh()->load(['user', 'section', 'enrollments.teachingAssignment.subject']),
        ]);
    }

    public function destroy(Student $student): JsonResponse
    {
        $user = $student->user;
        $student->delete();
        $user?->delete();

        return response()->json(['message' => 'Student deleted successfully.']);
    }

    public function import(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,pdf', 'max:5120'],
            'initial_password' => ['required', 'string', 'min:8', 'max:255'],
            'new_section_mappings' => ['nullable', 'json', 'max:10000'],
        ]);

        $isPdf = strtolower($validated['file']->getClientOriginalExtension()) === 'pdf';
        $handle = $isPdf
            ? fopen('php://temp', 'r+')
            : fopen($validated['file']->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => ['The import file could not be read.']]);
        }

        try {
            if ($isPdf) {
                fputcsv($handle, [
                    'LRN',
                    'STUDENT NAME',
                    'STUDENT CONTACT',
                    'STUDENT EMAIL',
                    'STRAND',
                    'PARENT NAME',
                    'PARENT CONTACT',
                    'PARENT EMAIL',
                ]);
                foreach ($this->extractPdfRosterRows($validated['file']->getRealPath()) as $pdfRow) {
                    fputcsv($handle, $pdfRow);
                }
                rewind($handle);
            }

            $header = fgetcsv($handle);
            if (! $header) {
                throw ValidationException::withMessages(['file' => ['CSV file is empty.']]);
            }

            $normalizedHeaders = array_map(
                fn ($column) => $this->normalizeCsvHeader((string) $column),
                $header,
            );
            $columns = [
                'student_number' => $this->findCsvColumn($normalizedHeaders, ['lrn', 'lrn number', 'student number']),
                'name' => $this->findCsvColumn($normalizedHeaders, ['student name', 'student s name', 'students name']),
                'contact_number' => $this->findCsvColumn(
                    $normalizedHeaders,
                    ['student contact number', 'student contact'],
                    ['contact', 'contact number'],
                ),
                'email' => $this->findCsvColumn(
                    $normalizedHeaders,
                    ['student email'],
                    ['email'],
                ),
                'strand' => $this->findCsvColumn($normalizedHeaders, ['strand', 'program block']),
                'parent_name' => $this->findCsvColumn($normalizedHeaders, ['parent name', 'parent s name', 'parents name']),
                'parent_guardian_number' => $this->findCsvColumn(
                    $normalizedHeaders,
                    ['parent contact number', 'parent contact'],
                    ['contact', 'contact number'],
                    1,
                ),
                'parent_email' => $this->findCsvColumn(
                    $normalizedHeaders,
                    ['parent email'],
                    ['email'],
                    1,
                ),
            ];

            $missingColumns = array_keys(array_filter($columns, fn ($index) => $index === null));
            if ($missingColumns) {
                throw ValidationException::withMessages([
                    'file' => ['CSV must include the roster columns for LRN, student name, student contact and email, strand, parent name, parent contact and email.'],
                ]);
            }

            $sections = Section::query()
                ->get()
                ->groupBy(fn (Section $section) => $this->normalizeStrand($section->name));
            $rawMappings = json_decode($validated['new_section_mappings'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($rawMappings)) {
                throw ValidationException::withMessages([
                    'new_section_mappings' => ['New program block details must be a JSON object.'],
                ]);
            }

            $newBlockMappings = [];
            foreach ($rawMappings as $strand => $sectionId) {
                if (! is_string($strand) || trim($strand) === ''
                    || ! is_array($sectionId)
                    || ! is_string($sectionId['name'] ?? null)
                    || trim($sectionId['name']) === ''
                    || strlen(trim($sectionId['name'])) > 255
                    || ! in_array((string) ($sectionId['grade_level'] ?? ''), ['11', '12'], true)) {
                    throw ValidationException::withMessages([
                        'new_section_mappings' => ['Each new strand needs a program-block name and a grade level of 11 or 12.'],
                    ]);
                }

                $newBlockMappings[$this->normalizeStrand($strand)] = [
                    'name' => trim($sectionId['name']),
                    'grade_level' => (string) $sectionId['grade_level'],
                ];
            }

            $rows = [];
            $unmappedStrands = [];
            $sectionMappings = [];
            $newBlockPlans = [];
            $rowNumber = 1;
            while (($row = fgetcsv($handle)) !== false) {
                $rowNumber++;
                if (! array_filter($row, fn ($value) => trim((string) $value) !== '')) {
                    continue;
                }

                $values = [];
                foreach ($columns as $field => $index) {
                    $values[$field] = $field === 'name'
                        ? trim((string) ($row[$index] ?? ''))
                        : $this->normalizeOptionalRosterValue((string) ($row[$index] ?? ''));
                }
                $rows[] = ['row_number' => $rowNumber, 'values' => $values];

                $strandKey = $this->normalizeStrand($values['strand']);
                if ($strandKey === '') {
                    continue;
                }

                if (isset($newBlockMappings[$strandKey])) {
                    $newBlockPlans[$strandKey] = $newBlockMappings[$strandKey];

                    continue;
                }

                $standardBlockName = $this->standardProgramBlockName($values['strand']);
                if ($standardBlockName !== null) {
                    $matchingBlocks = $sections
                        ->get($this->normalizeStrand($standardBlockName), collect())
                        ->filter(fn (Section $section) => (string) $section->grade_level === '11')
                        ->values();

                    if ($matchingBlocks->count() > 1) {
                        throw ValidationException::withMessages([
                            'file' => ["Multiple Grade 11 program blocks named {$standardBlockName} exist. Remove the duplicate before importing."],
                        ]);
                    }

                    if ($matchingBlocks->isNotEmpty()) {
                        $sectionMappings[$strandKey] = $matchingBlocks->first();
                    } else {
                        $newBlockPlans[$strandKey] = [
                            'name' => $standardBlockName,
                            'grade_level' => '11',
                        ];
                    }

                    continue;
                }

                $matchingSections = $sections->get($strandKey, collect());
                if ($matchingSections->count() === 1) {
                    $sectionMappings[$strandKey] = $matchingSections->first();
                } elseif (! isset($newBlockPlans[$strandKey])) {
                    $unmappedStrands[$strandKey] = $values['strand'];
                }
            }

            if ($unmappedStrands) {
                return response()->json([
                    'message' => 'Enter a program-block name and grade for each unrecognized strand before importing.',
                    'data' => [
                        'requires_mapping' => true,
                        'strands' => array_values($unmappedStrands),
                    ],
                ], 409);
            }

            $imported = 0;
            $failed = 0;
            $errors = [];
            $warnings = [];
            $warningCount = 0;
            $recordError = function (string $message) use (&$errors, &$failed): void {
                $failed++;
                if (count($errors) < 100) {
                    $errors[] = $message;
                }
            };
            $recordWarning = function (string $message) use (&$warnings, &$warningCount): void {
                $warningCount++;
                if (count($warnings) < 100) {
                    $warnings[] = $message;
                }
            };
            foreach ($rows as $importRow) {
                $rowNumber = $importRow['row_number'];
                $values = $importRow['values'];

                $studentNumber = $values['student_number'] === ''
                    ? null
                    : $this->normalizeStudentNumber($values['student_number']);
                if ($values['student_number'] !== '' && $studentNumber === null) {
                    $recordError("Row {$rowNumber}: LRN must contain exactly 12 digits; a trailing .00 from CSV export is allowed.");
                    continue;
                }
                $values['student_number'] = $studentNumber;
                if ($values['name'] === '') {
                    $recordError("Row {$rowNumber}: Student name is required.");
                    continue;
                }
                if (strlen($values['name']) > 255) {
                    $recordError("Row {$rowNumber}: Student name must be 255 characters or fewer.");
                    continue;
                }
                if ($values['email'] !== ''
                    && (strlen($values['email']) > 255 || ! filter_var($values['email'], FILTER_VALIDATE_EMAIL))) {
                    $recordWarning("Row {$rowNumber}: Student email is invalid and was left blank so it can be added later.");
                    $values['email'] = '';
                }
                if (strlen($values['contact_number']) > 30 || strlen($values['parent_guardian_number']) > 30) {
                    $recordError("Row {$rowNumber}: Contact numbers must be 30 characters or fewer.");
                    continue;
                }
                if (strlen($values['parent_name']) > 255) {
                    $recordError("Row {$rowNumber}: Parent name must be 255 characters or fewer.");
                    continue;
                }
                if ($values['parent_email'] !== ''
                    && (! filter_var($values['parent_email'], FILTER_VALIDATE_EMAIL) || strlen($values['parent_email']) > 255)) {
                    $recordWarning("Row {$rowNumber}: Parent email is invalid and was left blank so it can be added later.");
                    $values['parent_email'] = '';
                }
                $strandKey = $this->normalizeStrand($values['strand']);
                if ($values['student_number'] !== null
                    && Student::where('student_number', $values['student_number'])->exists()) {
                    $recordError("Row {$rowNumber}: LRN {$values['student_number']} already exists.");
                    continue;
                }
                if ($values['email'] !== '' && User::where('email', $values['email'])->exists()) {
                    $recordError("Row {$rowNumber}: Email {$values['email']} already exists.");
                    continue;
                }

                $section = DB::transaction(function () use (
                    $validated,
                    $values,
                    $strandKey,
                    $sectionMappings,
                    $newBlockPlans,
                ): ?Section {
                    $section = $sectionMappings[$strandKey] ?? null;
                    if (! $section && isset($newBlockPlans[$strandKey])) {
                        $plan = $newBlockPlans[$strandKey];
                        $section = Section::firstOrCreate([
                            'name' => $plan['name'],
                            'grade_level' => $plan['grade_level'],
                        ]);
                    }

                    $user = User::create([
                        'name' => $values['name'],
                        'email' => $values['email'] !== '' ? $values['email'] : null,
                        'password' => $validated['initial_password'],
                        'role' => 'student',
                    ]);

                    Student::create([
                        'user_id' => $user->id,
                        'student_number' => $values['student_number'],
                        'grade_level' => $section?->grade_level,
                        'section_id' => $section?->id,
                        'student_type' => 'regular',
                        'contact_number' => $values['contact_number'] ?: null,
                        'parent_name' => $values['parent_name'] ?: null,
                        'parent_guardian_number' => $values['parent_guardian_number'] ?: null,
                        'parent_email' => $values['parent_email'] !== '' ? $values['parent_email'] : null,
                        'qr_token' => Str::uuid()->toString(),
                    ]);

                    return $section;
                });
                $sectionMappings[$strandKey] = $section;
                $imported++;
            }
        } finally {
            fclose($handle);
        }

        return response()->json([
            'message' => 'Student roster import completed.',
            'data' => [
                'imported' => $imported,
                'failed' => $failed,
                'errors' => $errors,
                'errors_truncated' => $failed > count($errors),
                'warnings' => $warnings,
                'warnings_truncated' => $warningCount > count($warnings),
            ],
        ]);
    }

    private function extractPdfRosterRows(string $path): array
    {
        try {
            $document = (new Parser())->parseFile($path);
        } catch (\Exception $exception) {
            throw ValidationException::withMessages([
                'file' => ['Could not read this PDF. Upload an unencrypted PDF with selectable roster text.'],
            ]);
        }

        $rows = [];
        $foundHeader = false;
        $knownAnchors = null;

        foreach ($document->getPages() as $page) {
            $lines = $this->groupPdfTextLines($page->getDataTm());
            $headerIndex = null;
            $anchors = $knownAnchors;

            foreach ($lines as $index => $line) {
                $candidate = $this->pdfRosterHeaderAnchors($line['items']);
                if ($candidate !== null) {
                    $headerIndex = $index;
                    $anchors = $candidate;
                    $knownAnchors = $candidate;
                    break;
                }
            }

            if ($anchors === null) {
                continue;
            }
            if ($headerIndex !== null) {
                $foundHeader = true;
            }
            $currentRow = null;
            $pageLines = $headerIndex === null
                ? $lines
                : array_slice($lines, $headerIndex + 1);

            foreach ($pageLines as $line) {
                $lineText = implode(' ', array_column($line['items'], 'text'));
                if (preg_match('/\b(gafs a watch|generated|page \d+)\b/i', $lineText)) {
                    continue;
                }

                $cells = array_fill(0, 8, '');
                foreach ($line['items'] as $item) {
                    $column = $this->pdfRosterColumnForX($item['x'], $anchors);
                    $cells[$column] = trim($cells[$column].' '.$item['text']);
                }

                $lrn = preg_replace('/\D+/', '', $cells[0]) ?? '';
                if (preg_match('/^\d{12}$/', $lrn)) {
                    if ($currentRow !== null) {
                        $rows[] = $currentRow;
                    }
                    $currentRow = [$lrn, ...array_slice($cells, 1)];

                    continue;
                }

                if ($this->pdfRosterHeaderAnchors($line['items']) !== null || $currentRow === null) {
                    continue;
                }

                foreach ($cells as $index => $value) {
                    if ($value !== '') {
                        $currentRow[$index] = trim($currentRow[$index].' '.$value);
                    }
                }
            }

            if ($currentRow !== null) {
                $rows[] = $currentRow;
            }
        }

        if (! $foundHeader || ! $rows) {
            throw ValidationException::withMessages([
                'file' => ['No readable student roster table was found. Use a selectable-text PDF with the expected roster columns.'],
            ]);
        }

        return $rows;
    }

    private function groupPdfTextLines(array $data): array
    {
        $lines = [];
        foreach ($data as $item) {
            if (! isset($item[0][4], $item[0][5], $item[1])) {
                continue;
            }

            $text = trim((string) $item[1]);
            if ($text === '') {
                continue;
            }

            $x = (float) $item[0][4];
            $y = (float) $item[0][5];
            $lineIndex = null;
            foreach ($lines as $index => $line) {
                if (abs($line['y'] - $y) <= 2) {
                    $lineIndex = $index;
                    break;
                }
            }

            if ($lineIndex === null) {
                $lines[] = ['y' => $y, 'items' => []];
                $lineIndex = array_key_last($lines);
            }
            $lines[$lineIndex]['items'][] = ['x' => $x, 'text' => $text];
        }

        foreach ($lines as &$line) {
            usort($line['items'], fn ($first, $second) => $first['x'] <=> $second['x']);
        }
        unset($line);
        usort($lines, fn ($first, $second) => $second['y'] <=> $first['y']);

        return $lines;
    }

    private function pdfRosterHeaderAnchors(array $items): ?array
    {
        $anchors = array_fill(0, 8, null);
        $contactIndex = 0;
        $emailIndex = 0;

        foreach ($items as $item) {
            $header = $this->normalizeCsvHeader($item['text']);
            $column = match (true) {
                in_array($header, ['lrn', 'lrn number', 'student number'], true) => 0,
                in_array($header, ['student name', 'student s name', 'students name'], true) => 1,
                in_array($header, ['student contact', 'student contact number'], true) => 2,
                in_array($header, ['student email'], true) => 3,
                $header === 'strand' => 4,
                in_array($header, ['parent name', 'parent s name', 'parents name'], true) => 5,
                in_array($header, ['parent contact', 'parent contact number'], true) => 6,
                in_array($header, ['parent email'], true) => 7,
                $header === 'contact' && $contactIndex === 0 => 2,
                $header === 'contact' && $contactIndex === 1 => 6,
                $header === 'email' && $emailIndex === 0 => 3,
                $header === 'email' && $emailIndex === 1 => 7,
                default => null,
            };

            if ($header === 'contact') {
                $contactIndex++;
            } elseif ($header === 'email') {
                $emailIndex++;
            } elseif (in_array($header, ['student contact', 'student contact number', 'parent contact', 'parent contact number'], true)) {
                $contactIndex++;
            } elseif (in_array($header, ['student email', 'parent email'], true)) {
                $emailIndex++;
            }
            if ($column !== null) {
                $anchors[$column] = $item['x'];
            }
        }

        return in_array(null, $anchors, true) ? null : $anchors;
    }

    private function pdfRosterColumnForX(float $x, array $anchors): int
    {
        $column = 0;
        for ($index = 0; $index < count($anchors) - 1; $index++) {
            $midpoint = ($anchors[$index] + $anchors[$index + 1]) / 2;
            if ($x >= $midpoint) {
                $column = $index + 1;
            }
        }

        return $column;
    }

    public function exportPdf(): Response
    {
        $students = Student::with(['user', 'section', 'parents.user'])
            ->orderBy('student_number')
            ->get()
            ->map(fn (Student $student) => [
                'student_number' => $student->student_number,
                'name' => $student->user?->name ?? '',
                'contact_number' => $student->contact_number ?? '',
                'email' => $student->user?->email ?? '',
                'strand' => $student->section?->name ?? '',
                'parent_name' => $student->parent_name ?: $student->parents
                    ->map(fn ($parent) => $parent->user?->name)
                    ->filter()
                    ->unique()
                    ->implode(', '),
                'parent_guardian_number' => $student->parent_guardian_number ?? '',
                'parent_email' => $student->parent_email ?: $student->parents
                    ->map(fn ($parent) => $parent->email ?: $parent->user?->email)
                    ->filter()
                    ->unique()
                    ->implode(', '),
            ]);

        return Pdf::loadView('students.roster-pdf', [
            'students' => $students,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->download('student-roster.pdf');
    }

    private function normalizeStrand(string $strand): string
    {
        return strtolower(trim($strand));
    }

    private function normalizeStudentNumber(string $studentNumber): ?string
    {
        if (preg_match('/^\d{12}$/', $studentNumber)) {
            return $studentNumber;
        }

        if (preg_match('/^(\d{12})\.0+$/', $studentNumber, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private function normalizeOptionalRosterValue(string $value): string
    {
        $value = trim($value);
        $placeholder = strtolower(preg_replace('/[^a-z]/i', '', $value) ?? '');

        return in_array($placeholder, ['na', 'none', 'null', 'notapplicable'], true)
            || preg_match('/^[-–—]+$/u', $value)
            ? ''
            : $value;
    }

    private function standardProgramBlockName(string $strand): ?string
    {
        $normalized = preg_replace('/[^a-z0-9]/i', '', strtolower(trim($strand))) ?? '';

        return match ($normalized) {
            'abm', 'accountancybusinessandmanagement' => 'ABM',
            'humss', 'humanitiesandsocialsciences' => 'HUMSS',
            'stem', 'sciencetechnologyengineeringandmathematics' => 'STEM',
            'gas', 'generalacademicstrand' => 'GAS',
            'tvl', 'technicalvocationallivelihood' => 'TVL',
            default => null,
        };
    }

    private function normalizeCsvHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', trim($header)) ?? trim($header);

        return trim(preg_replace('/[^a-z0-9]+/i', ' ', strtolower($header)) ?? '');
    }

    private function findCsvColumn(
        array $headers,
        array $preferred,
        array $fallback = [],
        int $occurrence = 0,
    ): ?int {
        foreach ($preferred as $alias) {
            $index = array_search($alias, $headers, true);
            if ($index !== false) {
                return $index;
            }
        }

        $matches = [];
        foreach ($headers as $index => $header) {
            if (in_array($header, $fallback, true)) {
                $matches[] = $index;
            }
        }

        return $matches[$occurrence] ?? null;
    }
}
