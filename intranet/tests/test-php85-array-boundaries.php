<?php
declare(strict_types=1);
// No database, no network, no real credentials. All requests use an injected response.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/Date.php';
require_once dirname(__DIR__) . '/app/Text.php';
require_once dirname(__DIR__) . '/app/RefundRegistrationClient.php';
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
$env = [
    'SIF_ENV' => 'development',
    'SIF_INTERNAL_REFUND_REGISTRATION_API_URL' => 'https://pay-dev.prisma.cat/api/payments/refund-registration.php',
    'SIF_INTERNAL_REFUND_REGISTRATION_SIGNED_PATH' => '/api/payments/refund-registration.php',
    'SIF_INTERNAL_API_KEY_ID' => 'php85-synthetic',
    'SIF_INTERNAL_API_SECRET' => str_repeat('synthetic-only-', 4),
];
$previous = [];
try {
    foreach ($env as $key => $value) {
        $previous[$key] = getenv($key);
        if (!putenv($key . '=' . $value)) throw new RuntimeException('Synthetic environment unavailable');
    }
    foreach ([
        '11/12/2026' => '2026-12-11',
        '11/12/2026 13:12' => '2026-12-11 13:12:00',
        '11/12/2026 13:12:45' => '2026-12-11 13:12:45',
        '01/02/2026 00:00' => '2026-02-01 00:00:00',
    ] as $input => $expected) {
        $check((new Date($input))->getDataFomatYYYYMMDD_HHMMSS() === $expected, 'date format ' . $input);
    }
    $previousTimezone = date_default_timezone_get();
    try {
        date_default_timezone_set('UTC');
        foreach ([Date::class => 7000, Text::class => 5000] as $class => $errorCode) {
            foreach ([
                '2026-12-13' => 'Diumenge',
                '2026-12-14' => 'Dilluns',
                '2026-12-15' => 'Dimarts',
                '2026-12-16' => 'Dimecres',
                '2026-12-17' => 'Dijous',
                '2026-12-18' => 'Divendres',
                '2026-12-19' => 'Dissabte',
                '2026-12-13 12:30:45' => 'Diumenge',
                '1970-01-01 00:00:00 UTC' => 'Dijous',
            ] as $input => $expected) {
                $check((new $class($input))->getDiaSetmana() === $expected, $class . ' weekday ' . $input);
            }
            foreach (['not-a-date', ['2026-12-13']] as $bad) {
                try {
                    (new $class($bad))->getDiaSetmana();
                    throw new LogicException('Invalid weekday input accepted');
                } catch (Exception $error) {
                    $check(get_class($error) === Exception::class && $error->getCode() === $errorCode,
                        $class . ' controlled invalid weekday');
                }
            }
        }
    } finally {
        date_default_timezone_set($previousTimezone);
    }
    // Simulate incomplete historical object state without changing the constructor contract.
    $dateField = new ReflectionProperty(Date::class, 'date');
    $dateMethods = ['getDiaSetmana', 'getNomMes', 'getNomMesArticle', 'getDataLlarga',
        'getDataFomatDDMMYYYY', 'getDataFomatDDMMYYYY_HHMMSS', 'getDataFomatYYYYMMDD_HHMMSS',
        'getAny', 'getMes', 'getDia', 'getArticlel', 'getPronomDel', 'getPronomEl', 'getPronomAl'];
    foreach ([null, false, 42, [], '  '] as $invalid) {
        $date = new Date('2026-12-16');
        $dateField->setValue($date, $invalid);
        foreach (array_merge($dateMethods, ['addDays', 'addMonths']) as $method) {
            try {
                $date->$method(...(in_array($method, ['addDays', 'addMonths'], true) ? [1] : []));
                throw new LogicException('Invalid date state accepted: ' . $method);
            } catch (Exception $error) {
                $check(get_class($error) === Exception::class && $error->getCode() === 7000,
                    'controlled invalid date state ' . $method);
            }
        }
    }
    $date = new Date('2024-02-29 12:34:56');
    $check($date->getNomMes() === 'febrer', 'month name');
    $check($date->getDataLlarga() === '29 de febrer del 2024', 'long date');
    $check($date->getDataFomatDDMMYYYY_HHMMSS() === '29/02/2024 12:34:56', 'time retained');
    $check($date->getAny() === '2024' && $date->getMes() === '02' && $date->getDia() === '29', 'date components');
    $date->addDays(1);
    $check($date->get() === '2024-03-01', 'leap date addition');
    $date->addMonths(1);
    $check($date->get() === '2024-04-01' && $date->getNomMesArticle() === "d'abril", 'month addition');
    $check((new Date('2026-12-16 00:00:00'))->getDataFomatDDMMYYYY_HHMMSS() === '16/12/2026', 'midnight legacy format');
    $request = ['action' => 'refund_status', 'case_id' => str_repeat('a', 64)];
    foreach ([false, true, null, 0, 3.14, 'bad', new stdClass(), [], [200], [1 => '{}'],
        ['status' => 200, 'bytes' => '{}'], [null, '{}'], [200, null], [302, '{"ok":true}']] as $bad) {
        $client = new RefundRegistrationClient(static fn () => $bad);
        try {
            $client->request('synthetic-actor', ['ACCOUNTING'], $request);
            throw new LogicException('Invalid response accepted');
        } catch (RuntimeException $error) {
            $check($error->getCode() === 502 && $error->getMessage() === 'Refund transport unavailable',
                'invalid transport returns controlled 502');
        }
    }
    foreach ([200, 409] as $status) {
        $client = new RefundRegistrationClient(static fn () => [$status, '{"ok":true}']);
        $result = $client->request('synthetic-actor', ['ACCOUNTING'], $request);
        $check($result === ['ok' => true, '_http_status' => $status], 'valid tuple preserves HTTP status');
    }
} finally {
    foreach ($previous as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
    restore_error_handler();
}
echo "PHP85 array boundaries: $passed PASS / 0 FAIL (no DB / no network)\n";
