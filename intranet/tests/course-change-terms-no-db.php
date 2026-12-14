<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetCourseChangeTerms.php';
$read=IntranetCourseChangeTerms::items(...);
if ($read('')!==[] || $read('<p>Unavailable</p>')!==null || $read(str_repeat('<li>A</li>',6))!==null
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
