<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminStudentRosterTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_import_roster_and_reuse_standard_grade_11_program_block(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $section = Section::create(['name' => 'ABM', 'grade_level' => '11']);
        $csv = <<<'CSV'
LRN,STUDENT'S NAME,CONTACT #,EMAIL,STRAND,PARENT'NAME,CONTACT #,EMAIL
123456789012,Student One,09171234567,student@example.com,"Accountancy, Business and Management",Parent One,09181234567,
CSV;

        $this->actingAs($admin, 'sanctum')
            ->post('/api/admin/students/import', [
                'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
                'initial_password' => 'SharedPassword123',
            ])
            ->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.failed', 0);

        $user = User::where('email', 'student@example.com')->firstOrFail();
        $this->assertSame('Student One', $user->name);
        $this->assertTrue(Hash::check('SharedPassword123', $user->password));
        $this->assertDatabaseHas('students', [
            'user_id' => $user->id,
            'student_number' => '123456789012',
            'grade_level' => '11',
            'section_id' => $section->id,
            'contact_number' => '09171234567',
            'parent_name' => 'Parent One',
            'parent_guardian_number' => '09181234567',
            'parent_email' => null,
        ]);
    }

    public function test_admin_import_automatically_creates_standard_grade_11_program_block(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = <<<'CSV'
LRN,STUDENT'S NAME,CONTACT #,EMAIL,STRAND,PARENT NAME,CONTACT #,EMAIL
123456789012,Student One,09171234567,student@example.com,"Accountancy, Business and Management",Parent One,09181234567,parent@example.com
CSV;

        $this->actingAs($admin, 'sanctum')
            ->post('/api/admin/students/import', [
                'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
                'initial_password' => 'SharedPassword123',
            ])
            ->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.failed', 0);

        $section = Section::where('name', 'ABM')->where('grade_level', '11')->firstOrFail();
        $this->assertDatabaseHas('students', [
            'student_number' => '123456789012',
            'section_id' => $section->id,
            'grade_level' => '11',
        ]);
    }

    public function test_admin_import_normalizes_zero_decimal_lrns_without_rounding_other_values(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = <<<'CSV'
LRN,STUDENT'S NAME,CONTACT #,EMAIL,STRAND,PARENT NAME,CONTACT #,EMAIL
123456789012.00,Decimal Student,09171234567,decimal@example.com,"Accountancy, Business and Management",Parent One,09181234567,parent@example.com
123456789013.01,Invalid Fraction,09171234568,fraction@example.com,"Accountancy, Business and Management",Parent Two,09181234568,parent2@example.com
CSV;

        $this->actingAs($admin, 'sanctum')
            ->post('/api/admin/students/import', [
                'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
                'initial_password' => 'SharedPassword123',
            ])
            ->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.failed', 1)
            ->assertJsonPath('data.errors.0', 'Row 3: LRN must contain exactly 12 digits; a trailing .00 from CSV export is allowed.');

        $this->assertDatabaseHas('students', ['student_number' => '123456789012']);
        $this->assertDatabaseMissing('users', ['email' => 'fraction@example.com']);
    }

    public function test_admin_can_import_and_later_complete_a_student_with_missing_roster_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = <<<'CSV'
