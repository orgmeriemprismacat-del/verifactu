<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicContactPage.php';

function checkContact(bool $ok, string $name): void
{
    if (!$ok) { fwrite(STDERR, "FAIL: $name\n"); exit(1); }
}
$row = ['ADRECA' => 'Carrer <prova> 4', 'CP' => '8001', 'POBLE' => 'Barcelona',
    'FIX' => '93 123 45 67', 'MBL' => '678 12 36 87', 'EMAIL' => 'hola@example.org',
    'HORARI' => 'Dl a Dv', 'HESTIU' => 'juliol <script>'];

$disabled = PublicContactPage::renderContent($row);
checkContact(str_contains($disabled, 'Carrer &lt;prova&gt; 4'), 'address escaped');
checkContact(str_contains($disabled, '08001 Barcelona'), 'padded postcode');
checkContact(str_contains($disabled, 'mailto:hola@example.org'), 'email correctly linked');
checkContact(str_contains($disabled, '<header class="prisma-site-header">'), 'PrisMa navigation restored');
checkContact(str_contains($disabled, '/img/logo-prisma-light.png'), 'local PrisMa logo');
checkContact(str_contains($disabled, '<footer class="prisma-footer contact-site-footer">'), 'footer restored');
checkContact(str_contains($disabled, '/css1619773569/contacte.min.css'), 'original contact stylesheet');
checkContact(str_contains($disabled, '/css1619773569/header.min.css'), 'original header stylesheet');
checkContact(str_contains($disabled, '/css1619773569/header_mbl.min.css'), 'mobile header stylesheet');
checkContact(str_contains($disabled, '/css1619773569/footer.min.css'), 'original footer stylesheet');
checkContact(str_contains($disabled, '<form id="contacte-form"'), 'contact form visible even when not yet activated');
checkContact(str_contains($disabled, 'action="/contacte" method="post"'), 'POST to same origin');
checkContact(str_contains($disabled, 'aria-disabled="true"'), 'submit button disabled until independent form activation');
checkContact(str_contains($disabled, 'pendent d’activació'), 'clear pending status');
checkContact(str_contains($disabled, 'name="comprovaSpam"'), 'honeypot included');
checkContact(!str_contains($disabled, '<script') && !str_contains($disabled, 'gtag'), 'no active trackers or injected script');
checkContact(!str_contains($disabled, 'mostrarContacte.min.js')
    && !str_contains($disabled, 'ajax/enviarConsulta.php')
    && !str_contains($disabled, 'www.prisma.cat'), 'no production code or legacy GET email endpoint');
checkContact(str_contains($disabled, 'juliol &lt;script&gt;'), 'summer hours escaped');

$token = str_repeat('a', 64);
$active = PublicContactPage::renderContent($row, true, $token,
    'Missatge de prova confirmat.');
checkContact(str_contains($active, 'name="csrf_token" value="' . $token . '"'), 'CSRF input');
checkContact(!str_contains($active, 'aria-disabled="true"'), 'enabled submit');
checkContact(str_contains($active, 'role="status"') && str_contains($active, 'Missatge de prova'),
    'visible feedback');
try {
    PublicContactPage::renderContent($row, true, '');
    checkContact(false, 'missing CSRF token must fail');
} catch (RuntimeException $error) {
    checkContact($error->getMessage() === 'WEB_CONTACT_CSRF_NOT_AVAILABLE',
        'missing CSRF fail-closed');
}

foreach ([
    ['EMAIL' => 'x" onclick="bad()'], ['FIX' => '<img src=x>'],
    ['ADRECA' => ''], ['CP' => '999999'], ['HORARI' => '']
] as $patch) {
    try {
        PublicContactPage::renderContent(array_replace($row, $patch));
        checkContact(false, 'invalid row rejected');
    } catch (RuntimeException $error) {
        checkContact($error->getMessage() === 'WEB_CONTACT_INVALID_ROW', 'explicit failure');
    }
}
echo "Public contact PrisMa branded renderer PASS (no DB/network)\n";
