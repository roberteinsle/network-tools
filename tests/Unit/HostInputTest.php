<?php

namespace Tests\Unit;

use App\Support\HostInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class HostInputTest extends TestCase
{
    public static function hosts(): array
    {
        return [
            ['https://beispiel.de/', 'beispiel.de'],
            ["\u{00a0} HTTPS://Beispiel.de/pfad?a=b#c \u{200b}", 'Beispiel.de'],
            ['//beispiel.de', 'beispiel.de'],
            ['beispiel.de/kontakt', 'beispiel.de'],
            ['beispiel.de:8443', 'beispiel.de'],
            ['https://name:geheim@beispiel.de:8443/x@y', 'beispiel.de'],
            ['https://müller.de?q=1', 'müller.de'],
            ['_sip._tls.beispiel.de', '_sip._tls.beispiel.de'],
            ['http://192.0.2.10/', '192.0.2.10'],
            ['https://[2001:db8::1]:443/', '2001:db8::1'],
            ['2001:db8::1', '2001:db8::1'],
            ['::1', '::1'],
            // nicht zu deuten: unverändert, die Validierung lehnt es ab
            ['192.0.2.0/24', '192.0.2.0/24'],
            ['info@beispiel.de', 'info@beispiel.de'],
            ['kein name', 'kein name'],
            ['https://', 'https://'],
            ['', ''],
        ];
    }

    #[Test]
    #[DataProvider('hosts')]
    public function host_is_extracted_from_copied_addresses(string $input, string $expected): void
    {
        $this->assertSame($expected, HostInput::host($input));
    }

    #[Test]
    public function www_is_only_dropped_from_copied_web_addresses(): void
    {
        $this->assertSame('beispiel.de', HostInput::domain('https://www.beispiel.de/'));
        $this->assertSame('www.beispiel.de', HostInput::domain('www.beispiel.de'));
        $this->assertSame('www.de', HostInput::domain('https://www.de/'));
        $this->assertSame('', HostInput::domain(null));
    }
}
