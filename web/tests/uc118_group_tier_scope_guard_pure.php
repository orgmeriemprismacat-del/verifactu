<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../app/inc/Uc118GroupTierScopeGuard.php';

$pass = 0;
$failed = [];
$allow = static function (string $name, mixed $course, mixed $edition, mixed $hours = 30)
    use (&$pass, &$failed): void {
    try {
        Uc118GroupTierScopeGuard::assertApplicable($course, $edition, 'CURS1', 'A1', $hours);
        ++$pass;
    } catch (Throwable $error) { $failed[] = $name . ': ' . $error->getMessage(); }
};
$deny = static function (string $name, mixed $course, mixed $edition, mixed $hours = 30)
    use (&$pass, &$failed): void {
    try {
        Uc118GroupTierScopeGuard::assertApplicable($course, $edition, 'CURS1', 'A1', $hours);
        $failed[] = $name . ': accepted wrong commercial scope';
    } catch (DomainException $error) { ++$pass; }
    catch (Throwable $error) { $failed[] = $name . ': ' . get_class($error); }
};
$allow('generic-generic', 'TOTS', 'TOTS');
$allow('exact-course-edition', 'CURS1', 'A1');
$allow('exact-course-any-edition', 'CURS1', 'TOTS');
$allow('any-course-exact-edition', 'TOTS', 'A1');
$allow('hours-edition', '30', 'A1');
$allow('hours-generic', '30', 'TOTS');
$allow('hours-null-but-exact-course', 'CURS1', 'A1', null);
$allow('case-insensitive-legacy-collation', 'curs1', 'a1');
$deny('other-course', 'CURS2', 'A1');
$deny('other-edition', 'CURS1', 'B2');
$deny('other-hours', '31', 'A1');
$deny('hours-unknown', '30', 'A1', null);
$deny('empty-course-scope', '', 'TOTS');
$deny('empty-edition-scope', 'TOTS', '');
$deny('whitespace-course-scope', ' TOTS', 'TOTS');
$deny('whitespace-edition-scope', 'TOTS', 'A1 ');
$deny('array-injected-course', ['TOTS'], 'TOTS');
$deny('array-injected-edition', 'TOTS', ['A1']);
$deny('invalid-hour-float', '30', 'A1', 30.5);
$deny('noncanonical-hour', '30', 'A1', '030');
echo 'UC118 tier scope guard: ' . $pass . ' PASS / ' . count($failed) . ' FAIL' . PHP_EOL;
foreach ($failed as $failure) { echo 'FAIL ' . $failure . PHP_EOL; }
exit($failed ? 1 : 0);
