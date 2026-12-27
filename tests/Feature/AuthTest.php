<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Jobs\SendMagicLink;
use App\Mail\MagicLinkMail;
use App\Models\MagicLoginToken;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Auth\MagicLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function login_page_renders_with_passkey_and_magic_link(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Mit Passkey anmelden')
            ->assertSee('Anmeldelink per E-Mail senden')
            ->assertDontSee('Passwort');
    }

    #[Test]
    public function requesting_a_link_sends_mail_only_for_existing_users_with_same_response(): void
    {
        Bus::fake([SendMagicLink::class]);
        Mail::fake();
        User::create(['name' => 'Test User', 'email' => 'user@example.com']);

        foreach (['user@example.com' => 1, 'unknown@example.com' => 0] as $email => $mails) {
            Livewire::test(Login::class)
                ->fillForm(['email' => $email])
                ->call('authenticate')
                ->assertNotified('Prüfe dein Postfach');

            // Versand erst nach der Antwort, damit die Antwortzeit kein Konto verrät
            Bus::assertDispatchedAfterResponse(SendMagicLink::class, fn (SendMagicLink $job) => $job->email === $email);
            Mail::assertNothingSent();
            (new SendMagicLink($email))->handle(app(MagicLink::class));
            Mail::assertSent(MagicLinkMail::class, $mails);
            Mail::fake();
        }
    }

    #[Test]
    public function links_per_address_are_limited(): void
    {
        Bus::fake([SendMagicLink::class]);
        for ($i = 0; $i < MagicLink::MAX_PER_ADDRESS + 3; $i++) {
            app(MagicLink::class)->request('user@example.com');
        }
        Bus::assertDispatchedAfterResponseTimes(SendMagicLink::class, MagicLink::MAX_PER_ADDRESS);

        app(MagicLink::class)->request('other@example.com');
        Bus::assertDispatchedAfterResponseTimes(SendMagicLink::class, MagicLink::MAX_PER_ADDRESS + 1);
    }

    #[Test]
    public function links_per_address_are_limited_per_day(): void
    {
        Bus::fake([SendMagicLink::class]);
        for ($i = 0; $i < 6; $i++) {
            for ($n = 0; $n < MagicLink::MAX_PER_ADDRESS + 2; $n++) {
                app(MagicLink::class)->request('user@example.com');
            }
            $this->travel(MagicLink::MINUTES + 1)->minutes();
        }
        Bus::assertDispatchedAfterResponseTimes(SendMagicLink::class, MagicLink::MAX_PER_ADDRESS_DAY);

        $this->travel(1)->days();
        app(MagicLink::class)->request('user@example.com');
        Bus::assertDispatchedAfterResponseTimes(SendMagicLink::class, MagicLink::MAX_PER_ADDRESS_DAY + 1);
    }

    #[Test]
    public function login_limit_counts_visitors_not_the_cloudflare_edge(): void
    {
        $key = function (string $visitor): string {
            $request = Request::create('/admin/login', server: ['REMOTE_ADDR' => '104.22.83.46', 'HTTP_CF_CONNECTING_IP' => $visitor]);
            $this->app->instance('request', $request);

            return (new \ReflectionMethod(Login::class, 'getRateLimitKey'))->invoke(new Login, 'authenticate');
        };

        $this->assertSame($key('8.8.8.8'), $key('8.8.8.8'));
        $this->assertNotSame($key('8.8.8.8'), $key('9.9.9.9'));
    }

    #[Test]
    public function login_page_blocks_a_visitor_after_five_requests(): void
    {
        Bus::fake([SendMagicLink::class]);
        for ($i = 0; $i < 6; $i++) {
            Livewire::test(Login::class)->fillForm(['email' => "user{$i}@example.com"])->call('authenticate');
        }
        Bus::assertDispatchedAfterResponseTimes(SendMagicLink::class, 5);
    }

    #[Test]
    public function passkey_requests_are_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->get(route('passkey.login-options'))->assertOk();
        }
        $this->get(route('passkey.login-options'))->assertTooManyRequests();
    }

    #[Test]
    public function forwarded_host_and_prefix_do_not_change_links(): void
    {
        Route::get('/__url', fn () => url('/login/magic/x'));

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->withHeaders(['X-Forwarded-Host' => 'evil.example', 'X-Forwarded-Prefix' => '/evil', 'X-Forwarded-Proto' => 'https'])
            ->get('/__url')
            ->assertContent('https://localhost/login/magic/x');
    }

    #[Test]
    public function production_links_always_use_app_url(): void
    {
        config(['app.url' => 'https://tools.example.com']);
        $this->app->detectEnvironment(fn () => 'production');
        (new AppServiceProvider($this->app))->boot();
        Route::get('/__url', fn () => url('/login/magic/x'));

        $this->get('http://evil.example/__url')->assertContent('https://tools.example.com/login/magic/x');
    }

    #[Test]
    public function magic_link_logs_in_exactly_once(): void
    {
        $user = User::create(['name' => 'Test User', 'email' => 'user@example.com']);
        $url = app(MagicLink::class)->createUrl($user);

        // GET verbraucht das Token nicht (Link-Scanner)
        $this->get($url)->assertOk()->assertSee('Jetzt anmelden');
        $this->assertSame(1, MagicLoginToken::count());

        $this->post($url)->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, MagicLoginToken::count());

        auth()->logout();
        $this->post($url)->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    #[Test]
    public function magic_link_expires_after_15_minutes(): void
    {
        $user = User::create(['name' => 'Test User', 'email' => 'user@example.com']);
        $url = app(MagicLink::class)->createUrl($user);

        $this->travel(16)->minutes();

        $this->post($url)->assertForbidden(); // Signatur abgelaufen
        $this->assertGuest();
    }

    #[Test]
    public function tampered_signature_is_rejected(): void
    {
        $user = User::create(['name' => 'Test User', 'email' => 'user@example.com']);
        $url = app(MagicLink::class)->createUrl($user);

        $this->post(preg_replace('/signature=[a-f0-9]+/', 'signature=deadbeef', $url))->assertForbidden();
        $this->assertGuest();
    }

    public static function injectionPayloads(): array
    {
        return [["' OR '1'='1"], ["admin'--"], ['user@example.com\' OR 1=1 --']];
    }

    #[Test]
    #[DataProvider('injectionPayloads')]
    public function sql_injection_payloads_are_rejected_without_db_error(string $payload): void
    {
        Mail::fake();
        User::create(['name' => 'Test User', 'email' => 'user@example.com']);

        Livewire::test(Login::class)
            ->fillForm(['email' => $payload])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        Mail::assertNothingSent();
        $this->assertGuest();
    }

    #[Test]
    public function panel_requires_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    #[Test]
    public function create_user_command_prints_login_link(): void
    {
        $this->artisan('app:user', ['email' => 'neu@example.com'])
            ->expectsOutputToContain('/login/magic/')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'neu@example.com']);
    }

    #[Test]
    public function magic_link_mail_uses_the_name_and_button_colour_of_the_backend(): void
    {
        $mail = new MagicLinkMail('https://example.com/login');

        $mail->assertHasSubject('Dein Anmeldelink für Network-Tools');
        $mail->assertSeeInHtml('bei Network-Tools anzumelden');
        $mail->assertDontSeeInHtml('<img', false);
        app()->setLocale('de');
        (new MagicLinkMail('https://example.com/login'))->assertSeeInHtml('Alle Rechte vorbehalten.');
        $this->assertMatchesRegularExpression('/class="button button-primary"[^>]*background-color: #ffb900/', $mail->render());
    }
}
