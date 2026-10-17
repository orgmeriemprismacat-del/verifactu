<?php

declare(strict_types=1);

/**
 * UC-016: exercise the canonical GRUP/PACK payment form renderer with a
 * database-free object. No HTTP, SMTP, Redsys, fiscal writes or active flags.
 * Run from the repository root: php web/tests/uc016_group_view_hidden_fields_no_db.php
 */
$webRoot = dirname(__DIR__);
require_once $webRoot . '/Numero.php';
require_once $webRoot . '/Text.php';
require_once $webRoot . '/PagamentGrupAutomatic.php';

$originalCwd = getcwd();
$vars = [
    'SIF_ENV' => 'development',
    'SIF_REDSYS_GROUP_CUTOVER_ENABLED' => '0',
    'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED' => '0',
];
$originalEnv = [];
foreach ($vars as $name => $value) {
    $originalEnv[$name] = getenv($name);
    putenv($name . '=' . $value);
}

$pass = 0;
$assert = static function (bool $ok, string $what) use (&$pass): void {
    if (!$ok) {
        throw new RuntimeException('FAIL UC016 group form: ' . $what);
    }
    $pass++;
};

try {
    if (!chdir($webRoot)) {
        throw new RuntimeException('Cannot enter canonical WEB directory');
    }
    $class = new ReflectionClass(PagamentGrupAutomatic::class);
    $render = $class->getMethod('__mostrarPagamentTargeta');
    $cases = [
        [
            'label' => 'GRUP, untrusted attribute delimiters',
            'kind' => 'G',
            'idpag' => "490' data-evil='true",
            'dni' => 'X" onfocus="alert(1)',
            'email' => "a' onmouseover='alert(2)@example.invalid",
        ],
        [
            'label' => 'PACK, valid values retained',
            'kind' => 'P',
            'idpag' => '491',
            'dni' => '12345678Z',
            'email' => 'contacte@example.invalid',
        ],
    ];
    foreach ($cases as $case) {
        $subject = $class->newInstanceWithoutConstructor();
        foreach ([
            'idpag' => $case['idpag'],
            'tipusInsc' => $case['kind'],
            'dni' => new Text($case['dni']),
            'email' => new Text($case['email']),
            'aPagar' => new Numero('100.00'),
            'pagament' => new Numero('20.00'),
            'fraccInsc' => false,
        ] as $name => $value) {
            $class->getProperty($name)->setValue($subject, $value);
        }
        $html = $render->invoke($subject, 1);
        $escape = static fn (string $value): string => htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
        $fields = [
            'idPag' => "<input type='hidden' id='idPag' name='idPag' value='" . $escape($case['idpag']) . "'>",
            'dniInscrit' => '<input type=\'hidden\' id=\'dniInscrit\' name=\'dniInscrit\' value="'
                . $escape($case['dni']) . '">',
            'email' => "<input type='hidden' id='email' name='email' value='" . $escape($case['email']) . "'>",
        ];
        foreach ($fields as $field => $expected) {
            $assert(substr_count($html, $expected) === 1, $case['label'] . ': encoded ' . $field);
        }
        $assert(
            str_contains($html, "action='https://pay-dev.prisma.cat/efectPagGrupsAuto/'"),
            $case['label'] . ': same-environment checkout action'
        );
        $assert(!str_contains($html, "' data-evil='"), $case['label'] . ': no raw IDPAG injection');
        $assert(!str_contains($html, '" onfocus="'), $case['label'] . ': no raw DNI injection');
        $assert(!str_contains($html, "' onmouseover='"), $case['label'] . ': no raw email injection');
    }
    echo 'PASS UC016 group payment view: ' . $pass . " assertions, no database/network\n";
} finally {
    if ($originalCwd !== false) {
        chdir($originalCwd);
    }
    foreach ($originalEnv as $name => $value) {
        putenv($value === false ? $name : $name . '=' . $value);
    }
}
