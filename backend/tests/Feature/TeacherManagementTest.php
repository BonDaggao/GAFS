<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_teacher_with_contact_info_and_active_status_by_default(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/teachers', [
                'name' => 'Test Teacher',
                'email' => 'teacher@example.com',
                'password' => 'password123',
                'contact_number' => '09171234567',
            ])
            ->assertCreated()
            ->assertJsonPath('data.contact_number', '09171234567')
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('teachers', [
            'id' => $response->json('data.id'),
            'contact_number' => '09171234567',
            'status' => 'active',
        ]);
    }

    public function test_marking_a_teacher_inactive_revokes_access_and_prevents_login(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacherUser = User::factory()->create([
            'role' => 'teacher',
            'email' => 'teacher@example.com',
            'password' => 'password123',
        ]);
        $teacher = Teacher::create(['user_id' => $teacherUser->id]);
        $token = $teacherUser->createToken('test-token')->plainTextToken;

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/teachers/{$teacher->id}", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/user')
            ->assertUnauthorized();

        $this->postJson('/api/login', [
            'email' => 'teacher@example.com',
            'password' => 'password123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }
}
