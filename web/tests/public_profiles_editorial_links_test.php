<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicCddCmsLayout.php';

function checkEditorial(bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, "FAIL $message\n"); exit(1); }
}

// Real historical CMS markup may use http:// for DOGC and internal links.
$fixture = '<div class="panel-body"><p>Normativa: ' .
    '<a href="http://dogc.gencat.cat/ca/">Resolució ENS/1128/2016</a></p>' .
    '<p><a href="https://www.prisma.cat/cursos">cursos de PrisMa</a></p>' .
    '<p>Recordeu que si sou alumnes de PrisMa podeu consultar els vostres cursos ' .
    'a la <a href="http://www.prisma.cat/intranet">Intranet</a>.</p>' .
    '<p>Per a qualsevol consulta, escriviu-nos a través del ' .
    '<a href="/contacte">formulari de contacte</a>.</p></div>';
$safe = PublicCddCmsLayout::sanitize($fixture);
checkEditorial(str_contains($safe, 'href="http://dogc.gencat.cat/ca/"'), 'legacy external link');
checkEditorial(str_contains($safe, 'href="/cursos"'), 'internal HTTPS origin normalized');
checkEditorial(str_contains($safe, 'href="http://www.prisma.cat/intranet"'), 'legacy internal HTTP link preserved');
checkEditorial(str_contains($safe, 'href="/contacte"'), 'relative contact link');
checkEditorial(str_contains($safe, 'Recordeu que si sou alumnes de PrisMa'), 'penultimate paragraph');
checkEditorial(str_contains($safe, 'Per a qualsevol consulta'), 'last paragraph');
checkEditorial(substr_count($safe, '<p>') === 4, 'all four paragraphs retained');
checkEditorial(str_contains($safe, 'rel="noopener noreferrer"'), 'external link protected');
$unsafe = PublicCddCmsLayout::sanitize('<a href="javascript:alert(1)">Unsafe</a>');
checkEditorial(!str_contains($unsafe, 'href='), 'unsafe link stripped');
echo "WEB profiles editorial links and complete paragraphs PASS\n";
