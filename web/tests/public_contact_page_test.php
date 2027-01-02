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

$html = PublicContactPage::renderContent($row);
checkContact(str_contains($html, 'class="prisma-container container separacio-peu"'), 'original main container');
checkContact(str_contains($html, 'Si tens qualsevol pregunta sobre els cursos o serveis de PrisMa, '
    . 'no dubtis a visitar-nos o a contactar amb nosaltres per telèfon '
    . 'o mitjançant el nostre formulari.'), 'original introduction verbatim');
checkContact(!str_contains($html, 'pots contactar amb nosaltres'), 'invented introduction removed');
checkContact(!str_contains($html, 'Carrer &lt;prova&gt; 4'), 'unrequested street address removed');
checkContact(!str_contains($html, 'mailto:hola@example.org'), 'unrequested email block removed');
checkContact(!str_contains($html, 'L’enviament del formulari'), 'staging banner removed');
checkContact(!str_contains($html, 'Les dades facilitades'), 'invented privacy paragraph removed');
checkContact(str_contains($html, 'class="d-flex flex-column flex-md-row w-100"'), 'original three column layout');
checkContact(str_contains($html, 'class="fas fa-user-clock"'), 'original time icon class');
checkContact(substr_count($html, 'class="fa fa-phone contact-phone-icon"') === 1,
    'phone icon occurs once in the HTML on mobile and desktop');
checkContact(str_contains($html, 'class="contact-phone-call-link" href="tel:+34931234567"'),
    'single phone icon links to fixed number');
checkContact(!str_contains($html, 'contact-phone-mobile-link'),
    'no duplicate responsive phone icon');
checkContact(substr_count($html, 'class="text-white" aria-hidden="true">&times;</span>') === 3,
    'original white close icon in all three contact modals');
checkContact(str_contains($html, 'class="fab fa-whatsapp contact-whatsapp-icon"'), 'original WhatsApp icon');
$mobileOnly = PublicContactPage::renderContent(array_replace($row, ['FIX' => '']));
checkContact(str_contains($mobileOnly, 'class="contact-phone-call-link" href="tel:+34678123687"'),
    'phone icon falls back to mobile when no fixed line is available');
checkContact(substr_count($mobileOnly, 'class="fa fa-phone contact-phone-icon"') === 1,
    'fallback still has exactly one icon');
checkContact(str_contains($html, 'https://wa.me/34678123687'), 'original WhatsApp number href');
checkContact(str_contains($html, '>678 12 36 87</a>'), 'WhatsApp displays phone, not invented text');
checkContact(str_contains($html, 'Fix: 93 123 45 67<br>Mòbil: 678 12 36 87'), 'original desktop phone copy');
checkContact(!str_contains($html, 'Horari d’estiu:'), 'no invented summer prefix');
checkContact(str_contains($html, '<h2 class="titol text-center">Deixa&#39;ns la teva consulta</h2>'),
    'original form title');
checkContact(str_contains($html, 'class="prisma-contact border-radius-2 p-4 mt-4"'),
    'original form box classes');
foreach (['name', 'email', 'telf', 'message', 'form_enviar_dades'] as $field) {
    checkContact(str_contains($html, 'id="' . $field . '"'), 'original field ' . $field);
}
checkContact(str_contains($html, 'action="/contacte"'), 'safe same-origin POST');
checkContact(str_contains($html, 'method="post"'), 'POST without PII in URL');
checkContact(str_contains($html, 'name="comprovaSpam"'), 'legacy honeypot preserved');
checkContact(str_contains($html, 'disabled aria-disabled="true"'), 'form disabled until separately authorized');
checkContact(str_contains($html, '/css1619773569/contacte.min.css'), 'original CSS stylesheet');
checkContact(str_contains($html, 'contacte-recovery.css?ver=20261102d'),
    'updated mobile icon CSS is cache-busted');
checkContact(str_contains($html, '/js1619773569/contacte-form.js'), 'dedicated safe form interaction');
checkContact(str_contains($html, '/js1619773569/contacte-form.js?ver=20261102close1'),
    'original field validation frontend version invalidates old JS cache');