LRN,STUDENT'S NAME,CONTACT #,EMAIL,STRAND,PARENT NAME,CONTACT #,EMAIL
,Student Awaiting Details,,,,,,
CSV;

        $this->actingAs($admin, 'sanctum')
            ->post('/api/admin/students/import', [
                'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
                'initial_password' => 'SharedPassword123',
            ])
            ->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.failed', 0);

        $user = User::where('name', 'Student Awaiting Details')->firstOrFail();
        $student = Student::where('user_id', $user->id)->firstOrFail();
        $this->assertNull($user->email);
        $this->assertNull($student->student_number);
        $this->assertNull($student->grade_level);
        $this->assertNull($student->section_id);

        $section = Section::create(['name' => 'ABM', 'grade_level' => '11']);
        $this->actingAs($admin, 'sanctum')
            ->put("/api/admin/students/{$student->id}", [
                'name' => $user->name,
                'email' => 'completed@example.com',
                'student_number' => '123456789012',
                'grade_level' => '11',
                'section_id' => $section->id,
            ])
            ->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'completed@example.com',
        ]);
        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'student_number' => '123456789012',
            'grade_level' => '11',
            'section_id' => $section->id,
        ]);
    }

    public function test_csv_import_treats_common_no_email_placeholders_as_blank_for_both_email_columns(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = <<<'CSV'
LRN,STUDENT'S NAME,CONTACT #,EMAIL,STRAND,PARENT NAME,CONTACT #,EMAIL
123456789012,Student One,,N/A,ABM,,,"n/a"
123456789013,Student Two,,n/a,ABM,,,"NA"
123456789014,Student Three,,NA,ABM,,,"na"
123456789015,Student Four,,na,ABM,,,"N/A"
CSV;

        $this->actingAs($admin, 'sanctum')
            ->post('/api/admin/students/import', [
                'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
                'initial_password' => 'SharedPassword123',
            ])
            ->assertOk()
            ->assertJsonPath('data.imported', 4)
            ->assertJsonPath('data.failed', 0)
            ->assertJsonPath('data.warnings', []);

        $this->assertSame(4, User::whereIn('name', [
            'Student One',
            'Student Two',
            'Student Three',
            'Student Four',
        ])->whereNull('email')->count());
        $this->assertSame(4, Student::whereIn('student_number', [
            '123456789012',
            '123456789013',
            '123456789014',
            '123456789015',
        ])->whereNull('parent_email')->count());
    }

    public function test_admin_is_asked_for_a_name_and_grade_for_unknown_strands(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = <<<'CSV'
LRN,STUDENT'S NAME,CONTACT #,EMAIL,STRAND,PARENT NAME,CONTACT #,EMAIL
123456789012,Student One,09171234567,student@example.com,"Agriculture and Fisheries",Parent One,09181234567,parent@example.com
CSV;

        $this->actingAs($admin, 'sanctum')
            ->post('/api/admin/students/import', [
                'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
                'initial_password' => 'SharedPassword123',
            ])
            ->assertStatus(409)
            ->assertJsonPath('data.requires_mapping', true)
            ->assertJsonPath('data.strands.0', 'Agriculture and Fisheries');

        $this->assertDatabaseMissing('users', ['email' => 'student@example.com']);

        $this->actingAs($admin, 'sanctum')
            ->post('/api/admin/students/import', [
                'file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
                'initial_password' => 'SharedPassword123',
                'new_section_mappings' => json_encode([
                    'Agriculture and Fisheries' => [
                        'name' => 'AGRI',
                        'grade_level' => '11',
                    ],
                ], JSON_THROW_ON_ERROR),
            ])
            ->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.failed', 0);

        $section = Section::where('name', 'AGRI')->where('grade_level', '11')->firstOrFail();
        $this->assertDatabaseHas('students', [
            'student_number' => '123456789012',
            'section_id' => $section->id,
            'grade_level' => '11',
        ]);
    }

    public function test_admin_can_download_student_roster_pdf(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $section = Section::create(['name' => 'Test Strand', 'grade_level' => '11']);
        $studentUser = User::factory()->create(['role' => 'student']);
        Student::create([
            'user_id' => $studentUser->id,
            'student_number' => '123456789012',
            'grade_level' => '11',
            'section_id' => $section->id,
            'parent_email' => '',
            'qr_token' => Str::uuid()->toString(),
        ]);

        $this->actingAs($admin, 'sanctum')
            ->get('/api/admin/students/export-pdf')
            ->assertOk()
            ->assertDownload('student-roster.pdf');
    }

    public function test_admin_can_import_selectable_text_student_roster_pdf(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $section = Section::create(['name' => 'Test Strand', 'grade_level' => '11']);
        $studentUser = User::factory()->create([
            'role' => 'student',
            'name' => 'Student One',
            'email' => 'student@example.com',
        ]);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'student_number' => '123456789012',
            'grade_level' => '11',
            'section_id' => $section->id,
            'contact_number' => '09171234567',
            'parent_name' => 'Parent One',
            'parent_guardian_number' => '09181234567',
            'parent_email' => 'parent@example.com',
            'qr_token' => Str::uuid()->toString(),
        ]);

        $pdf = $this->actingAs($admin, 'sanctum')
            ->get('/api/admin/students/export-pdf')
            ->assertOk()
            ->getContent();

        $student->delete();
        $studentUser->delete();

        $this->actingAs($admin, 'sanctum')
            ->post('/api/admin/students/import', [
                'file' => UploadedFile::fake()->createWithContent('roster.pdf', $pdf),
                'initial_password' => 'SharedPassword123',
            ])
            ->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.failed', 0);

        $this->assertDatabaseHas('students', [
            'student_number' => '123456789012',
            'contact_number' => '09171234567',
            'parent_name' => 'Parent One',
            'parent_guardian_number' => '09181234567',
            'parent_email' => 'parent@example.com',
        ]);
    }

    public function test_pdf_import_treats_not_applicable_and_invalid_emails_as_blank_optional_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $section = Section::create(['name' => 'HUMSS', 'grade_level' => '11']);
        $studentUser = User::factory()->create(['role' => 'student']);
        $studentUser->forceFill(['email' => '@marieltalosigballonos@gmail.com'])->save();
        $student = Student::create([
            'user_id' => $studentUser->id,
            'student_number' => '123456789012',
            'grade_level' => '11',
            'section_id' => $section->id,
            'parent_email' => 'N\\A',
            'qr_token' => Str::uuid()->toString(),
        ]);

        $pdf = $this->actingAs($admin, 'sanctum')
            ->get('/api/admin/students/export-pdf')
            ->assertOk()
            ->getContent();

        $student->delete();
        $studentUser->delete();

        $this->actingAs($admin, 'sanctum')
            ->post('/api/admin/students/import', [
                'file' => UploadedFile::fake()->createWithContent('roster.pdf', $pdf),
                'initial_password' => 'SharedPassword123',
            ])
            ->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.failed', 0)
            ->assertJsonPath('data.warnings.0', 'Row 2: Student email is invalid and was left blank so it can be added later.');

        $importedUser = User::where('name', $studentUser->name)->firstOrFail();
        $this->assertNull($importedUser->email);
        $this->assertDatabaseHas('students', [
            'user_id' => $importedUser->id,
            'parent_email' => null,
        ]);
    }
}
