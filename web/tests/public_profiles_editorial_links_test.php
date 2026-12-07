<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicCddCmsLayout.php';

function checkEditorial(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL $message\n");
        exit(1);
    }
}

// Historic FAQ markup can contain HTTP links and old WYSIWYG <font> tags.
// Keep the full original answer, but strip all active or untrusted markup.
$fixture = '<div class="panel-body"><p>Normativa: ' .
    '<font color="#333"><a href="http://dogc.gencat.cat/ca/">' .
    'Resolució ENS/1128/2016</a></font></p>' .
    '<p><a href="https://www.prisma.cat/cursos">cursos de PrisMa</a></p>' .
    '<p>Recordeu que si sou <font face="Arial">alumnes de PrisMa podeu consultar ' .
    'els vostres cursos a la <a href="http://www.prisma.cat/intranet">' .
    'Intranet</a> (heu d&#39;estar identificats al Campus Virtual)</font>.</p>' .
    '<p>Per a qualsevol consulta, escriviu-nos a través del ' .
    '<a href="/contacte">formulari de contacte</a>.</p></div>';
$safe = PublicCddCmsLayout::sanitize($fixture);
checkEditorial(str_contains($safe, 'href="https://dogc.gencat.cat/ca/"'),
    'official historic HTTP resolution is upgraded to HTTPS');
checkEditorial(str_contains($safe, 'href="/cursos"'),
    'first-party HTTPS origin is same-origin');
checkEditorial(str_contains($safe, 'href="/intranet"'),
    'first-party historic HTTP origin is same-origin');
checkEditorial(str_contains($safe, 'href="/contacte"'), 'relative contact link');
checkEditorial(str_contains($safe, 'Recordeu que si sou alumnes de PrisMa'),
    'legacy formatting wrapper cannot eat the second paragraph');
checkEditorial(str_contains($safe, 'Campus Virtual'), 'full paragraph ending is retained');
checkEditorial(str_contains($safe, 'Per a qualsevol consulta'), 'last paragraph');
checkEditorial(substr_count($safe, '<p>') === 4, 'all four paragraphs retained');
checkEditorial(!str_contains($safe, '<font'), 'obsolete font wrapper is unwrapped');
checkEditorial(str_contains($safe, 'rel="noopener noreferrer"'),
    'official external link is protected');

$unsafe = PublicCddCmsLayout::sanitize(
    '<font onclick="bad()"><script>alert(1)</script>Text segur ' .
    '<a href="javascript:alert(1)">No JS</a> ' .
    '<a href="http://evil.example/phish">No HTTP aliè</a> ' .
    '<a href="http://dogc.gencat.cat.evil.example/fake">No host fals</a></font>'
);
checkEditorial(str_contains($unsafe, 'Text segur'), 'safe text in wrapper survives');
checkEditorial(!str_contains($unsafe, '<script') && !str_contains($unsafe, '<font')
    && !str_contains($unsafe, 'onclick=') && !str_contains($unsafe, 'href='),
    'unsafe markup and untrusted links remain blocked');
// The HTTP upgrade must not weaken the existing URL restrictions.
foreach ([
    'http://user@dogc.gencat.cat/ca/',
    'http://@dogc.gencat.cat/ca/',
    'http://dogc.gencat.cat:80/ca/',
    'http://dogc.gencat.cat:0/ca/',
    'https://dogc.gencat.cat:443/ca/',
    '//dogc.gencat.cat/ca/',
] as $blockedUrl) {
    $blockedLink = PublicCddCmsLayout::sanitize(
        '<a href="' . htmlspecialchars($blockedUrl, ENT_QUOTES, 'UTF-8') . '">Text</a>'
    );
    checkEditorial(!str_contains($blockedLink, 'href='), 'reject credentials, ports and protocol-relative URLs');
}
$legacy = PublicCddCmsLayout::sanitize(
    '<center><font><u>Text subratllat</u><iframe src="https://evil.example/"></iframe></font></center>'
);
checkEditorial(str_contains($legacy, '<u>Text subratllat</u>'), 'nested inert wrappers retain safe formatting');
checkEditorial(!str_contains($legacy, '<center') && !str_contains($legacy, '<font')
    && !str_contains($legacy, '<iframe'), 'nested wrappers do not restore active content');
echo "WEB profiles editorial links and full paragraphs PASS\n";
