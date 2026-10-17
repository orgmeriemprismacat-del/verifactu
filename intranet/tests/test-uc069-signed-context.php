<?php

declare(strict_types=1);

/** Run with php -n: synthetic HTTPS stream, no network, secrets or database. */
if (function_exists('curl_init')) {
    fwrite(STDERR, "Run this isolated transport test with php -n (curl must be disabled).\n");
    exit(2);
}
require dirname(__DIR__) . '/SifInternalApiClient.php';

final class Uc069CaptureHttps
{
    public $context;
    public static array $requests = [];
    private int $offset = 0;
    private string $response = '{"ok":true}';
    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        self::$requests[] = ['url' => $path, 'options' => stream_context_get_options($this->context)];
        return true;
    }
    public function stream_read(int $count): string
    {
        $chunk = substr($this->response, $this->offset, $count);
        $this->offset += strlen($chunk);
        return $chunk;
    }
    public function stream_eof(): bool { return $this->offset >= strlen($this->response); }
    public function stream_stat(): array { return []; }
}

$hadHttps = in_array('https', stream_get_wrappers(), true);
if ($hadHttps) stream_wrapper_unregister('https');
stream_wrapper_register('https', Uc069CaptureHttps::class);
$passed = 0;
$secret = 'uc069-synthetic-secret-no-real-credential';
$signedPath = '/api/factures/before-payment.php';
$check = static function (string $name, callable $test) use (&$passed): void {
    $test(); $passed++; echo "[PASS] {$name}\n";
};
$assert = static function (bool $value, string $message): void {
    if (!$value) throw new RuntimeException($message);
};
$deny = static function (callable $test) use ($assert): void {
    $before = count(Uc069CaptureHttps::$requests);
    try { $test(); } catch (InvalidArgumentException $error) {
        $assert($error->getCode() === 422, 'Expected 422');
        $assert(count(Uc069CaptureHttps::$requests) === $before, 'Invalid context reached transport');
        return;
    }
    throw new RuntimeException('Invalid fiscal context accepted');
};

