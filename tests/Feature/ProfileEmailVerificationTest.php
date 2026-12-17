<?php

namespace Tests\Feature;

use App\Mail\EmailVerificationOtpMail;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class ProfileEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_shows_unverified_and_verified_badges_and_blocks_direct_email_overwrite(): void
    {
        $unverified = User::factory()->create([
            'role' => 'customer',
            'email' => 'pending@example.com',
            'email_verified_at' => null,
        ]);

        $this->actingAs($unverified)
            ->get(route('personal-info'))
            ->assertOk()
            ->assertSee('Unverified')
            ->assertSee('Verify / Edit')
            ->assertSee('id="emailOtpModal"', false);

        // Attempt to change email directly via personal-info update must NOT mutate email
        $this->actingAs($unverified)
            ->postJson(route('personal-info.update'), [
                'first_name' => 'Asha',
                'last_name' => 'Patel',
                'email' => 'attacker@example.com',
                'phone' => '9876543210',
            ])
            ->assertOk();

        $unverified->refresh();
        $this->assertSame('pending@example.com', $unverified->email);
        $this->assertNull($unverified->email_verified_at);
    }

    public function test_customer_can_add_or_change_email_via_otp_and_stamp_email_verified_at(): void
    {
        Mail::fake();

        $other = User::factory()->create(['role' => 'customer', 'email' => 'taken@example.com']);
        $user = User::factory()->create([
            'role' => 'customer',
            'email' => 'old.unverified@example.com',
            'email_verified_at' => null,
        ]);

        // Duplicate email belonging to someone else is rejected
        $this->actingAs($user)
            ->postJson(route('personal-info.email.send-otp'), ['email' => 'taken@example.com'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        // Send OTP to new valid email synchronously (OTP must never leak in response)
        $res = $this->actingAs($user)
            ->postJson(route('personal-info.email.send-otp'), ['email' => 'NewEmail@Example.com'])
            ->assertOk()
            ->assertJson(['success' => true, 'email' => 'newemail@example.com']);

        $this->assertArrayNotHasKey('otp', $res->json());
        Mail::assertSent(EmailVerificationOtpMail::class, function (EmailVerificationOtpMail $mail) {
            return $mail->hasTo('newemail@example.com') && strlen($mail->otp) === 6;
        });

        // Wrong OTP fails validation
        $this->actingAs($user)
            ->postJson(route('personal-info.email.verify-otp'), [
                'email' => 'newemail@example.com',
                'otp' => '999999',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['otp']);

        // Email changed in request body mismatch fails
        $this->actingAs($user)
            ->postJson(route('personal-info.email.verify-otp'), [
                'email' => 'different@example.com',
                'otp' => '123456',
            ])
            ->assertStatus(422);

        // Matching OTP confirms email and marks email_verified_at
        $this->actingAs($user)
            ->postJson(route('personal-info.email.verify-otp'), [
                'email' => 'newemail@example.com',
                'otp' => '123456',
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'email_verified' => true]);

        $user->refresh();
        $this->assertSame('newemail@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);

        // Verified page reflects verified badge cleanly
        $this->actingAs($user)
            ->get(route('personal-info'))
            ->assertOk()
            ->assertSee('Verified')
            ->assertDontSee('Unverified');

        // Re-sending OTP to already-verified same email is blocked cleanly
        $this->actingAs($user)
            ->postJson(route('personal-info.email.send-otp'), ['email' => 'newemail@example.com'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        // Too many failed attempts clears OTP cleanly
        $this->actingAs($user)
            ->postJson(route('personal-info.email.send-otp'), ['email' => 'second.new@example.com'])
            ->assertOk();
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)
                ->postJson(route('personal-info.email.verify-otp'), ['email' => 'second.new@example.com', 'otp' => '000000'])
                ->assertStatus(422);
        }
        $this->actingAs($user)
            ->postJson(route('personal-info.email.verify-otp'), ['email' => 'second.new@example.com', 'otp' => '123456'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['otp']);
    }

    public function test_google_signup_and_link_automatically_mark_email_verified(): void
    {
        Mail::fake();
        Setting::set('google_login_enabled', '1', 'auth');

        $social = new SocialiteUser();
        $social->id = 'g-verify-101';
        $social->name = 'Priya Nair';
        $social->email = 'priya.nair@example.com';

        Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
        Socialite::shouldReceive('setHttpClient')->andReturnSelf();
        Socialite::shouldReceive('user')->andReturn($social);

        $this->get(route('frontend.google.callback'))->assertRedirect();

        $user = User::where('email', 'priya.nair@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
    }
}