$ajaxMethod = new ReflectionMethod(PublicContactPage::class, 'expectsAjax');
$originalServer = $_SERVER;
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$_SERVER['HTTP_ACCEPT'] = 'application/json';
checkContact($ajaxMethod->invoke(null) === true, 'XHR JSON negotiates modal response');
$_SERVER['HTTP_X_REQUESTED_WITH'] = '';
checkContact($ajaxMethod->invoke(null) === false, 'Native POST retains PRG fallback');
$_SERVER = $originalServer;
checkContact(!str_contains($html, 'https://www.prisma.cat') && !str_contains($html, 'gtag('),
    'no cross-environment resources or unreviewed trackers');
checkContact(!str_contains($html, 'ajax/enviarConsulta.php'), 'unsafe legacy GET mail flow absent');
checkContact(str_contains($html, '<header></header>') && str_contains($html, '<footer class="prisma-footer"></footer>'),
    'canonical header/footer placeholders for shared shell');

$shared = '<div id="top-menu">PrisMa</div>'
    . '<div class="prisma-header"><nav id="navBarPrisma">Navegació</nav></div>';
$decorated = PublicPrismaShell::decorateWithHeader($html, $shared);
checkContact(str_contains($decorated, '<header>' . $shared . '</header>'),
    'canonical shell replaces contact header');
checkContact(str_contains($decorated, '/js1619773569/public-prisma-shell.js'),
    'shared shell behavior included');
checkContact(str_contains($decorated, '<footer class="prisma-footer"'), 'footer fallback included');
checkContact(str_contains($decorated, 'no dubtis a visitar-nos'), 'page body preserved by shell');

$attentionHtml = PublicContactPage::renderContent(array_replace($row,
    ['ATENCIO' => 'Atenció especial <script>alert(1)</script>']));
checkContact(str_contains($attentionHtml, 'class="col-12 horari-atencio text-center"'),
    'original optional service attention block');
checkContact(!str_contains($attentionHtml, '<script>alert(1)</script>'),
    'service attention escapes executable markup');

$season = PublicContactPage::renderContent(array_replace($row, ['ATENCIO' => "<p>Vacances <span class='font-weight-bold'>Nadal</span></p><p><strong>Horari</strong><br>Especial</p><img src=x onerror=alert(1)>"]));
checkContact(str_contains($season, '<p>Vacances <span class="font-weight-bold">Nadal</span></p><p><strong>Horari</strong><br>Especial</p>'), 'original festive notice formatting');
checkContact(!str_contains($season, '<img src=x onerror'), 'notice cannot add active markup');

$token = str_repeat('a', 64);
$active = PublicContactPage::renderContent($row, true, $token, 'Prova correcta');
checkContact(str_contains($active, 'name="csrf_token" value="' . $token . '"'), 'CSRF input');
checkContact(!str_contains($active, 'disabled aria-disabled="true"'), 'submit enabled after gate');
checkContact(str_contains($active, 'data-message="Prova correcta"'), 'flash hidden for modal');
try {
    PublicContactPage::renderContent($row, true, '');
    checkContact(false, 'missing CSRF must fail');
} catch (RuntimeException $error) {
    checkContact($error->getMessage() === 'WEB_CONTACT_CSRF_NOT_AVAILABLE',
        'missing CSRF rejected');
}
foreach ([
    ['EMAIL' => 'x" onclick="bad()'], ['FIX' => '<img src=x>'],
    ['ADRECA' => ''], ['CP' => '999999'], ['HORARI' => '']
] as $patch) {
    try {
        PublicContactPage::renderContent(array_replace($row, $patch));
        checkContact(false, 'invalid DB row rejected');
    } catch (RuntimeException $error) {
        checkContact($error->getMessage() === 'WEB_CONTACT_INVALID_ROW', 'explicit rejection');
    }
}
echo "Public contact original parity renderer PASS (no DB/network)\n";
