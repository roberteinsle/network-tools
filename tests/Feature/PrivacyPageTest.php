<?php

namespace Tests\Feature;

use App\Enums\AiProvider;
use App\Filament\Pages\Settings;
use App\Models\AiModel;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PrivacyPageTest extends TestCase
{
    use RefreshDatabase;

    private const OPERATOR = [
        'operator_name' => 'Muster GmbH',
        'operator_address' => "Musterweg 1\n12345 Musterstadt",
        'operator_email' => 'datenschutz@example.com',
        'operator_hosting' => 'Beispiel-Hoster GmbH',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        AppSetting::flush();
    }

    #[Test]
    public function without_operator_details_there_is_no_page_and_no_link(): void
    {
        AppSetting::current()->update(['operator_name' => 'Muster GmbH']);

        $this->get('/datenschutz')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('/datenschutz');
        $this->get('/admin/login')->assertOk()->assertDontSee('/datenschutz');
    }

    #[Test]
    public function page_is_public_and_linked_everywhere_once_configured(): void
    {
        AppSetting::current()->update([...self::OPERATOR, 'imprint_url' => 'https://example.com/impressum']);

        $this->get('/datenschutz')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Muster GmbH')
            ->assertSee('Musterweg 1<br />', false)
            ->assertSee('datenschutz@example.com')
            ->assertSee('Beispiel-Hoster GmbH')
            ->assertSee('ipinfo.io')
            ->assertSee('OpenStreetMap')
            ->assertSee('ui-avatars.com')
            ->assertSee('nach 2 Stunden')
            ->assertSee('https://example.com/impressum')
            ->assertDontSee('Cloudflare')
            ->assertSee('5. Anmeldung und Backend')
            ->assertDontSee('KI-Anbieter');

        foreach (['/', '/admin/login'] as $url) {
            $this->get($url)->assertOk()->assertSee(route('privacy'))->assertSee('https://example.com/impressum');
        }
        $this->actingAs(User::create(['name' => 'Test User', 'email' => 'user@example.com']))
            ->get(Settings::getUrl())->assertOk()->assertSee(route('privacy'));
    }

    #[Test]
    public function optional_services_appear_only_when_used_and_input_is_escaped(): void
    {
        AiModel::create(['name' => 'Claude', 'provider' => AiProvider::Anthropic, 'model' => 'x', 'api_key' => 'k', 'active' => true]);
        AiModel::create(['name' => 'Aus', 'provider' => AiProvider::OpenRouter, 'model' => 'x', 'api_key' => 'k', 'active' => false]);
        AppSetting::current()->update([...self::OPERATOR, 'operator_address' => '<script>alert(1)</script>', 'uses_cloudflare' => true, 'uses_web_analytics' => true]);

        $this->get('/datenschutz')->assertOk()
            ->assertSee('Cloudflare, Inc.')
            ->assertSee('5. Statistik')
            ->assertSee('static.cloudflareinsights.com')
            ->assertSee('7. Ihre Rechte')
            ->assertSee('KI-Anbieter (Anthropic)')
            ->assertDontSee('OpenRouter')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    #[Test]
    public function settings_require_all_operator_details_together(): void
    {
        $this->actingAs(User::create(['name' => 'Test User', 'email' => 'user@example.com']));

        Livewire::test(Settings::class)
            ->fillForm(['operator_name' => 'Muster GmbH', 'imprint_url' => 'javascript:alert(1)'])
            ->call('save')
            ->assertHasFormErrors(['operator_address', 'operator_email', 'operator_hosting', 'imprint_url']);

        Livewire::test(Settings::class)->fillForm([...self::OPERATOR, 'uses_web_analytics' => true])->call('save')->assertHasNoFormErrors();
        $this->assertTrue(AppSetting::current()->privacyConfigured());
        $this->assertTrue(AppSetting::current()->uses_web_analytics);
    }
}
