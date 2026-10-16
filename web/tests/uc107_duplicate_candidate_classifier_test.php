<?php

declare(strict_types=1);

require_once __DIR__ . '/../inc/Uc107DuplicateCandidateClassifier.php';

$base = ['dni' => 'AB1234', 'curs' => 'TEA', 'any' => '2026', 'mes' => '10'];
$asserts = 0;
$check = static function (bool $value, string $message) use (&$asserts): void {
    ++$asserts;
    if (!$value) {
        throw new RuntimeException($message);
    }
};
$a = Uc107DuplicateCandidateClassifier::classify($base, []);
$check($a['status'] === 'NO_MATCH_OBSERVED', 'empty lookup');
$check($a['enrollment_authorized'] === false && $a['payment_authorized'] === false && $a['invoice_authorized'] === false, 'no authorization');
// Fixtures include the ACTUAL WEB academic status; never infer it
// from unpaid/paid status or absence of a cancellation date.
$active0 = array_replace($base, ['INSC CURS' => '0']);
$active1 = array_replace($base, ['INSC CURS' => '1']);
$b = Uc107DuplicateCandidateClassifier::classify($base, [$active0, $active1]);
$check($b['status'] === 'REVIEW_REQUIRED' && $b['candidate_count'] === 2, 'both original active statuses are duplicate candidates');
$c = Uc107DuplicateCandidateClassifier::classify($base, [array_replace($active0, ['mes' => '11'])]);
$check($c['status'] === 'NO_MATCH_OBSERVED', 'other edition not duplicate');
$d = Uc107DuplicateCandidateClassifier::classify($base, [array_replace($active1, ['dni' => 'XYZ', 'email' => 'shared@example.test'])]);
$check($d['candidate_count'] === 0, 'shared email not identity');
$e = Uc107DuplicateCandidateClassifier::classify($base, [array_replace($active0, ['idpag' => '99'])]);
$check($e['status'] === 'REVIEW_REQUIRED', 'IDPAG does not affect candidate match');
$inactive = [
    array_replace($base, ['INSC CURS' => 'D']),
    array_replace($base, ['INSC CURS' => 'M']),
    array_replace($base, ['INSC CURS' => 'X']),
];
$f = Uc107DuplicateCandidateClassifier::classify($base, $inactive);
$check($f['status'] === 'NO_MATCH_OBSERVED' && $f['candidate_count'] === 0, 'inactive / other states excluded as in original SQL');
$g = Uc107DuplicateCandidateClassifier::classify($base, [$active0, $inactive[0]]);
$check($g['candidate_count'] === 1, 'active row still blocks when old cancelled row coexists');
$h = Uc107DuplicateCandidateClassifier::classify($base, [array_replace($base, ['insc_curs' => '1'])]);
$check($h['candidate_count'] === 1, 'read model alias of the academic status');
try {
    Uc107DuplicateCandidateClassifier::classify($base, [$base]);
    throw new RuntimeException('missing academic status accepted');
} catch (InvalidArgumentException $expected) {
    $check($expected->getMessage() === 'UC107_ROW_STATUS_REQUIRED', 'status required to classify without inventing eligibility');
}
foreach ([['dni' => ''], ['any' => '2O26']] as $bad) {
    try {
        Uc107DuplicateCandidateClassifier::classify(array_replace($base, $bad), []);
        throw new RuntimeException('missing validation');
    } catch (InvalidArgumentException $expected) {
        ++$asserts;
    }
}
try {
    Uc107DuplicateCandidateClassifier::classify($base, [['dni' => 'AB1234']]);
    throw new RuntimeException('incomplete row accepted');
} catch (InvalidArgumentException $expected) {
    ++$asserts;
}
echo "PASS {$asserts} assertions\n";
