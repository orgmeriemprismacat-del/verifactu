<?php
declare(strict_types=1);

/**
 * Real LlistatCursos against empty and in-memory course lists.
 * No MySQL, HTTP, FTP, SMTP or payment requests.
 */
require_once dirname(__DIR__) . '/app/LlistatCursos.php';

$checks = [];
$check = static function (string $name, bool $pass) use (&$checks): void {
    $checks[$name] = $pass;
};

// Covers the actual crash: GET /cursos with random=1 and no courses/packs.
$emptyCourses = new LlistatCursos([]);
$emptyPacks = new LlistatCursos([]);
$emptyCourses->ordenaAleatoriament('ordinador');
$emptyPacks->ordenaAleatoriament('ordinador');
$check('random-zero-courses', $emptyCourses->getList() === []
    && $emptyCourses->obtenirNumeroElements() === 0);
$check('random-zero-packs', $emptyPacks->getList() === []
    && $emptyPacks->obtenirNumeroElements() === 0);
$check('empty-course-access', $emptyCourses->obtenirCurs(0) === null);

// Alternate sort mode must avoid opening a connection on an empty result.
$check('recent-zero-courses', $emptyCourses->ordenaMesVisitats('ordinador') === []
    && $emptyCourses->getList() === []);
$check('recent-zero-packs', $emptyPacks->ordenaMesVisitats('ordinador') === []
    && $emptyPacks->getList() === []);

$emptyCourses->ordenaAlfabeticamentASC('ordinador');
$emptyCourses->ordenaAlfabeticamentDESC('ordinador');
$check('alpha-zero-courses', $emptyCourses->getList() === []);
$check('date-zero-courses', $emptyCourses->ordenaDataCreacio('ordinador') === []);
$check('null-legacy-list-normalized', (new LlistatCursos(null))->getList() === []);

// Check that the randomization still preserves real members exactly once.
$single = new LlistatCursos(['AUDOC']);
$single->ordenaAleatoriament('ordinador');
$check('random-single-course', $single->getList() === ['AUDOC']);

$codes = ['AUDOC', 'CODI2', 'CODI3', 'CODI4'];
$many = new LlistatCursos($codes);
$many->ordenaAleatoriament('ordinador');
$actual = $many->getList();
sort($actual);
sort($codes);
$check('random-multiple-courses-preserve-members', $actual === $codes
    && $many->obtenirNumeroElements() === 4);

$failed = array_keys(array_filter($checks, static fn (bool $pass): bool => !$pass));
echo json_encode(['scope'=>'UC014_WEB_EMPTY_COURSE_LIST_NO_DB',
    'checks'=>$checks, 'passed'=>count($checks)-count($failed),
    'total'=>count($checks), 'failed'=>$failed, 'connectedToDb'=>false],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($failed === [] ? 0 : 1);
