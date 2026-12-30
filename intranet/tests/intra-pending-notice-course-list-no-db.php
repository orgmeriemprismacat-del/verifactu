<?php
declare(strict_types=1);
// Pure input / fixed-query-contract checks. Does not open WEB, SIF, or SMTP.
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeCourseReader.php';

$valid = ['action'=>'list','curs'=>'ABC_123','any'=>2026,'mes'=>'11','after'=>0];
$check = static function (array $input, bool $expectedValid, string $label) use ($valid): void {
    try {
        $actual = IntranetPendingNoticeCourseReader::filter($input);
        if (!$expectedValid || $actual['curs'] !== $input['curs']
            || $actual['any'] !== (int) $input['any']
            || $actual['after'] !== (int) $input['after']) {
            throw new RuntimeException('NOTICE_TEST_UNEXPECTED_ACCEPTANCE');
        }
    } catch (RuntimeException $error) {
        if ($expectedValid || (int) $error->getCode() !== 422) {
            fwrite(STDERR, 'FAIL: ' . $label . ' => ' . $error->getMessage() . PHP_EOL);
            exit(1);
        }
    }
    echo 'PASS: ' . $label . PHP_EOL;
};
$check($valid, true, 'exact filter');
$check(['after'=>0,'mes'=>'','curs'=>'ABC_123','action'=>'list','any'=>'2026'], true, 'key order independent and optional month');
$check(array_replace($valid, ['mes'=>'Novembre']), true, 'named edition month');
$check(array_replace($valid, ['after'=>'123']), true, 'keyset after cursor');
$check(array_replace($valid, ['curs'=>'X']), true, 'short course code');
$check(array_replace($valid, ['curs'=>'ABC; DROP']), false, 'SQL injection in course code');
$check(array_replace($valid, ['curs'=>'']), false, 'blank course code');
$check(array_replace($valid, ['curs'=>'/packs']), false, 'slash not admitted');
$check(array_replace($valid, ['mes'=>'11; DROP']), false, 'SQL injection in month');
$check(array_replace($valid, ['any'=>'2026 OR 1=1']), false, 'invalid year');
$check(array_replace($valid, ['any'=>'1999']), false, 'unsupported year');
$check(array_replace($valid, ['after'=>-1]), false, 'negative cursor');
$check(array_replace($valid, ['after'=>'0001']), false, 'noncanonical cursor');
$check(array_replace($valid, ['after'=>2147483648]), false, 'cursor overflow');
$check(array_replace($valid, ['action'=>'send']), false, 'mail sending action not accepted');
$check($valid + ['email'=>'person@example.org'], false, 'additional input denied');

$code = file_get_contents(dirname(__DIR__) . '/app/IntranetPendingNoticeCourseReader.php');
$gateway = file_get_contents(dirname(__DIR__) . '/app/ajax/avisos-cursos-pendents-llistat.php');
if (!is_string($code) || !str_contains($code, 'LIMIT 31')
    || !str_contains($code, "ORDER BY COALESCE(i.COGNOMS,'') ASC, COALESCE(i.NOM,'') ASC, i.ID ASC")
    || !str_contains($code, 'INNER JOIN curs c')
    || !str_contains($code, "c.ESTAT='P'")
    || !str_contains($code, "INSC CURS")
    || !str_contains($code, 'correu_pendent_inici')
    || !str_contains($code, 'pendingEditions(?array $after = null)')
    || !str_contains($code, "bind_param('sisssssi'")
    || !str_contains($code, "bind_param('sissssssi'")
    || !str_contains($code, 'IntranetNoticeEconomicPolicy::assess')
    || !is_string($gateway) || !str_contains($gateway, 'IntranetPendingNoticeAccess::assertPost')) {
    fwrite(STDERR, 'FAIL: static query/authorization boundary' . PHP_EOL);
    exit(1);
}
echo 'PASS: bounded SELECT-only input and authorization contract' . PHP_EOL;

$cursor = ['any'=>'2026','mes'=>'11','curs'=>'ABC_123'];
foreach ([['action'=>'editions'], ['action'=>'editions','after'=>null],
    ['after'=>$cursor,'action'=>'editions']] as $input) {
    if (IntranetPendingNoticeCourseReader::editionFilter($input) !== ($input['after'] ?? null)) {
        throw new RuntimeException('FAIL: edition cursor acceptance');
    }
}
foreach ([
    ['action'=>'editions','after'=>-1],
    ['action'=>'editions','after'=>['any'=>'2026']],
    ['action'=>'editions','after'=>array_replace($cursor,['curs'=>str_repeat('x',129)])],
    ['action'=>'editions','after'=>array_replace($cursor,['mes'=>"bad\nvalue"])],
    ['action'=>'editions','extra'=>true],
] as $input) {
    try {
        IntranetPendingNoticeCourseReader::editionFilter($input);
        throw new RuntimeException('FAIL: invalid edition cursor accepted');
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 422) throw $error;
    }
}
foreach ([0,1,59,60,61] as $count) {
    $rows = [];
    for ($i=1; $i<=$count; $i++) {
        $rows[] = ['curs'=>'ABC'.str_pad((string)$i,3,'0',STR_PAD_LEFT),
            'any'=>'2026','mes'=>'11','title'=>'Curs','datai'=>''];
    }
    $result = IntranetPendingNoticeCourseReader::editionPage($rows);
    if (count($result['editions']) !== min(60,$count)
        || $result['has_more'] !== ($count > 60)
        || $result['next_after'] !== ($count > 60 ? ['any'=>'2026','mes'=>'11','curs'=>'ABC060'] : null)
        || $result['email_sent'] !== false || $result['mutation_performed'] !== false) {
        throw new RuntimeException('FAIL: edition page ' . $count);
    }
    echo 'PASS: edition page ' . $count . PHP_EOL;
}
if (!str_contains($code, 'LIMIT 61')
    || !str_contains($code, "bind_param('ssssss'")
    || !str_contains($code, "COALESCE(`ANY`, '') ASC, COALESCE(MES, '') ASC")
    || str_contains($code, 'AND EXISTS (SELECT 1 FROM inscripcions i WHERE i.CURS=curs.CURS')
    || str_contains($code, 'NOTICE_EDITION_LIMIT_REQUIRES_PAGINATION')
    || !str_contains($gateway, 'IntranetPendingNoticeCourseReader::editionFilter')) {
    throw new RuntimeException('FAIL: edition keyset query contract');
}
echo 'PASS: edition cursor validation and read-only pagination contract' . PHP_EOL;
