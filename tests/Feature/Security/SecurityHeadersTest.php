<?php

namespace Tests\Feature\Security;

use App\Enums\RoleName;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_every_response_carries_the_protective_headers(): void
    {
        $reponse = $this->getJson('/api/v1/health')->assertOk();

        $reponse->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString('camera=()', $reponse->headers->get('Permissions-Policy'));
    }

    public function test_the_application_page_gets_a_content_security_policy_with_a_nonce(): void
    {
        $reponse = $this->withoutVite()->get('/')->assertOk();

        $csp = $reponse->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\\/=]{16,}'/", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
    }

    public function test_the_strict_transport_header_is_only_sent_over_https(): void
    {
        $this->getJson('/api/v1/health')->assertHeaderMissing('Strict-Transport-Security');
        $this->getJson('https://localhost/api/v1/health')->assertHeader('Strict-Transport-Security');
    }

    public function test_private_data_is_never_served_without_an_account(): void
    {
        foreach (['/api/v1/employees', '/api/v1/me', '/api/v1/admin/users', '/api/v1/pharma/articles', '/api/v1/pharma/dashboard', '/api/v1/pharma/ventes/1/recu', '/api/v1/employees/1/photo', '/api/v1/attachments/1'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
    }

    public function test_a_disabled_account_cannot_use_the_api(): void
    {
        $user = $this->userWithRole(RoleName::Administrateur);
        $user->update(['is_active' => false]);

        $this->actingAs($user)->getJson('/api/v1/pharma/articles')->assertUnauthorized();
    }

    public function test_the_api_is_rate_limited(): void
    {
        $this->assertNotNull(app('router')->getMiddlewareGroups()['api'] ?? null);
        $this->assertContains('throttle:api', app('router')->getMiddlewareGroups()['api']);
    }
}
