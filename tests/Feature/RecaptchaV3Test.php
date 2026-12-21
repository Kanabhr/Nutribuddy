<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Security\RecaptchaService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RecaptchaV3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    private function enableRecaptcha(float $minScore = 0.5): void
    {
        config([
            'services.recaptcha.enabled' => true,
            'services.recaptcha.site_key' => 'test-site-key',
            'services.recaptcha.secret_key' => 'test-secret-key',
            'services.recaptcha.min_score' => $minScore,
        ]);
    }

    public function test_forms_succeed_without_token_when_recaptcha_is_disabled(): void
    {
        config(['services.recaptcha.enabled' => false]);
        Http::fake();

        $this->postJson(route('newsletter.subscribe'), [
            'email' => 'parent@example.com',
            'source' => 'footer',
        ])->assertOk();

        $this->post(route('contact.store'), [
            'first_name' => 'Priya',
            'last_name' => 'Sharma',
            'email' => 'priya@example.com',
            'subject' => 'Question about a product',
            'message' => 'Please share product details for my child.',
        ])->assertRedirect();

        Http::assertNothingSent();
    }

    public function test_missing_or_rejected_token_fails_across_tier_1_forms_when_enabled(): void
    {
        $this->enableRecaptcha();

        Http::fake([
            RecaptchaService::SITEVERIFY_URL => Http::response([
                'success' => true,
                'action' => 'newsletter_subscribe',
                'score' => 0.2,
            ], 200),
        ]);

        // Missing token on contact form
        $this->post(route('contact.store'), [
            'first_name' => 'Priya',
            'email' => 'priya@example.com',
            'subject' => 'Question about a product',
            'message' => 'Please share product details for my child.',
        ])->assertSessionHasErrors('recaptcha_token');

        // Low score on newsletter
        $this->postJson(route('newsletter.subscribe'), [
            'email' => 'bot@example.com',
            'source' => 'footer',
            'recaptcha_token' => 'low-score-token',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['recaptcha_token']);

        // Action mismatch on podcast question
        $this->postJson(route('broadcast.question.store'), [
            'question' => 'Is this safe?',
            'recaptcha_token' => 'wrong-action-token',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['recaptcha_token']);

        // Missing token on podcast guest, send OTP, and admin login
        $this->postJson(route('broadcast.guest.store'), [
            'guest_name' => 'Dr. Mehta',
            'expertise' => 'Pediatrician',
            'email' => 'doc@example.com',
            'phone' => '9876543210',
            'topic' => 'Child nutrition',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['recaptcha_token']);

        $this->postJson(route('frontend.sendOtp'), [
            'phone' => '9876543210',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['recaptcha_token']);

        $this->post(route('admin.login.post'), [
            'email' => 'admin@example.com',
            'password' => 'secret123',
        ])->assertSessionHasErrors('recaptcha_token');
    }

    public function test_valid_recaptcha_v3_tokens_pass_verification_for_tier_1_forms(): void
    {
        $this->enableRecaptcha(0.5);
        config([
            'services.aisensy.enabled' => true,
            'services.aisensy.api_key' => 'test-aisensy-key',
            'services.aisensy.otp_campaign' => 'customer-otp',
        ]);

        Http::fake([
            RecaptchaService::SITEVERIFY_URL => function ($request) {
                $token = $request['response'] ?? '';
                $action = match ($token) {
                    'tok-contact' => 'contact_submit',
                    'tok-newsletter' => 'newsletter_subscribe',
                    'tok-question' => 'podcast_question',
                    'tok-guest' => 'podcast_guest',
                    'tok-otp' => 'login_send_otp',
                    'tok-admin' => 'admin_login',
                    default => 'unknown',
                };

                return Http::response([
                    'success' => true,
                    'action' => $action,
                    'score' => 0.85,
                ], 200);
            },
            'backend.aisensy.com/*' => Http::response(['success' => true], 200),
        ]);

        $this->post(route('contact.store'), [
            'first_name' => 'Priya',
            'last_name' => 'Sharma',
            'email' => 'priya@example.com',
            'subject' => 'Question about a product',
            'message' => 'Please share product details for my child.',
            'recaptcha_token' => 'tok-contact',
        ])->assertRedirect();

        $this->postJson(route('newsletter.subscribe'), [
            'email' => 'valid@example.com',
            'source' => 'footer',
            'recaptcha_token' => 'tok-newsletter',
        ])->assertOk();

        $this->postJson(route('broadcast.question.store'), [
            'parent_name' => 'Riya',
            'question' => 'How to boost iron naturally?',
            'recaptcha_token' => 'tok-question',
        ])->assertCreated();

        $this->postJson(route('broadcast.guest.store'), [
            'guest_name' => 'Dr. Mehta',
            'expertise' => 'Pediatrician',
            'email' => 'doc@example.com',
            'phone' => '9876543210',
            'topic' => 'Child gut health',
            'recaptcha_token' => 'tok-guest',
        ])->assertCreated();

        $this->postJson(route('frontend.sendOtp'), [
            'phone' => '9876543210',
            'recaptcha_token' => 'tok-otp',
        ])->assertOk();

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => Hash::make('AdminPass123!'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->post(route('admin.login.post'), [
            'email' => $admin->email,
            'password' => 'AdminPass123!',
            'recaptcha_token' => 'tok-admin',
        ])
            ->assertRedirect(route('admin.index'))
            ->assertSessionDoesntHaveErrors();

        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_views_and_csp_include_recaptcha_v3_when_enabled(): void
    {
        $this->enableRecaptcha();

        $contactResponse = $this->get(route('contact'))->assertOk();
        $contactResponse->assertSee('data-recaptcha-action="contact_submit"', false);
        $contactResponse->assertSee('https://www.google.com/recaptcha/api.js?render=test-site-key', false);

        $csp = (string) $contactResponse->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://www.google.com/recaptcha/', $csp);
        $this->assertStringContainsString('https://www.gstatic.com/recaptcha/', $csp);

        $this->get(route('signin'))
            ->assertOk()
            ->assertSee('data-recaptcha-action="admin_login"', false)
            ->assertSee('https://www.google.com/recaptcha/api.js?render=test-site-key', false);
    }
}
