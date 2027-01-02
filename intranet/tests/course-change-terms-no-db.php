<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetCourseChangeTerms.php';
$read=IntranetCourseChangeTerms::items(...);
if ($read('')!==[] || $read('<p>Unavailable</p>')!==null || $read(str_repeat('<li>A</li>',51))!==null
    || $read('<li>A</li><li><b>Bad</b></li>')!==null
    || $read('<ol><li>A &amp; B</li><li>&lt;img&gt;</li></ol>')!==['A & B','<img>']) {
    throw new RuntimeException('Invalid payment history');
}
if (is_file(dirname(__DIR__).'/app/IntranetCourseTermsHistory.php')) {
    require_once dirname(__DIR__).'/app/IntranetCourseTermsHistory.php';
    $item=IntranetCourseTermsHistory::item('2026-12-14',
        ['old_price'=>9000,'old_partial'=>false,'reason'=>'A & B'],
        ['identity'=>'test','price'=>8000,'partial'=>true],'NONE','test');
    $items=$read($item);
    if (count($items)!==1 || !str_contains($items[0],'A & B') || !str_contains($items[0],'80,00 €')) {
        throw new RuntimeException('Incompatible #2179 history');
    }
}

// Preserve up to fifty real history items and decoded text for the V9 modal.
if ($read(str_repeat('<li>A</li>',50))!==array_fill(0,50,'A'))
    throw new RuntimeException('Fifty history items must remain readable');
$five=['A','B','C','D','E'];
if ($read('<ol><li>'.implode('</li><li>',$five).'</li></ol>')!==$five)
    throw new RuntimeException('Five history items must retain their order');
foreach (['<li></li>','<li>A</li><li></li>','<li>A</li><li>Incomplete',
    '<li><img src=x></li>'] as $invalid) {
    if ($read($invalid)!==null) throw new RuntimeException('Malformed history accepted');
}
if ($read('<li>Preu: 80,00 &euro; &amp; fraccionat</li>')!==['Preu: 80,00 € & fraccionat'])
    throw new RuntimeException('Economic history text changed');
echo "PASS course-change-terms-no-db\n";
