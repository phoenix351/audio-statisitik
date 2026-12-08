<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(string $password = 'secret123'): User
    {
        return User::create([
            'name' => 'Admin Test',
            'email' => 'admin@example.com',
            'password' => Hash::make($password),
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_guest_cannot_access_admin_password_page(): void
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/admin/password');

        $response->assertRedirect('/admin/login');
    }

    public function test_non_admin_cannot_access_admin_password_page(): void
    {
        $user = User::create([
            'name' => 'Regular User',
            'email' => 'user@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'user',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/admin/password');

        $response->assertRedirect('/admin/login');
    }

    public function test_admin_can_view_change_password_page_and_nav_link(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/admin/password');

        $response->assertStatus(200);
        $response->assertSee('Ubah Password Admin');
        $response->assertSee('Ubah Password');
        $response->assertSee('Simpan Password Baru');
    }

    public function test_admin_can_update_password_and_login_with_new_password(): void
    {
        $admin = $this->createAdmin('secret123');

        $response = $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->from('/admin/password')
            ->followingRedirects()
            ->put('/admin/password', [
                'current_password' => 'secret123',
                'password' => 'new-secret-456',
                'password_confirmation' => 'new-secret-456',
            ]);

        $response->assertStatus(200);
        $response->assertSee('Kata sandi admin berhasil diperbarui.');

        $admin->refresh();
        $this->assertTrue(Hash::check('new-secret-456', $admin->password));
        $this->assertFalse(Hash::check('secret123', $admin->password));
    }

    public function test_admin_password_update_rejects_wrong_current_password(): void
    {
        $admin = $this->createAdmin('secret123');

        $response = $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->from('/admin/password')
            ->put('/admin/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-secret-456',
                'password_confirmation' => 'new-secret-456',
            ]);

        $response->assertRedirect('/admin/password');
        $response->assertSessionHasErrors(['current_password']);

        $admin->refresh();
        $this->assertTrue(Hash::check('secret123', $admin->password));
    }

    public function test_admin_password_update_validates_confirmation_length_and_difference(): void
    {
        $admin = $this->createAdmin('secret123');

        // Same as current password
        $sameResponse = $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->from('/admin/password')
            ->put('/admin/password', [
                'current_password' => 'secret123',
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
            ]);
        $sameResponse->assertSessionHasErrors(['password']);

        // Too short & mismatched confirmation
        $shortResponse = $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->from('/admin/password')
            ->put('/admin/password', [
                'current_password' => 'secret123',
                'password' => 'short',
                'password_confirmation' => 'mismatch',
            ]);
        $shortResponse->assertSessionHasErrors(['password']);

        $admin->refresh();
        $this->assertTrue(Hash::check('secret123', $admin->password));
    }
}