try {
    $client = new SifInternalApiClient(
        'https://uc069.example.test' . $signedPath, $signedPath,
        'uc069-synthetic-key', $secret
    );
    $check('Preview signs normalized operator province without consent', static function () use ($client, $assert): void {
        $client->previewInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7, '', ['billing_province' => ' Girona ']);
        $request = Uc069CaptureHttps::$requests[array_key_last(Uc069CaptureHttps::$requests)];
        $body = json_decode($request['options']['http']['content'], true, 512, JSON_THROW_ON_ERROR);
        $assert($body['billing_province'] === 'Girona' && !isset($body['confirmed_fiscal_snapshot']), 'Preview context changed');
    });
    $check('Confirm signs exact true and the declared province', static function () use ($client, $assert): void {
        $client->confirmInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7, str_repeat('A', 64), '', [
            'billing_province' => 'Girona', 'billing_country' => 'ES', 'confirmed_fiscal_snapshot' => true,
        ]);
        $request = Uc069CaptureHttps::$requests[array_key_last(Uc069CaptureHttps::$requests)];
        $body = json_decode($request['options']['http']['content'], true, 512, JSON_THROW_ON_ERROR);
        $assert($body['billing_province'] === 'Girona' && $body['confirmed_fiscal_snapshot'] === true
            && $body['expected_fingerprint'] === str_repeat('a', 64) && $body['contract_version'] === 'UC004-V2', 'Confirmation context lost');
    });
    $check('HMAC covers the exact body plus path, actor, role, timestamp and request ID', static function () use ($secret, $signedPath, $assert): void {
        $request = Uc069CaptureHttps::$requests[array_key_last(Uc069CaptureHttps::$requests)];
        $options = $request['options']['http']; $headers = [];
        foreach (explode("\r\n", $options['header']) as $line) {
            [$key, $value] = explode(': ', $line, 2); $headers[$key] = $value;
        }
        $canonical = implode("\n", ['POST', $signedPath, $headers['X-SIF-Timestamp'],
            strtolower($headers['X-SIF-Request-Id']), $headers['X-SIF-Actor-Id'],
            $headers['X-SIF-Actor-Roles'], hash('sha256', $options['content'])]);
        $assert(hash_equals(hash_hmac('sha256', $canonical, $secret), $headers['X-SIF-Signature']), 'Body signature mismatch');
        $tampered = str_replace('Girona', 'Barcelona', $options['content']);
        $assert(hash('sha256', $tampered) !== hash('sha256', $options['content']), 'Tampering not material');
        $assert(!hash_equals(hash_hmac('sha256', str_replace(hash('sha256', $options['content']), hash('sha256', $tampered), $canonical), $secret),
            $headers['X-SIF-Signature']), 'Tampering retained the signature');
    });
    foreach ([[], ['confirmed_fiscal_snapshot' => false], ['confirmed_fiscal_snapshot' => 1],
        ['confirmed_fiscal_snapshot' => 'true'], ['confirmed_fiscal_snapshot' => null]] as $context) {
        $check('Unaccepted confirm denied before signing #' . $passed, static function () use ($client, $deny, $context): void {
            $deny(static fn () => $client->confirmInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7, str_repeat('a', 64), '', array_merge(['billing_country' => 'ES'], $context)));
        });
    }
    foreach ([null, [], true, '', ' ', "\u{00A0}\u{00A0}",
        "Par\u{FFFE}is", "Par\u{FFFF}is",
        "\u{200B}\u{200B}", "\u{FEFF}\u{FEFF}", "Bar\u{202E}celona",
        '<b>x</b>', "Gi\x00rona", str_repeat('a', 101),
        str_repeat('À', 101)] as $province) {
        $check('Invalid province denied before signing #' . $passed, static function () use ($client, $deny, $province): void {
            $deny(static fn () => $client->previewInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7, '', ['billing_province' => $province]));
        });
    }
    $check('100 multibyte province characters are signed without byte-count truncation', static function () use ($client, $assert): void {
        $value = str_repeat('À', 100);
        $client->previewInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7,
            '', ['billing_province' => $value, 'billing_country' => 'ES']);
        $body = json_decode(end(Uc069CaptureHttps::$requests)['options']['http']['content'], true);
        $assert($body['billing_province'] === $value, 'Signed province was counted by bytes');
    });
    $check('Fiscal context cannot override action, entity or fingerprint', static function () use ($client, $deny): void {
        $deny(static fn () => $client->previewInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7, '', ['action' => 'confirm']));
    });
    $check('Legacy preview without fiscal context remains read-only', static function () use ($client, $assert): void {
        $client->previewInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7);
        $request = Uc069CaptureHttps::$requests[array_key_last(Uc069CaptureHttps::$requests)];
        $body = json_decode($request['options']['http']['content'], true);
        $assert(!array_key_exists('billing_province', $body) && !array_key_exists('confirmed_fiscal_snapshot', $body) && $body['action'] === 'preview' && $body['contract_version'] === 'UC004-V1', 'Preview invented acceptance');
    });

    $check('Consent alone cannot invent a fiscal country for confirm', static function () use ($client, $deny): void {
        $deny(static fn () => $client->confirmInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7,
            str_repeat('a', 64), '', ['confirmed_fiscal_snapshot' => true]));
    });
    $check('Fiscal domicile and Spanish NIF type remain separate in signed JSON', static function () use ($client, $assert): void {
        $client->previewInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7, '', [
            'billing_country' => ' fr ', 'billing_id_type' => ' nif ',
        ]);
        $body = json_decode(end(Uc069CaptureHttps::$requests)['options']['http']['content'], true);
        $assert($body['billing_country'] === 'FR' && $body['billing_id_type'] === 'NIF'
            && !array_key_exists('billing_id_country', $body), 'Domicile reclassified document');
    });
    $check('Foreign document country is not overwritten by fiscal domicile', static function () use ($client, $assert): void {
        $client->previewInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7, '', [
            'billing_country' => 'FR', 'billing_id_type' => '03', 'billing_id_country' => 'MA',
        ]);
        $body = json_decode(end(Uc069CaptureHttps::$requests)['options']['http']['content'], true);
        $assert($body['billing_country'] === 'FR' && $body['billing_id_country'] === 'MA' && $body['billing_id_type'] === '03', 'Document context lost');
    });
    $check('Explicit operator document is signed verbatim in UC004-V2', static function () use ($client, $assert): void {
        $client->confirmInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7,
            str_repeat('a', 64), '', [
                'billing_country' => 'ES', 'billing_id_type' => 'NIF',
                'billing_document' => 'B12345674', 'confirmed_fiscal_snapshot' => true,
            ]);
        $request = Uc069CaptureHttps::$requests[array_key_last(Uc069CaptureHttps::$requests)];
        $body = json_decode($request['options']['http']['content'], true, 512, JSON_THROW_ON_ERROR);
        $assert($body['contract_version'] === 'UC004-V2'
            && $body['billing_document'] === 'B12345674'
            && $body['billing_country'] === 'ES', 'Signed fiscal document lost');
    });
    $check('Foreign passport keeps exact case in signed body and independent country', static function () use ($client, $assert): void {
        $client->previewInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7, '', [
            'billing_country' => 'FR', 'billing_id_type' => '03',
            'billing_id_country' => 'DE', 'billing_document' => 'pA-1234/7',
        ]);
        $body = json_decode(end(Uc069CaptureHttps::$requests)['options']['http']['content'], true);
        $assert($body['contract_version'] === 'UC004-V2'
            && $body['billing_document'] === 'pA-1234/7'
            && $body['billing_id_country'] === 'DE', 'Foreign document was modified');
    });
    $check('Invalid operator document cannot reach signed transport', static function () use ($client, $deny): void {
        foreach ([null, false, '', "\u{200B}", "\u{FEFF}", "<X>",
            "a\u{202E}b", "\xFF", str_repeat('P', 21)] as $invalid) {
            $deny(static fn() => $client->previewInvoiceBeforePayment(
                'operator-test', ['FACTURACIO'], [11], 7, '',
                ['billing_country' => 'FR', 'billing_id_type' => '03',
                 'billing_id_country' => 'DE', 'billing_document' => $invalid]
            ));
        }
    });

    $check('Malformed country and unapproved document type rejected before transport', static function () use ($client, $deny): void {
        foreach ([['billing_country' => null], ['billing_country' => 'ESP'], ['billing_id_country' => []],
            ['billing_id_type' => true], ['billing_id_type' => '07']] as $context) {
            $deny(static fn () => $client->previewInvoiceBeforePayment('operator-test', ['FACTURACIO'], [11], 7, '', $context));
        }
    });

    // Optional combined-candidate test seam: use the *real* proxy dispatcher
    // and validator of #944 with the real signer of its owner #852.
    $commandRoot = getenv('UC069_COMMAND_ROOT');
    if (is_string($commandRoot) && $commandRoot !== '') {
        require $commandRoot . '/SifUc004IssueRequestValidator.php';
        require $commandRoot . '/SifUc004IssueCommand.php';
        $check('Real proxy preview signs a declaration without confirming it', static function () use ($client, $assert): void {
            SifUc004IssueCommand::dispatch($client, ['actor_id' => 'operator-test', 'roles' => ['FACTURACIO']], [
                'action' => 'preview', 'inscription_ids' => ['11'], 'entity_id' => '7',
                'billing_province' => ' Girona ', 'billing_country' => 'ES',
            ]);
            $request = Uc069CaptureHttps::$requests[array_key_last(Uc069CaptureHttps::$requests)];
            $body = json_decode($request['options']['http']['content'], true);
            $assert($body['billing_province'] === 'Girona' && !array_key_exists('confirmed_fiscal_snapshot', $body), 'Preview invented acceptance');
        });
        $check('Real proxy rejects missing acceptance before signer transport', static function () use ($client, $deny): void {
            $deny(static fn () => SifUc004IssueCommand::dispatch($client, ['actor_id' => 'operator-test', 'roles' => ['FACTURACIO']], [
                'action' => 'confirm', 'inscription_ids' => [11], 'entity_id' => 7,
                'expected_fingerprint' => str_repeat('a', 64), 'billing_province' => 'Girona', 'billing_country' => 'ES',
            ]));
        });
        $check('Real proxy dispatcher feeds verified context into the real signer', static function () use ($client, $assert): void {
            SifUc004IssueCommand::dispatch($client, ['actor_id' => 'operator-test', 'roles' => ['FACTURACIO']], [
                'action' => 'confirm', 'inscription_ids' => ['11'], 'entity_id' => '7',
                'expected_fingerprint' => str_repeat('a', 64), 'confirmed_fiscal_snapshot' => true,
                'billing_province' => ' Girona ', 'billing_country' => 'ES',
            ]);
            $request = Uc069CaptureHttps::$requests[array_key_last(Uc069CaptureHttps::$requests)];
            $body = json_decode($request['options']['http']['content'], true);
            $assert($body['billing_province'] === 'Girona' && $body['confirmed_fiscal_snapshot'] === true
                && $body['billing_country'] === 'ES' && $body['inscription_ids'] === [11] && $body['entity_id'] === 7, 'Proxy dropped verified data');
        });
    }
    if (in_array('--capture-json', $argv, true)) {
        // Synthetic request only, for the receiving-side no-DB test runner.
        echo 'UC069_CAPTURE=' . json_encode(end(Uc069CaptureHttps::$requests), JSON_THROW_ON_ERROR) . "\n";
    }
    echo "UC-069 signer seam: {$passed} PASS / 0 FAIL (no network/DB)\n";
} finally {
    stream_wrapper_unregister('https');
    if ($hadHttps) stream_wrapper_restore('https');
}
