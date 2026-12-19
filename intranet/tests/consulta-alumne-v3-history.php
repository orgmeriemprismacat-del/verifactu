<?php
declare(strict_types=1);

require_once __DIR__.'/../app/IntranetCourseTermsHistory.php';
$cmd=['old_price'=>9000,'old_partial'=>false,'reason'=>'<img> & acord'];
$result=['identity'=>'same','price'=>8000,'partial'=>true];
foreach (['SENT'=>'acceptat pel transport','PENDING'=>'en cua','REVIEW'=>'No el tornis a enviar','NONE'=>'Sense correu'] as $state=>$label) {
    $html=IntranetCourseTermsHistory::item('2026-12-12',$cmd,$result,$state,'same');
    foreach (['90,00 € → 80,00 €','Canvi a fraccionat','&lt;img&gt; &amp; acord',$label] as $expected) {
        if (!str_contains($html,$expected)) throw new RuntimeException($expected);
    }
    if (str_contains($html,'<img>') || IntranetCourseTermsHistory::item('',$cmd,$result,$state,'other')!=='') {
        throw new RuntimeException('Scope or escaping');
    }
}
$onlyMail=['old_price'=>8000,'old_partial'=>true]+$cmd;
if (str_contains(IntranetCourseTermsHistory::item('',$onlyMail,$result,'SENT','same'),'Motiu')) {
    throw new RuntimeException('Mail alone is not a price change');
}
$reminder=['reminder'=>true,'send'=>true]+$onlyMail;
$html=IntranetCourseTermsHistory::item('2026-12-19',$reminder,$result,'SENT','same','Gestor <script>');
if (!str_contains($html,'Recordatori de pagament') || !str_contains($html,'Gestor &lt;script&gt;')
    || str_contains($html,'Motiu') || str_contains($html,'<script>')) {
    throw new RuntimeException('Reminder and actor projection');
}
echo "Terms history OK\n";

