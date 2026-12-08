<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class TurnstileTest extends TestCase
{
    private function attemptLogin(array $extra = [])
    {
        return $this->from(route('login'))->post(route('login.store'), [
            'email' => 'turnstile-'.Str::random(10).'@example.test',
            'password' => 'wrong-password',
        ] + $extra);
    }

    public function test_it_is_skipped_when_no_secret_is_configured(): void
    {
        config(['services.turnstile.secret_key' => null]);
        Http::fake();

        $this->attemptLogin()->assertSessionDoesntHaveErrors('cf-turnstile-response');
        Http::assertNothingSent();
    }

    public function test_a_missing_token_is_rejected(): void
    {
        config(['services.turnstile.secret_key' => 'secret']);
        Http::fake();

        $this->attemptLogin()->assertSessionHasErrors('cf-turnstile-response');
        Http::assertNothingSent();
    }

    public function test_a_token_cloudflare_rejects_is_rejected(): void
    {
        config(['services.turnstile.secret_key' => 'secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

        $this->attemptLogin(['cf-turnstile-response' => 'bad'])
            ->assertSessionHasErrors('cf-turnstile-response');
    }

    public function test_a_valid_token_reaches_fortify(): void
    {
        config(['services.turnstile.secret_key' => 'secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

        $this->attemptLogin(['cf-turnstile-response' => 'good'])
            ->assertSessionDoesntHaveErrors('cf-turnstile-response')
            ->assertSessionHasErrors('email');

        Http::assertSent(fn ($request) => $request['secret'] === 'secret' && $request['response'] === 'good');
    }

    public function test_registration_is_protected(): void
    {
        config(['services.turnstile.secret_key' => 'secret']);
        Http::fake();

        $this->from(route('register'))->post(route('register.store'), [])
            ->assertSessionHasErrors('cf-turnstile-response');
    }

    public function test_the_other_public_forms_that_send_email_are_protected(): void
    {
        config(['services.turnstile.secret_key' => 'secret']);
        Http::fake();
        Mail::fake();
        Notification::fake();

        $email = 'turnstile-'.Str::random(10).'@example.test';

        $this->from(route('password.request'))->post(route('password.email'), ['email' => $email])
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->from(route('careers'))->post(route('careers.alerts.subscribe'), [
            'email' => $email, 'website' => '', '_ts' => Crypt::encryptString(time() - 5),
        ])
            ->assertRedirect(route('careers').'#job-alerts')
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->from(route('careers'))->post(route('careers.apply.store', 'any-job'), ['email' => $email])
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertDatabaseMissing('job_alert_subscriptions', ['email' => $email]);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_the_widget_renders_only_when_a_site_key_is_set(): void
    {
        config(['services.turnstile.site_key' => null]);
        $this->get(route('login'))->assertDontSee('cf-turnstile', false);

        config(['services.turnstile.site_key' => 'site-key-123']);
        foreach (['login', 'register', 'password.request', 'careers'] as $page) {
            $this->get(route($page))->assertSee('data-sitekey="site-key-123"', false);
        }
    }
}
