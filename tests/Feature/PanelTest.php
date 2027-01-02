<?php

namespace Tests\Feature;

use App\Enums\CheckStatus;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Blacklists\Pages\ManageBlacklists;
use App\Filament\Resources\Domains\DomainResource;
use App\Filament\Resources\Domains\Pages\CreateDomain;
use App\Filament\Resources\Domains\Pages\EditDomain;
use App\Filament\Resources\Domains\Pages\ListDomains;
use App\Filament\Resources\Domains\Pages\ViewDomain;
use App\Jobs\CheckDomainJob;
use App\Models\AppSetting;
use App\Models\CheckResult;
use App\Models\CheckRun;
use App\Models\Customer;
use App\Models\Domain;
use App\Models\User;
use App\Services\DomainChecker;
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    private Domain $domain;

    private CheckRun $run;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Test User', 'email' => 'user@example.com']));

        $customer = Customer::create(['name' => 'Kunde A', 'dkim_providers' => ['m365']]);
        $this->domain = Domain::create(['name' => 'example.com', 'customer_id' => $customer->id]);
        $this->run = CheckRun::create([
            'domain_id' => $this->domain->id, 'status' => CheckStatus::Warning, 'started_at' => now(), 'finished_at' => now(),
            'duration_ms' => 1200, 'changes' => [['check' => 'spf', 'kind' => 'worse', 'from' => 'ok', 'to' => 'warning', 'from_summary' => 'gut', 'to_summary' => 'schlecht']],
            'changes_count' => 1,
        ]);
        CheckResult::create([
            'check_run_id' => $this->run->id, 'domain_id' => $this->domain->id, 'check' => 'spf', 'status' => 'warning',
            'summary' => 'Fast am DNS-Lookup-Limit', 'fingerprint' => 'x', 'state' => [],
            'details' => ['messages' => [['status' => 'warning', 'text' => 'Fast am Limit']], 'data' => ['Record' => 'v=spf1 -all']],
        ]);
        $this->domain->update(['last_status' => CheckStatus::Warning, 'last_checked_at' => now()]);
    }

    #[Test]
    public function domain_page_shows_status_and_problem_counts_first(): void
    {
        foreach (['dmarc' => 'error', 'mx' => 'warning'] as $check => $status) {
            CheckResult::create([
                'check_run_id' => $this->run->id, 'domain_id' => $this->domain->id, 'check' => $check, 'status' => $status,
                'summary' => 'Befund', 'fingerprint' => 'x', 'state' => [],
            ]);
        }
        $this->domain->forceFill(['last_status' => CheckStatus::Error])->save();

        Livewire::test(ViewDomain::class, ['record' => $this->domain->id])
            ->assertSeeInOrder(['nt-status-label', 'Fehler', '1 Fehler · 2 Warnungen', 'Kunde A'])
            ->assertActionHasColor('checkNow', 'primary')
            ->assertActionHasColor('edit', 'gray');
    }

    #[Test]
    public function domain_page_without_a_check_shows_no_counts(): void
    {
        $domain = Domain::create(['name' => 'new.example']);

        Livewire::test(ViewDomain::class, ['record' => $domain->id])
            ->assertSee('Noch nicht geprüft')
            ->assertDontSee('0 Fehler');
    }

    #[Test]
    public function domain_list_opens_domains_by_row_and_names_what_can_be_searched(): void
    {
        $list = Livewire::test(ListDomains::class)
            ->assertSee('Domain oder Kunde suchen')
            ->assertActionHasLabel('create', 'Domain hinzufügen')
            ->assertTableActionDoesNotExist('view');

        // Ohne „Anzeigen“ muss der Klick auf die Zeile zur Domain führen
        $this->assertSame(DomainResource::getUrl('view', ['record' => $this->domain]), $list->instance()->getTable()->getRecordUrl($this->domain));

        $list->searchTable('Kunde A')->assertCanSeeTableRecords([$this->domain])
            ->searchTable('gibt-es-nicht')->assertCanNotSeeTableRecords([$this->domain]);
    }

    #[Test]
    public function create_pages_name_what_is_added(): void
    {
        $this->get('/admin/domains/create')->assertSee('Domain hinzufügen')->assertDontSee('Erstellen');
        $this->get('/admin/customers')->assertSee('Kunden hinzufügen');
        $this->get('/admin/customers/create')->assertSee('Kunden hinzufügen')->assertDontSee('Erstellen &');
    }

    #[Test]
    public function all_pages_render(): void
    {
        foreach ([
            '/admin',
            '/admin/domains',
            '/admin/domains/create',
            "/admin/domains/{$this->domain->id}",
            "/admin/domains/{$this->domain->id}/edit",
            '/admin/customers',
            '/admin/customers/create',
            "/admin/customers/{$this->domain->customer_id}/edit",
            '/admin/check-runs',
            "/admin/check-runs/{$this->run->id}",
            '/admin/blacklists',
            '/admin/users',
            '/admin/settings',
            '/admin/passkeys',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    #[Test]
    public function domain_view_shows_results(): void
    {
        $this->get("/admin/domains/{$this->domain->id}")
            ->assertSee('Fast am DNS-Lookup-Limit')
            ->assertSee('v=spf1 -all');
    }

    #[Test]
    public function results_are_sorted_by_severity_and_problems_are_expanded(): void
    {
        foreach ([['mx', 'ok', 'MX in Ordnung'], ['dmarc', 'error', 'Kein DMARC-Record'], ['caa', 'info', 'Kein CAA-Record']] as [$check, $status, $summary]) {
            CheckResult::create([
                'check_run_id' => $this->run->id, 'domain_id' => $this->domain->id, 'check' => $check, 'status' => $status,
                'summary' => $summary, 'fingerprint' => 'x', 'state' => [],
                'details' => ['messages' => [['status' => 'ok', 'text' => "Detail {$check} gut"], ['status' => $status, 'text' => "Detail {$check}"]], 'data' => []],
            ]);
        }

        $html = $this->get("/admin/domains/{$this->domain->id}")
            ->assertSeeInOrder(['Kein DMARC-Record', 'Fast am DNS-Lookup-Limit', 'Kein CAA-Record', 'MX in Ordnung'])
            ->assertSeeInOrder(['Detail dmarc', 'Detail dmarc gut'])
            ->getContent();

        // Nur die Details des OK-Ergebnisses (MX, zuletzt) sind eingeklappt
        $this->assertSame(1, substr_count($html, 'isCollapsed: true'));
        $this->assertGreaterThan(strpos($html, 'MX in Ordnung'), strpos($html, 'isCollapsed: true'));
    }

    #[Test]
    public function creating_a_domain_normalizes_name_and_starts_check(): void
    {
        Queue::fake();

        Livewire::test(CreateDomain::class)
            ->fillForm(['name' => 'Beispiel.DE', 'check_interval_minutes' => 360])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('domains', ['name' => 'beispiel.de']);
        Queue::assertPushed(CheckDomainJob::class);
    }

    #[Test]
    public function invalid_domain_names_are_rejected(): void
    {
        Livewire::test(CreateDomain::class)
            ->fillForm(['name' => 'kein gültiger name', 'check_interval_minutes' => 360])
            ->call('create')
            ->assertHasFormErrors(['name' => 'regex']);
    }

    #[Test]
    public function copied_addresses_become_domain_names(): void
    {
        Queue::fake();

        Livewire::test(CreateDomain::class)
            ->fillForm(['name' => 'https://www.Beispiel.de/kontakt?x=1', 'web_hosts' => ['https://shop.beispiel.de/'], 'check_interval_minutes' => 360])
            ->assertFormSet(['name' => 'Beispiel.de', 'web_hosts' => ['shop.beispiel.de']])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(['shop.beispiel.de'], Domain::firstWhere('name', 'beispiel.de')->web_hosts);

        // Doppelte werden auch in anderer Schreibweise erkannt
        Livewire::test(CreateDomain::class)
            ->fillForm(['name' => 'https://EXAMPLE.com/', 'check_interval_minutes' => 360])
            ->call('create')
            ->assertHasFormErrors(['name' => 'unique']);
    }

    #[Test]
    public function domain_page_waits_for_a_check_and_shows_its_result(): void
    {
        Queue::fake();
        $this->domain->forceFill(['last_checked_at' => now()->subHour()])->save();
        $lock = Cache::lock(UniqueLock::getKey(new CheckDomainJob($this->domain)));

        $page = Livewire::test(ViewDomain::class, ['record' => $this->domain->id])
            ->assertDontSeeHtml('wire:poll.3s')
            ->callAction('checkNow')
            ->assertSeeHtml('wire:poll.3s')
            ->assertActionDisabled('checkNow')
            ->call('refreshCheck')
            ->assertSet('checking', true)
            ->assertNotDispatched(ViewDomain::CHECK_FINISHED);
        Queue::assertPushed(CheckDomainJob::class, 1);

        // Der Worker meldet den Fortschritt
        $page->assertDontSeeHtml('role="progressbar"');
        $this->mock(DomainChecker::class)->shouldReceive('run')->once()->andReturnUsing(function ($domain, $trigger, $onProgress) use ($page) {
            $onProgress(7, 19);
            $page->call('refreshCheck')->assertSee('7 von 19 Prüfungen erledigt')->assertSeeHtml('aria-valuenow="7"');
            Livewire::test(ViewDomain::class, ['record' => $this->domain->id])->assertSee('7 von 19 Prüfungen erledigt');

            return new CheckRun;
        });
        (new CheckDomainJob($this->domain))->handle(app(DomainChecker::class));
        $this->assertNull(CheckDomainJob::progress($this->domain));

        // Neu geöffnet zeigt die Seite die laufende Prüfung auch
        Livewire::test(ViewDomain::class, ['record' => $this->domain->id])->assertSet('checking', true);

        CheckRun::create(['domain_id' => $this->domain->id, 'status' => CheckStatus::Ok, 'started_at' => now(), 'finished_at' => now(), 'duration_ms' => 1]);
        $this->domain->forceFill(['last_status' => CheckStatus::Ok, 'last_checked_at' => now()])->save();
        $lock->forceRelease();

        $page->call('refreshCheck')
            ->assertSet('checking', false)
            ->assertDontSeeHtml('wire:poll.3s')
            ->assertSee('0 Fehler · 0 Warnungen')
            ->assertActionEnabled('checkNow')
            ->assertDispatched(ViewDomain::CHECK_FINISHED)
            ->assertNotified('Prüfung abgeschlossen');
    }

    #[Test]
    public function domain_page_reports_a_check_that_ended_without_a_result(): void
    {
        Queue::fake();
        $this->domain->forceFill(['last_checked_at' => now()->subHour()])->save();

        $page = Livewire::test(ViewDomain::class, ['record' => $this->domain->id])->callAction('checkNow');
        Cache::lock(UniqueLock::getKey(new CheckDomainJob($this->domain)))->forceRelease();

        $page->call('refreshCheck')
            ->assertSet('checking', false)
            ->assertNotified('Prüfung ohne Ergebnis beendet');
    }

    #[Test]
    public function deleting_a_domain_names_the_lost_check_history(): void
    {
        $page = Livewire::test(EditDomain::class, ['record' => $this->domain->id])->mountAction('delete');
        $this->assertSame(
            'example.com und 1 gespeicherte Prüfung werden gelöscht. Das lässt sich nicht rückgängig machen.',
            $page->instance()->getMountedAction()->getModalDescription(),
        );

        $other = Domain::create(['name' => 'other.example']);
        $list = Livewire::test(ListDomains::class)->mountTableBulkAction('delete', [$this->domain, $other]);
        $this->assertSame(
            '2 Domains und 1 gespeicherte Prüfung werden gelöscht. Das lässt sich nicht rückgängig machen.',
            $list->instance()->getMountedAction()->getModalDescription(),
        );
    }

    #[Test]
    public function forms_warn_about_unsaved_changes_and_saving_clears_the_warning(): void
    {
        foreach (["/admin/domains/{$this->domain->id}/edit", '/admin/settings'] as $url) {
            $this->get($url)->assertSee('setUpFilamentUnsavedDataChangesAlert', false);
        }

        $page = Livewire::test(Settings::class);
        $before = $page->get('savedDataHash');
        $page->fillForm(['smtp_host' => 'smtp.example.com', 'mail_from_address' => 'monitor@example.com'])
            ->assertSet('savedDataHash', $before)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNotSame($before, $page->get('savedDataHash'));
    }

    #[Test]
    public function settings_store_smtp_password_encrypted_and_keep_it_when_blank(): void
    {
        Livewire::test(Settings::class)
            ->fillForm(['smtp_host' => 'smtp.example.com', 'smtp_port' => 587, 'smtp_password' => 'geheim', 'mail_from_address' => 'monitor@example.com'])
            ->call('save')
            ->assertHasNoFormErrors();

        $raw = \DB::table('app_settings')->value('smtp_password');
        $this->assertNotSame('geheim', $raw);
        AppSetting::flush();
        $this->assertSame('geheim', AppSetting::current()->smtp_password);

        Livewire::test(Settings::class)
            ->fillForm(['smtp_password' => ''])
            ->call('save');
        AppSetting::flush();
        $this->assertSame('geheim', AppSetting::current()->smtp_password);
    }

    #[Test]
    public function spamhaus_public_zones_cannot_be_added_as_blacklist(): void
    {
        Livewire::test(ManageBlacklists::class)
            ->callAction('create', ['name' => 'Spamhaus', 'zone' => 'zen.spamhaus.org', 'type' => 'ip', 'enabled' => true])
            ->assertHasActionErrors(['zone']);
    }

    #[Test]
    public function overview_shows_registrar_and_dns_provider(): void
    {
        $result = fn (string $check, array $state, array $data = []) => CheckResult::create([
            'check_run_id' => $this->run->id, 'domain_id' => $this->domain->id, 'check' => $check, 'status' => 'ok',
            'summary' => 'ok', 'fingerprint' => 'x', 'state' => $state, 'details' => ['messages' => [], 'data' => $data],
        ]);
        $result('ns', ['ns' => ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com']]);
        $result('domain_expiry', ['rdap' => true], ['Registrar' => 'Cloudflare, Inc.']);

        // automatisch: Registrar laut RDAP, DNS-Verwaltung aus den Nameservern
        $this->get("/admin/domains/{$this->domain->id}")
            ->assertSee('Cloudflare, Inc. (laut RDAP)')
            ->assertSee('Cloudflare (erkannt)');

        // eingetragen hat Vorrang; Abweichung von den Nameservern wird genannt
        $this->domain->update(['registrar' => 'Artfiles', 'dns_provider' => 'Hetzner']);
        $this->get("/admin/domains/{$this->domain->id}")
            ->assertSee('Artfiles')
            ->assertDontSee('(laut RDAP)')
            ->assertSee('Hetzner (laut Nameservern: Cloudflare)');

        $this->domain->update(['dns_provider' => 'cloudflare']);
        $this->assertSame('cloudflare', $this->domain->fresh()->dnsProviderInfo());
    }
}
