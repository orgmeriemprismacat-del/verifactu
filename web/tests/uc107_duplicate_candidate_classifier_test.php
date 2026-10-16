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
$b = Uc107DuplicateCandidateClassifier::classify($base, [$base, $base]);
$check($b['status'] === 'REVIEW_REQUIRED' && $b['candidate_count'] === 2, 'same key candidates');
$c = Uc107DuplicateCandidateClassifier::classify($base, [array_replace($base, ['mes' => '11'])]);
$check($c['status'] === 'NO_MATCH_OBSERVED', 'other edition not duplicate');
$d = Uc107DuplicateCandidateClassifier::classify($base, [array_replace($base, ['dni' => 'XYZ', 'email' => 'shared@example.test'])]);
$check($d['candidate_count'] === 0, 'shared email not identity');
$e = Uc107DuplicateCandidateClassifier::classify($base, [array_replace($base, ['idpag' => '99'])]);
$check($e['status'] === 'REVIEW_REQUIRED', 'IDPAG does not affect candidate match');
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
