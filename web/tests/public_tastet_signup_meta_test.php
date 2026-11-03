<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicTastetSignupMeta.php';

function metaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "TASTET META FAIL: " . $message . PHP_EOL);
        exit(1);
    }
}

$tags = PublicTastetSignupMeta::tags('Conflicte & <Mediació> "Escola"');
metaAssert(str_contains($tags, 'Conflicte &amp; &lt;Mediació&gt; &quot;Escola&quot;'),
    'escape database title');
metaAssert(!str_contains($tags, '<Mediació>'), 'never inject title as markup');
metaAssert(str_contains($tags, 'noindex,nofollow,noarchive'), 'staged signup not indexed');
$missing = PublicTastetSignupMeta::tags(null);
metaAssert(str_contains($missing, 'Inscripció gratuïta a un tastet'), 'missing SEO row fallback');
metaAssert(!str_contains($missing, 'WHERE ID'), 'no SQL concatenation in head');
$invalidRoute = PublicTastetSignupMeta::render('/inscripcions/tastets/%3Cscript%3E');
metaAssert($invalidRoute === $missing, 'invalid route avoids DB and outputs safe fallback');
$overlong = PublicTastetSignupMeta::tags(str_repeat('x', 1800));
metaAssert($overlong === $missing, 'unreasonable title is rejected');
echo "Tastet signup metadata safe formatter PASS (no DB/HTTP)\n";
