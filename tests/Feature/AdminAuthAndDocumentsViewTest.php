<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthAndDocumentsViewTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::create([
            'name' => 'Admin Test',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_admin_documents_index_renders_without_push_stack_exception(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/admin/documents');

        $response->assertStatus(200);
        $response->assertSee('Kelola Dokumen');
        $response->assertSee('initializeAdminPlayButtons');
    }

    public function test_admin_login_success_shows_notification_and_no_cache_headers(): void
    {
        $this->createAdmin();

        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->followingRedirects()
            ->post('/admin/login', [
                'email' => 'admin@example.com',
                'password' => 'secret123',
            ]);

        $response->assertStatus(200);
        $this->assertAuthenticated();
        $response->assertSee('Selamat datang, Admin Test!');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_admin_login_failure_shows_error_notification(): void
    {
        $this->createAdmin();

        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->from('/admin/login')
            ->followingRedirects()
            ->post('/admin/login', [
                'email' => 'admin@example.com',
                'password' => 'wrong-password',
            ]);

        $response->assertStatus(200);
        $this->assertGuest();
        $response->assertSee('Email atau kata sandi salah.');
    }

    public function test_non_admin_login_is_rejected_with_error_notification(): void
    {
        User::create([
            'name' => 'Regular User',
            'email' => 'user@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'user',
            'is_active' => true,
        ]);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->from('/admin/login')
            ->followingRedirects()
            ->post('/admin/login', [
                'email' => 'user@example.com',
                'password' => 'secret123',
            ]);

        $response->assertStatus(200);
        $this->assertGuest();
        $response->assertSee('Akses ini khusus untuk admin.');
    }

    public function test_admin_logout_shows_notification_and_clears_auth_state(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->followingRedirects()
            ->post('/admin/logout');

        $response->assertStatus(200);
        $this->assertGuest();
        $response->assertSee('Anda telah berhasil logout.');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_admin_logout_behind_https_proxy_redirects_to_https(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->withServerVariables([
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'austat.web.bps.go.id',
                'HTTP_HOST' => 'austat.web.bps.go.id',
            ])
            ->post('/admin/logout');

        $response->assertStatus(302);
        $this->assertStringStartsWith('https://austat.web.bps.go.id', (string) $response->headers->get('Location'));
    }
}
