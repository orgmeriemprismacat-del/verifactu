<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/web/checkout-support/PayPackEditionSummary.php';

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
        $html = $summary->mostrarEdicioPagamentPack();
        Assert::same(true, str_contains($html, 'https://www.prisma.cat/cursos/educacio-inclusiva'));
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

    public function testLegacyPackNoLongerBuildsInfoOrEdicioPack(): void
    {
        $root = dirname(__DIR__, 3);
        $body = (string) file_get_contents($root . '/sif/checkout-legacy/PagamentGrupAutomatic.php');
        Assert::same(true, str_contains($body, 'new PayPackEditionSummary('));
        Assert::same(true, str_contains($body, 'c.NOM_CURS, a.URL'));
        Assert::same(true, str_contains($body, "INNER JOIN amigable AS a ON a.ID = i.ID_AMIGABLE"));
        Assert::same(true, str_contains($body, 'PACK_COURSE_METADATA_AMBIGUOUS'));
        Assert::same(true, str_contains($body, '$stmtInfoCurs->store_result();'));
        Assert::same(true, str_contains($body, '$stmtInfoCurs->free_result();'));
        Assert::same(false, str_contains($body, "require_once 'EdicioPack.php'"));
        Assert::same(false, str_contains($body, '->setInfo()'));
        Assert::same(false, is_file($root . '/web/checkout-support/EdicioPack.php'));
        Assert::same(true, is_file($root . '/web/legacy-content/EdicioPack.php'));
    }
}
