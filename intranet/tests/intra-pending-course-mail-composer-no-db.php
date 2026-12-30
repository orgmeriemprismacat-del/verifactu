<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetPendingCourseMailComposer.php';

$now = new DateTimeImmutable('2026-11-20 12:00:00', new DateTimeZone('Europe/Madrid'));
$base = [
    'ID'=>123,'NOM'=>'Maria','COGNOMS'=>'Vidal',
    'CORREU'=>'maria@example.org','CURS'=>'ABC','ANY'=>2026,'MES'=>'12',
    'NOM_CURS'=>'Acompanyament educatiu','DATAI'=>'2026-12-07',
    'ESTAT'=>'P','INSC CURS'=>'0','correu_pendent_inici'=>0,
];
$checks=0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) { fwrite(STDERR, 'FAIL ' . $message . PHP_EOL); exit(1); }
    echo 'PASS ' . $message . PHP_EOL;
    ++$checks;
};
$mustFail = static function (array $change, string $message) use ($base,$now,$check):void {
    try { IntranetPendingCourseMailComposer::composeIndividual(array_replace($base,$change),$now); }
    catch (RuntimeException $e) { $check(in_array($e->getCode(),[409,422],true),$message); return; }
    $check(false,$message);
};
$r=IntranetPendingCourseMailComposer::composeIndividual($base,$now);
$check($r['email_sent']===false,'no SMTP delivery');
$check($r['id_insc']===123 && $r['recipient']==='maria@example.org','recipient from WEB');
$check($r['opening_date']==='2026-12-03','Monday starts: opening -4 days');
$check(str_contains($r['subject'],'pendent de començar (12/2026)'),'original subject');
$check(str_contains($r['body_html'],'Acompanyament educatiu'),'course title');
$check(str_contains($r['body_text'],'Maria'),'readable plain text');
$check(!str_contains($r['body_html'],'[URL_PAGAMENT]'),'no invented checkout URL');
$check(!str_contains($r['body_html'],'IBAN'),'no payment instructions without URL');
$check(str_contains($r['body_html'],'confirmis si estàs interessat'),'academic response requested');
$tue=IntranetPendingCourseMailComposer::composeIndividual(array_replace($base,
    ['DATAI'=>'2026-12-08']),$now);
$check($tue['opening_date']==='2026-12-04','Tuesday starts: opening -4 days');
$wed=IntranetPendingCourseMailComposer::composeIndividual(array_replace($base,
    ['DATAI'=>'2026-12-09']),$now);
$check($wed['opening_date']==='2026-12-07','Wednesday starts: opening -2 days');
$safe=IntranetPendingCourseMailComposer::composeIndividual(array_replace($base,
    ['NOM'=>'<script>alert(1)</script>','NOM_CURS'=>'<img src=x onerror=alert(1)>']),$now);
$check(!str_contains($safe['body_html'],'<script>')
    && str_contains($safe['body_html'],'&lt;script&gt;'),'student name HTML escaped');
$check(!str_contains($safe['body_html'],'<img')
    && str_contains($safe['body_html'],'&lt;img'),'course title HTML escaped');
$mustFail(['ESTAT'=>'1'],'active course cannot be sent a pending notice');
$mustFail(['INSC CURS'=>'1'],'completed enrollment not eligible');
$mustFail(['correu_pendent_inici'=>1],'already sent not repeated');
$mustFail(['correu_pendent_inici'=>'UNKNOWN'],'unknown notice status held');
$mustFail(['CORREU'=>'bad@example.org' . "\r\n" . 'Bcc:other@example.org'],'mail header injection');
$mustFail(['CORREU'=>'not-an-email'],'invalid recipient');
$mustFail(['NOM_CURS'=>'Hello' . "\r\n" . 'BCC:other@example.org'],'subject header injection');
$mustFail(['DATAI'=>'2026-02-30'],'invalid calendar date');
$past=IntranetPendingCourseMailComposer::composeIndividual(array_replace($base,['DATAI'=>'2026-11-01']),$now);
$check(str_contains($past['body_html'],'teníem previst') && str_contains($past['body_html'],'Tan aviat com tinguem una decisió')
    && !str_contains($past['body_html'],'entre demà') && !str_contains($past['body_html'],'com a màxim el dia'),'past opening eligible without false future promise');
$mustFail(['CURS'=>'ABC0'],'original course-code exclusion');
$mustFail(['ANY'=>'1999'],'year outside course scope');
$mustFail(['MES'=>'13'],'invalid edition month');
$mustFail(['ID'=>-1],'invalid ID');
echo $checks . ' pure composer checks PASS' . PHP_EOL;
