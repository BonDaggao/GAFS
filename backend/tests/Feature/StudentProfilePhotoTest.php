<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_upload_a_jpeg_profile_photo(): void
    {
        Storage::fake('public');
        $studentUser = User::factory()->create(['role' => 'student']);
        $section = Section::create(['name' => 'Test Section', 'grade_level' => '1']);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'student_number' => 'STUDENT-001',
            'grade_level' => '1',
            'section_id' => $section->id,
            'parent_email' => 'parent@example.com',
            'qr_token' => Str::uuid()->toString(),
        ]);

        $response = $this->actingAs($studentUser, 'sanctum')
            ->postJson('/api/student/profile/photo', [
                'photo' => base64_encode(UploadedFile::fake()->image('profile.jpg', 64, 64)->getContent()),
                'content_type' => 'image/jpeg',
            ]);

        $response->assertOk()
            ->assertJsonStructure(['message', 'profile_photo_url'])
            ->assertJsonPath('profile_photo_url', fn (string $url) => str_starts_with($url, 'data:image/jpeg;base64,'));

        $this->assertNotNull($student->fresh()->profile_photo_path);
        Storage::disk('public')->assertExists($student->fresh()->profile_photo_path);
        $storedPhoto = Storage::disk('public')->get($student->fresh()->profile_photo_path);
        $this->assertSame(
            'data:image/jpeg;base64,'.base64_encode($storedPhoto),
            $response->json('profile_photo_url'),
        );

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/student/profile')
            ->assertOk()
            ->assertJsonPath('student.profile_photo_url', fn (string $url) => str_starts_with($url, 'data:image/jpeg;base64,'));
    }

    public function test_profile_photos_use_the_configured_storage_disk(): void
    {
        Storage::fake('public');
        Storage::fake('profile-photos');
        config(['filesystems.profile_photo_disk' => 'profile-photos']);

        $photoOwner = $this->createStudentWithPhotoOwner('CUSTOM-DISK');
        $response = $this->actingAs($photoOwner['user'], 'sanctum')
            ->postJson('/api/student/profile/photo', [
                'photo' => base64_encode(UploadedFile::fake()->image('profile.jpg', 64, 64)->getContent()),
                'content_type' => 'image/jpeg',
            ]);

        $response->assertOk()
            ->assertJsonPath('profile_photo_url', fn (string $url) => str_starts_with($url, 'data:image/jpeg;base64,'));

        $path = $photoOwner['student']->fresh()->profile_photo_path;
        Storage::disk('profile-photos')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_student_profile_photo_upload_rejects_webp(): void
    {
        $studentUser = User::factory()->create(['role' => 'student']);
        $section = Section::create(['name' => 'Test Section', 'grade_level' => '1']);
        Student::create([
            'user_id' => $studentUser->id,
            'student_number' => 'STUDENT-002',
            'grade_level' => '1',
            'section_id' => $section->id,
            'parent_email' => 'parent@example.com',
            'qr_token' => Str::uuid()->toString(),
        ]);

        $this->actingAs($studentUser, 'sanctum')
            ->postJson('/api/student/profile/photo', [
                'photo' => base64_encode(UploadedFile::fake()->image('profile.webp', 64, 64)->getContent()),
                'content_type' => 'image/webp',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('content_type');
    }

    public function test_profile_photo_is_scoped_to_the_authenticated_student(): void
    {
        Storage::fake('public');

        $firstStudent = $this->createStudentWithPhotoOwner('FIRST-001');
        $secondStudent = $this->createStudentWithPhotoOwner('SECOND-002');

        $firstPhoto = UploadedFile::fake()->image('first.jpg', 64, 64)->getContent();
        $secondPhoto = UploadedFile::fake()->image('second.png', 64, 64)->getContent();

        $firstUpload = $this->actingAs($firstStudent['user'], 'sanctum')
            ->postJson('/api/student/profile/photo', [
                'photo' => base64_encode($firstPhoto),
                'content_type' => 'image/jpeg',
            ]);
        $firstUpload->assertOk()
            ->assertJsonPath('profile_photo_url', fn (string $url) => str_starts_with($url, 'data:image/jpeg;base64,'));

        $secondUpload = $this->actingAs($secondStudent['user'], 'sanctum')
            ->postJson('/api/student/profile/photo', [
                'photo' => base64_encode($secondPhoto),
                'content_type' => 'image/png',
            ]);
        $secondUpload->assertOk()
            ->assertJsonPath('profile_photo_url', fn (string $url) => str_starts_with($url, 'data:image/png;base64,'));

        $firstPath = $firstStudent['student']->fresh()->profile_photo_path;
        $secondPath = $secondStudent['student']->fresh()->profile_photo_path;
        $this->assertStringStartsWith("student-profiles/{$firstStudent['student']->id}/", $firstPath);
        $this->assertStringStartsWith("student-profiles/{$secondStudent['student']->id}/", $secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        $this->assertSame(
            'data:image/jpeg;base64,'.base64_encode(Storage::disk('public')->get($firstPath)),
            $firstUpload->json('profile_photo_url'),
        );
        $this->assertSame(
            'data:image/png;base64,'.base64_encode(Storage::disk('public')->get($secondPath)),
            $secondUpload->json('profile_photo_url'),
        );

        $this->actingAs($firstStudent['user'], 'sanctum')
            ->getJson('/api/student/profile')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('student.profile_photo_url', 'data:image/jpeg;base64,'.base64_encode(Storage::disk('public')->get($firstPath)));

        $this->actingAs($secondStudent['user'], 'sanctum')
            ->getJson('/api/student/profile')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('student.profile_photo_url', 'data:image/png;base64,'.base64_encode(Storage::disk('public')->get($secondPath)));
    }

    public function test_student_without_an_uploaded_photo_has_no_profile_photo(): void
    {
        Storage::fake('public');

        $photoOwner = $this->createStudentWithPhotoOwner('PHOTO-OWNER');
        $noPhotoStudent = $this->createStudentWithPhotoOwner('NO-PHOTO');
        $photo = UploadedFile::fake()->image('owner.jpg', 64, 64)->getContent();

        $this->actingAs($photoOwner['user'], 'sanctum')
            ->postJson('/api/student/profile/photo', [
                'photo' => base64_encode($photo),
                'content_type' => 'image/jpeg',
            ])
            ->assertOk();

        $this->actingAs($noPhotoStudent['user'], 'sanctum')
            ->getJson('/api/student/profile')
            ->assertOk()
            ->assertJsonPath('student.profile_photo_url', null);
    }

    public function test_student_can_delete_only_their_own_profile_photo(): void
    {
        Storage::fake('public');

        $photoOwner = $this->createStudentWithPhotoOwner('DELETE-OWNER');
        $otherStudent = $this->createStudentWithPhotoOwner('DELETE-OTHER');

        $this->actingAs($photoOwner['user'], 'sanctum')
            ->postJson('/api/student/profile/photo', [
                'photo' => base64_encode(UploadedFile::fake()->image('owner.jpg', 64, 64)->getContent()),
                'content_type' => 'image/jpeg',
            ])
            ->assertOk();
        $this->actingAs($otherStudent['user'], 'sanctum')
            ->postJson('/api/student/profile/photo', [
                'photo' => base64_encode(UploadedFile::fake()->image('other.jpg', 64, 64)->getContent()),
                'content_type' => 'image/jpeg',
            ])
            ->assertOk();

        $photoOwnerPath = $photoOwner['student']->fresh()->profile_photo_path;
        $otherPhotoPath = $otherStudent['student']->fresh()->profile_photo_path;

        $this->actingAs($photoOwner['user'], 'sanctum')
            ->deleteJson('/api/student/profile/photo')
            ->assertOk()
            ->assertJsonPath('profile_photo_url', null);

        $this->assertNull($photoOwner['student']->fresh()->profile_photo_path);
        Storage::disk('public')->assertMissing($photoOwnerPath);
        $this->assertSame($otherPhotoPath, $otherStudent['student']->fresh()->profile_photo_path);
        Storage::disk('public')->assertExists($otherPhotoPath);
    }

    private function createStudentWithPhotoOwner(string $studentNumber): array
    {
        $user = User::factory()->create(['role' => 'student']);
        $section = Section::create(['name' => "Section {$studentNumber}", 'grade_level' => '1']);
        $student = Student::create([
            'user_id' => $user->id,
            'student_number' => $studentNumber,
            'grade_level' => '1',
            'section_id' => $section->id,
            'parent_email' => "parent-{$studentNumber}@example.com",
            'qr_token' => Str::uuid()->toString(),
        ]);

        return compact('user', 'student');
    }
}
