<?php

namespace Tests\Unit;

use App\Support\Http\BlockedAddressException;
use App\Support\Http\PublicHttp;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class PublicHttpTest extends TestCase
{
    private function http(): PublicHttp
    {
        return new PublicHttp(new FakeDnsResolver([
            'public.example. 300 IN A 93.184.215.14',
            'internal.example. 300 IN A 192.168.1.10',
            'mixed.example. 300 IN A 93.184.215.14',
            'mixed.example. 300 IN AAAA ::1',
        ]));
    }

    public static function blocked(): array
    {
        return [
            ['http://127.0.0.1/'], ['http://[::1]/'], ['http://[::ffff:10.0.0.1]/'], ['http://169.254.169.254/latest/'],
            ['http://100.64.0.1/'], ['http://2130706433/'], ['http://0x7f.1/'], ['https://internal.example/'],
            ['https://internal.example./'], ['https://mixed.example/'], ['https://missing.example/'],
            ['https://user@public.example/'], ['ftp://public.example/'], ['file:///etc/passwd'],
        ];
    }

    #[Test]
    #[DataProvider('blocked')]
    public function non_public_targets_are_refused(string $url): void
    {
        Http::fake();
        try {
            $this->http()->get($url);
            $this->fail('Nicht blockiert: '.$url);
        } catch (BlockedAddressException) {
            Http::assertNothingSent();
        }
    }

    #[Test]
    public function connection_is_pinned_to_the_checked_address(): void
    {
        $options = null;
        Http::fake(function ($request, array $o) use (&$options) {
            $options = $o;

            return Http::response('ok');
        });

        $this->assertSame('ok', $this->http()->get('https://public.example/logo.svg')->body());
        $this->assertSame(['public.example:443:93.184.215.14'], $options['curl'][CURLOPT_RESOLVE]);
        $this->assertFalse($options['allow_redirects']);
    }

    #[Test]
    public function follow_checks_every_redirect_target(): void
    {
        Http::fake([
            'https://public.example/a' => Http::response('', 302, ['Location' => '/b']),
            'https://public.example/b' => Http::response('logo'),
            'https://public.example/c' => Http::response('', 302, ['Location' => 'http://internal.example/']),
        ]);

        $this->assertSame('logo', $this->http()->follow('https://public.example/a')->body());
        $this->expectException(BlockedAddressException::class);
        $this->http()->follow('https://public.example/c');
    }
}
