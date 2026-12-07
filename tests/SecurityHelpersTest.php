<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../lib/dalfred.lib.php';

use Dalfred\Service\GeneratedFilesService;
use PHPUnit\Framework\TestCase;

final class SecurityHelpersTest extends TestCase
{
    public function testAPlainLogoIsAccepted(): void
    {
        $svg = '<?xml version="1.0" encoding="UTF-8"?><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">'
            . '<defs><linearGradient id="g"><stop offset="0" stop-color="#f00"/></linearGradient></defs>'
            . '<title>Logo</title><g fill="url(#g)"><path d="M0 0h10v10z"/><circle cx="5" cy="5" r="2" style="fill:#fff"/></g></svg>';
        $this->assertTrue(dalfred_svg_is_passive($svg));
    }

    /**
     * @dataProvider activeSvgProvider
     */
    public function testAnSvgThatCanRunCodeOrLoadSomethingIsRefused(string $svg): void
    {
        $this->assertFalse(dalfred_svg_is_passive($svg));
    }

    public static function activeSvgProvider(): array
    {
        $wrap = static fn (string $inner, string $attrs = ''): array => ['<svg xmlns="http://www.w3.org/2000/svg"' . $attrs . '>' . $inner . '</svg>'];

        return [
            'script element' => $wrap('<script>alert(1)</script>'),
            'event handler on the root' => $wrap('', ' onload="alert(1)"'),
            'event handler, no space before' => $wrap('<rect width="1" height="1"/onclick=alert(1)>'),
            'event handler, upper case and newline' => $wrap("<rect\nONMOUSEOVER = 'x()'/>"),
            'javascript link' => $wrap('<a href="javascript:alert(1)"><text>x</text></a>'),
            'javascript link, entity-encoded' => $wrap('<a href="java&#115;cript:alert(1)"><text>x</text></a>'),
            'xlink javascript' => $wrap('<a xlink:href="javascript:alert(1)"><text>x</text></a>'),
            'foreignObject' => $wrap('<foreignObject><body xmlns="http://www.w3.org/1999/xhtml"><iframe src="x"/></body></foreignObject>'),
            'animation setting an attribute' => $wrap('<a><set attributeName="href" to="javascript:alert(1)"/></a>'),
            'external image' => $wrap('<image href="https://example.org/t.png"/>'),
            'external use' => $wrap('<use href="https://example.org/x.svg#a"/>'),
            'external url() in a style' => $wrap('<rect style="fill:url(https://example.org/x)"/>'),
            'style element' => $wrap('<style>@import url(https://example.org/x.css);</style>'),
            'entity declaration' => ['<!DOCTYPE svg [<!ENTITY x "on">]><svg xmlns="http://www.w3.org/2000/svg"/>'],
            'not an svg' => ['<html><body>hello</body></html>'],
            'empty' => [''],
        ];
    }

    public function testGeneratedFilesAreCappedPerUser(): void
    {
        $root = sys_get_temp_dir() . '/dalfred-quota-' . bin2hex(random_bytes(4));
        mkdir($root);
        try {
            $svc = new GeneratedFilesService($root, 1000, '', 2, 0);
            $svc->create(7, 'a', 'txt', 'x');
            $svc->create(7, 'b', 'txt', 'x');
            try {
                $svc->create(7, 'c', 'txt', 'x');
                $this->fail('a third file must be refused');
            } catch (\RuntimeException $e) {
                $this->assertSame('QuotaExceeded', $e->getMessage());
            }
            // Another user has their own quota.
            $this->assertSame('a.txt', $svc->create(8, 'a', 'txt', 'x')['filename']);

            $bySize = new GeneratedFilesService($root, 1000, '', 0, 10);
            $bySize->create(9, 'a', 'txt', '12345678');
            try {
                $bySize->create(9, 'b', 'txt', '123');
                $this->fail('the total size must be capped');
            } catch (\RuntimeException $e) {
                $this->assertSame('QuotaExceeded', $e->getMessage());
            }
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
