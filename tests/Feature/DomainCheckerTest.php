<?php

namespace Tests\Feature;

use App\Checks\Check;
use App\Checks\CheckContext;
use App\Checks\CheckOutcome;
use App\Enums\CheckStatus;
use App\Enums\CheckType;
use App\Jobs\CheckDomainJob;
use App\Mail\DomainAlertMail;
use App\Models\AppSetting;
use App\Models\Domain;
use App\Services\CheckRegistry;
use App\Services\DomainChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DomainCheckerTest extends TestCase
{
    use RefreshDatabase;

    /** Steuerbarer Fake-Check: Status und Zustand werden pro Test gesetzt. */
    public static CheckStatus $status = CheckStatus::Ok;

    public static array $state = ['record' => 'a'];

    public static CheckType $type = CheckType::Spf;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        AppSetting::current()->update(['notification_emails' => ['ops@example.com']]);

        $this->app->instance(CheckRegistry::class, new class extends CheckRegistry
        {
            public function all(): array
            {
                return [new class implements Check
                {
                    public function type(): CheckType
                    {
                        return DomainCheckerTest::$type;
                    }

                    public function run(CheckContext $ctx): CheckOutcome
                    {
                        return CheckOutcome::make()->add(DomainCheckerTest::$status, 'Befund '.DomainCheckerTest::$status->value)->state(DomainCheckerTest::$state);
                    }
                }];
            }
        });
    }

    #[Test]
    public function first_run_without_problems_sends_no_mail(): void
    {
        $domain = Domain::create(['name' => 'example.com']);
        $run = app(DomainChecker::class)->run($domain);

        $this->assertSame(CheckStatus::Ok, $run->status);
        $this->assertSame(0, $run->changes_count);
        Mail::assertNothingSent();
    }

    #[Test]
    public function progress_counts_only_the_enabled_checks(): void
    {
        $steps = [];
        $note = function (int $done, int $total) use (&$steps) {
            $steps[] = [$done, $total];
        };

        app(DomainChecker::class)->run(Domain::create(['name' => 'example.com']), onProgress: $note);
        $this->assertSame([[0, 1], [1, 1]], $steps);

        $steps = [];
        app(DomainChecker::class)->run(Domain::create(['name' => 'example.org', 'disabled_checks' => [self::$type->value]]), onProgress: $note);
        $this->assertSame([[0, 0]], $steps);
    }

    #[Test]
    public function status_change_and_config_change_trigger_mail(): void
    {
        $domain = Domain::create(['name' => 'example.com']);
        app(DomainChecker::class)->run($domain);

        self::$status = CheckStatus::Error;
        $run = app(DomainChecker::class)->run($domain->fresh());
        $this->assertSame('worse', $run->changes[0]['kind']);
        $this->assertNotNull($run->notified_at);
        Mail::assertSent(DomainAlertMail::class, fn ($m) => $m->hasTo('ops@example.com'));

        // gleicher Status, gleicher Zustand: keine Mail
        $run = app(DomainChecker::class)->run($domain->fresh());
        $this->assertSame(0, $run->changes_count);
        Mail::assertSent(DomainAlertMail::class, 1);

        // Record geändert bei gleichem Status: Mail
        self::$state = ['record' => 'b'];
        $run = app(DomainChecker::class)->run($domain->fresh());
        $this->assertSame('changed', $run->changes[0]['kind']);
        Mail::assertSent(DomainAlertMail::class, 2);
    }

    #[Test]
    public function unknown_status_does_not_alert(): void
    {
        self::$status = CheckStatus::Ok;
        self::$state = ['record' => 'a'];
        $domain = Domain::create(['name' => 'example.com']);
        app(DomainChecker::class)->run($domain);

        self::$status = CheckStatus::Unknown;
        $run = app(DomainChecker::class)->run($domain->fresh());

        $this->assertSame(0, $run->changes_count);
        Mail::assertNothingSent();
    }

    #[Test]
    public function due_command_dispatches_only_due_domains(): void
    {
        Queue::fake();
        Domain::create(['name' => 'due.example']);
        Domain::create(['name' => 'later.example'])->forceFill(['next_check_at' => now()->addHour()])->save();
        Domain::create(['name' => 'paused.example', 'active' => false]);

        $this->artisan('domains:check-due')->assertSuccessful();

        Queue::assertPushed(CheckDomainJob::class, 1);
        $this->assertNotNull(Domain::where('name', 'due.example')->first()->next_check_at);
    }

    protected function tearDown(): void
    {
        self::$status = CheckStatus::Ok;
        self::$state = ['record' => 'a'];
        self::$type = CheckType::Spf;
        parent::tearDown();
    }

    #[Test]
    public function hints_and_not_applicable_do_not_affect_overall_status_or_alert(): void
    {
        self::$state = ['record' => 'a'];
        $domain = Domain::create(['name' => 'example.com']);

        self::$status = CheckStatus::Info;
        $run = app(DomainChecker::class)->run($domain);
        $this->assertSame(CheckStatus::Ok, $run->status);
        $this->assertSame(CheckStatus::Ok, $domain->fresh()->last_status);

        // Hinweis → nicht relevant: protokolliert, aber still (keine Mail)
        self::$status = CheckStatus::NotApplicable;
        $run = app(DomainChecker::class)->run($domain->fresh());
        $this->assertSame(CheckStatus::Ok, $run->status);
        $this->assertTrue($run->changes[0]['quiet']);
        $this->assertNull($run->notified_at);
        Mail::assertNothingSent();

        self::$status = CheckStatus::Ok;
    }

    #[Test]
    public function certificate_changes_with_same_status_are_only_logged(): void
    {
        self::$type = CheckType::TlsWeb;
        self::$state = ['a.example.com' => ['issuer' => 'R10'], 'www.example.com' => ['issuer' => 'R10']];
        $domain = Domain::create(['name' => 'example.com']);
        app(DomainChecker::class)->run($domain);

        // Ein Host mehr, andere Zwischen-CA: protokolliert, aber keine Mail
        self::$state = ['a.example.com' => ['issuer' => 'R11'], 'www.example.com' => ['issuer' => 'R11'], 'mta-sts.example.com' => ['issuer' => 'R11']];
        $run = app(DomainChecker::class)->run($domain->fresh());
        $this->assertSame('changed', $run->changes[0]['kind']);
        $this->assertTrue($run->changes[0]['quiet']);
        $this->assertNull($run->notified_at);
        Mail::assertNothingSent();

        // Echtes Problem (z. B. Ablauf unter der Warnschwelle) ändert den Status und wird gemailt
        self::$status = CheckStatus::Warning;
        $run = app(DomainChecker::class)->run($domain->fresh());
        $this->assertSame('worse', $run->changes[0]['kind']);
        $this->assertNotNull($run->notified_at);
        Mail::assertSent(DomainAlertMail::class, 1);
    }

    #[Test]
    public function alert_mail_lists_checks_that_were_not_checkable(): void
    {
        $domain = Domain::create(['name' => 'example.com']);
        self::$status = CheckStatus::Unknown;
        $run = app(DomainChecker::class)->run($domain);
        $this->assertSame(CheckStatus::Unknown, $run->status);

        (new DomainAlertMail($domain, $run, []))
            ->assertSeeInHtml('Diesmal nicht prüfbar')
            ->assertSeeInHtml(CheckType::Spf->getLabel())
            ->assertSeeInHtml('Aktuell keine offenen Probleme.');
    }

    #[Test]
    public function alert_mail_shows_foreign_dns_values_as_plain_text(): void
    {
        $domain = Domain::create(['name' => 'example.com']);
        self::$status = CheckStatus::Error;
        $run = app(DomainChecker::class)->run($domain);
        $text = "p=[Klick](https://evil.example/l) ![b](https://evil.example/i.png) <b>x</b> \\[y](https://evil.example/m)\n\n# Titel";
        $run->results->first()->summary = $text;
        $change = ['check' => 'spf', 'kind' => 'worse', 'from' => 'ok', 'to' => 'error', 'from_summary' => $text, 'to_summary' => $text];

        $html = (new DomainAlertMail($domain, $run, [$change]))->render();
        $this->assertStringNotContainsString('href="https://evil', $html);
        $this->assertStringNotContainsString('src="https://evil', $html);
        $this->assertStringNotContainsString('<b>x', $html);
        $this->assertDoesNotMatchRegularExpression('#<h1[^>]*>Titel#', $html);
        $this->assertSame(2, substr_count($html, 'p=[Klick](https://evil.example/l)'));
        $this->assertStringContainsString('/admin/domains/'.$domain->id.'"', $html);
    }
}
