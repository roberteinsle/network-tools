<?php

namespace Tests\Feature;

use App\Support\Dns\DnsResolver;
use App\Support\Dns\NameserverProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class PublicIpPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(NameserverProbe::class, new class extends NameserverProbe
        {
            public function configured(): DnsResolver
            {
                return new FakeDnsResolver(['8.8.8.8.in-addr.arpa. 300 IN PTR dns.google.', 'dns.google. 300 IN A 8.8.8.8']);
            }
        });

        Http::fake([
            'ipinfo.io/8.8.8.8/json' => Http::response([
                'ip' => '8.8.8.8', 'city' => 'Mountain View', 'region' => 'California', 'country' => 'US',
                'loc' => '37.4056,-122.0775', 'org' => 'AS15169 Google LLC', 'postal' => '94043', 'timezone' => 'America/Los_Angeles',
            ]),
            'rdap.org/ip/8.8.8.8' => Http::response(['name' => 'GOGL', 'cidr0_cidrs' => [['v4prefix' => '8.8.8.0', 'length' => 24]]]),
        ]);
    }

    #[Test]
    public function home_page_shows_the_visitors_own_address_without_login(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.5'])
            ->withHeaders(['X-Forwarded-For' => '104.22.83.46', 'CF-Connecting-IP' => '8.8.8.8', 'Cookie' => 'secret=geheim-456'])
            ->get('/')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Deine öffentliche IP-Adresse')
            ->assertSee('8.8.8.8')
            ->assertSee('Mountain View')
            ->assertSee('AS15169')
            ->assertSee('8.8.8.0/24')
            ->assertSee('dns.google')
            ->assertSee('cf-connecting-ip')
            ->assertDontSee('104.22.83.46')
            ->assertDontSee('10.0.1.5')
            ->assertDontSee('geheim-456')
            ->assertDontSee('x-forwarded-for');
    }

    #[Test]
    public function curl_gets_plain_text_and_json_clients_get_json(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
            ->withHeader('User-Agent', 'curl/8.10.1')
            ->get('/')
            ->assertOk()
            ->assertContent("8.8.8.8\n");

        $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
            ->getJson('/')
            ->assertOk()
            ->assertJsonPath('ip', '8.8.8.8')
            ->assertJsonPath('geo.asn', 'AS15169');
    }

    #[Test]
    public function home_page_is_rate_limited_per_visitor(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->withHeader('User-Agent', 'curl/8.10.1');
        for ($i = 0; $i < 30; $i++) {
            $this->get('/')->assertOk();
        }
        $this->get('/')->assertStatus(429);
    }
}
