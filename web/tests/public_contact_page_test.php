<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicContactPage.php';
function checkContact(bool $ok, string $name): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $name\n"); exit(1); }
}
$row = ['ADRECA'=>'Carrer <prova> 4', 'CP'=>'8001', 'POBLE'=>'Barcelona',
    'FIX'=>'93 123 45 67', 'MBL'=>'', 'EMAIL'=>'hola@example.org',
    'HORARI'=>'Dl a Dv', 'HESTIU'=>'juliol <script>'];
$html = PublicContactPage::renderContent($row);
checkContact(str_contains($html, 'Carrer &lt;prova&gt; 4'), 'address escaped');
checkContact(str_contains($html, '08001 Barcelona'), 'padded postcode');
checkContact(str_contains($html, 'mailto:hola@example.org'), 'email correctly linked');
checkContact(!str_contains($html, '<script') && !str_contains($html, 'gtag'), 'no active trackers');
checkContact(!str_contains($html, '<form') && !str_contains($html, 'https://'), 'no unsafe forms or resources');
foreach ([
    ['EMAIL'=>'x" onclick="bad()'], ['FIX'=>'<img src=x>'], ['ADRECA'=>''],
    ['CP'=>'999999'], ['HORARI'=>'']
] as $patch) {
    try {
        PublicContactPage::renderContent(array_replace($row, $patch));
        checkContact(false, 'invalid row rejected');
    } catch (RuntimeException $error) {
        checkContact($error->getMessage() === 'WEB_CONTACT_INVALID_ROW', 'explicit failure');
    }
}
echo "Public contact pure renderer PASS (no DB/network)\n";
