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
            'fractioned' => false,
        ],
        [
            'label' => 'PACK, valid values retained',
            'kind' => 'P',
            'idpag' => '491',
            'dni' => '12345678Z',
            'email' => 'contacte@example.invalid',
            'fractioned' => false,
        ],
        [
            'label' => 'GRUP, installment display variables initialized',
            'kind' => 'G',
            'idpag' => '492',
            'dni' => '87654321X',
            'email' => 'fraccio@example.invalid',
            'fractioned' => true,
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
            'fraccInsc' => $case['fractioned'],
        ] as $name => $value) {
            $class->getProperty($name)->setValue($subject, $value);
        }
        $warningsInCanonicalRenderer = [];
        $previousHandler = set_error_handler(
            static function (int $severity, string $message, string $file) use (
                &$warningsInCanonicalRenderer, $webRoot
            ): bool {
                if (str_starts_with($file, $webRoot . '/')) {
                    $warningsInCanonicalRenderer[] = $message;
                    return true;
                }
                return false;
            }
        );
        try {
            $html = $render->invoke($subject, 1);
        } finally {
            restore_error_handler();
        }
        $assert(
            $warningsInCanonicalRenderer === [],
            $case['label'] . ': no PHP notices in canonical renderer: '
                . implode(', ', $warningsInCanonicalRenderer)
        );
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
        if ($case['fractioned']) {
            $assert(
                str_contains($html, "<input type='hidden' id='frac' name='frac' value='1'>"),
                'installment flag remains enabled for a group marked as installment'
            );
            $assert(
                str_contains($html, "name='import' value='100.00'"),
                'installment keeps the original total price separately from the fraction'
            );
        }
    }
    // The shared input partial is included without an $id variable by the
    // GRUP/PACK form methods; its optional selector must never emit a notice.
    $inputPartial = static function (bool $fractional) use ($webRoot): array {
        if ($fractional) $id = 'fraccionat';
        $warnings = [];
        set_error_handler(
            static function (int $severity, string $message) use (&$warnings): bool {
                $warnings[] = $message;
                return true;
            }
        );
        try {
            include $webRoot . '/templates/vistes/inputText.php';
        } finally {
            restore_error_handler();
        }
        return [$textMaxLenght, $input, $warnings];
    };
    [$defaultLength, $defaultInput, $defaultWarnings] = $inputPartial(false);
    [$fractionLength, $fractionInput, $fractionWarnings] = $inputPartial(true);
    $assert($defaultWarnings === [] && $fractionWarnings === [], 'shared input template emits no undefined selector notices');
    $assert($defaultLength === '' && str_contains($defaultInput, '[ID_INPUT]'), 'default input retains original template');
    $assert($fractionLength === " maxlength='6'" && str_contains($fractionInput, '[ID_INPUT]'), 'explicit fractional input retains max length');

    $source = file_get_contents($webRoot . '/PagamentGrupAutomatic.php');
    if (!is_string($source)) {
        throw new RuntimeException('Unable to read canonical GRUP view source');
    }
    // IDPAG is a persistent integer; do not bind it as a floating SQL parameter.
    $assert(
        substr_count($source, '->bind_param("i", $idPag);') === 3,
        'three single-statement IDPAG queries bind as integer'
    );
    $assert(
        str_contains($source, '$stmtAlumne->bind_param("i", $idPag);'),
        'PACK group summary binds IDPAG as integer'
    );
    $assert(
        str_contains($source, '$stmtInscAlumne->bind_param("i", $idPag);'),
        'PACK member listing binds IDPAG as integer'
    );
    $assert(
        !str_contains($source, '->bind_param("d", $idPag);'),
        'no floating-point IDPAG statement remains'
    );
    echo 'PASS UC016 group payment view: ' . $pass . " assertions, no database/network\n";
} finally {
    if ($originalCwd !== false) {
        chdir($originalCwd);
    }
    foreach ($originalEnv as $name => $value) {
        putenv($value === false ? $name : $name . '=' . $value);
    }
}
