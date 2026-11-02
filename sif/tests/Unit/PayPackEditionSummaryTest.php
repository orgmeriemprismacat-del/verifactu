<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/web/app/checkout-support/PayPackEditionSummary.php';

final class PayPackEditionSummaryTest
{
    public function testOnlyAuthoritativeCourseFieldsAreDisplayed(): void
    {
        $summary = new \PayPackEditionSummary(
            'Curs <de prova> & docents',
            '/cursos/educacio-inclusiva',
            30,
            '2026-10-05',
            '2026-10-27'
        );
        $previousEnvironment = getenv('SIF_ENV');
        try {
            foreach (['development' => 'web-dev.prisma.cat',
                'preproduction' => 'web-pre.prisma.cat', 'production' => 'www.prisma.cat'] as $env => $host) {
                putenv('SIF_ENV=' . $env);
                $html = $summary->mostrarEdicioPagamentPack();
                Assert::same(true, str_contains($html, 'https://' . $host . '/cursos/educacio-inclusiva'));
            }
        } finally {
            putenv($previousEnvironment === false ? 'SIF_ENV' : 'SIF_ENV=' . $previousEnvironment);
        }
        Assert::same(true, str_contains($html, 'Curs &lt;de prova&gt; &amp; docents'));
        Assert::same(false, str_contains($html, 'Curs <de prova>'));
        Assert::same(true, str_contains($html, '5 d\'octubre del 2026'));
        Assert::same(true, str_contains($html, 'rel="noopener noreferrer"'));
    }

    public function testMaliciousOrInvalidCourseAttributesFailClosed(): void
    {
        $cases = [
            ['', '/cursos/un-curs', 30, '2026-10-05', '2026-10-27'],
            ['Curs', 'https://evil.test/checkout', 30, '2026-10-05', '2026-10-27'],
            ['Curs', '//evil.test/', 30, '2026-10-05', '2026-10-27'],
            ['Curs', '/cursos/%2F%2Fevil.test', 30, '2026-10-05', '2026-10-27'],
            ['Curs', '/cursos/../admin', 30, '2026-10-05', '2026-10-27'],
            ['Curs', '/cursos/normal', 0, '2026-10-05', '2026-10-27'],
            ['Curs', '/cursos/normal', 30, '2026-02-30', '2026-10-27'],
            ['Curs', '/cursos/normal', 30, '2026-10-28', '2026-10-27'],
        ];
        foreach ($cases as $args) {
            $threw = false;
            try {
                new \PayPackEditionSummary(...$args);
            } catch (\RuntimeException) {
                $threw = true;
            }
            Assert::same(true, $threw);
        }
    }
}
