<?php
/**
 * UC-020a: execute the real Carnet Jove preview adapter without network or DB.
 *
 * Run: php -n web/tests/uc020a_carnet_jove_adapter_test.php
 * Uses only a synthetic identifier, dummy credentials and a local SOAP double.
 * Does NOT validate the real provider, MySQL, HTTP, payment or fiscal flow.
 */
declare(strict_types=1);

if (extension_loaded('soap')) {
    throw new RuntimeException('Run with php -n to keep the real SOAP client disabled');
}
if (!defined('WSDL_CACHE_NONE')) {
    define('WSDL_CACHE_NONE', 0);
}

final class SoapClient
{
    public static mixed $answer = null;
    public static array $calls = [];

    public function __construct(string $wsdl, array $options)
    {
        self::$calls[] = ['wsdl' => $wsdl, 'options' => $options];
    }

    public function __soapCall(string $method, array $args): mixed
    {
        self::$calls[count(self::$calls) - 1]['method'] = $method;
        self::$calls[count(self::$calls) - 1]['arguments'] = $args;
        if (self::$answer instanceof Throwable) {
            throw self::$answer;
        }
        return self::$answer;
    }
}

$tests = 0;
$variables = [
    'WEB_CARNET_JOVE_ENABLED', 'WEB_CARNET_JOVE_WSDL',
    'WEB_CARNET_JOVE_USER', 'WEB_CARNET_JOVE_PASSWORD',
];
$previous = [];
foreach ($variables as $variable) {
    $previous[$variable] = getenv($variable);
}

function executeAdapter(mixed $answer, array $overrides = []): array
{
    $config = array_replace([
        'WEB_CARNET_JOVE_ENABLED' => '1',
        'WEB_CARNET_JOVE_WSDL' => 'https://soap.synthetic.invalid/cj?wsdl',
        'WEB_CARNET_JOVE_USER' => 'synthetic-test-user',
        'WEB_CARNET_JOVE_PASSWORD' => 'synthetic-test-secret',
    ], $overrides);
    foreach ($config as $variable => $value) {
        putenv($variable . '=' . $value);
    }
    SoapClient::$answer = $answer;
    SoapClient::$calls = [];
    $doc = '00000000T';
    $carnetJove = null;
    try {
        require dirname(__DIR__) . '/app/inc/buscarAlumneCarnetJove.php';
        return [$carnetJove, null, SoapClient::$calls];
    } catch (Throwable $e) {
        return [null, $e, SoapClient::$calls];
    }
}

function assertion(bool $condition, string $name): void
{
    global $tests;
    if (!$condition) {
        throw new RuntimeException('UC020A TEST FAIL: ' . $name);
    }
    $tests++;
}

try {
    [$value, $error, $calls] = executeAdapter((object) ['return' => true], ['WEB_CARNET_JOVE_ENABLED' => '0']);
    assertion($value === false && $error === null && count($calls) === 0, 'feature disabled: no live call and no entitlement');

    foreach ([
        ['WEB_CARNET_JOVE_WSDL' => 'http://soap.synthetic.invalid/cj?wsdl'],
        ['WEB_CARNET_JOVE_WSDL' => ''],
        ['WEB_CARNET_JOVE_USER' => ''],
        ['WEB_CARNET_JOVE_PASSWORD' => ''],
    ] as $index => $invalid) {
        [, $error, $calls] = executeAdapter((object) ['return' => true], $invalid);
        assertion($error instanceof RuntimeException
            && $error->getMessage() === 'CARNET_JOVE_CONFIGURATION_INVALID'
            && count($calls) === 0, 'invalid configuration ' . $index);
    }

    foreach ([
        [(object) ['return' => true], true],
        [(object) ['return' => false], false],
        [(object) ['return' => 'true'], true],
        [(object) ['return' => 'false'], false],
        [['return' => true], true],
        [['return' => 'false'], false],
    ] as $index => [$reply, $expected]) {
        [$value, $error, $calls] = executeAdapter($reply);
        assertion($error === null && $value === $expected && count($calls) === 1,
            'explicit provider boolean ' . $index);
    }

    foreach ([
        null, (object) [], (object) ['return' => null],
        (object) ['return' => 0], (object) ['return' => 1],
        (object) ['return' => ''], (object) ['return' => 'TRUE'],
        ['return' => '0'], false,
    ] as $index => $invalidReply) {
        [, $error, $calls] = executeAdapter($invalidReply);
        assertion($error instanceof RuntimeException
            && $error->getMessage() === 'CARNET_JOVE_RESPONSE_INVALID'
            && $error->getCode() === 503 && count($calls) === 1,
            'malformed provider reply ' . $index);
    }

    [, $error, $calls] = executeAdapter(new RuntimeException('SYNTHETIC_SOAP_DOWN'));
    assertion($error instanceof RuntimeException && $error->getMessage() === 'SYNTHETIC_SOAP_DOWN'
        && count($calls) === 1, 'transport failure propagated instead of denial');

    [, $error, $calls] = executeAdapter((object) ['return' => true]);
    assertion($error === null && $calls[0]['wsdl'] === 'https://soap.synthetic.invalid/cj?wsdl'
        && $calls[0]['method'] === 'usuariExistent'
        && $calls[0]['options']['exceptions'] === true
        && $calls[0]['options']['connection_timeout'] === 10
        && $calls[0]['options']['cache_wsdl'] === WSDL_CACHE_NONE
        && $calls[0]['arguments'][0]['numeroDocument'] === '00000000T'
        && $calls[0]['arguments'][0]['login'] === 'synthetic-test-user'
        && $calls[0]['arguments'][0]['password'] === 'synthetic-test-secret',
        'SOAP call uses minimal synthetic identity, expected method and bounded timeout');
} finally {
    foreach ($previous as $variable => $oldValue) {
        $oldValue === false ? putenv($variable) : putenv($variable . '=' . $oldValue);
    }
}

echo "UC-020a Carnet Jove adapter: {$tests} PASS (offline stub only)\n";
