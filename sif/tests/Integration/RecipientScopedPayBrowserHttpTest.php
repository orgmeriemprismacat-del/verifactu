<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RecipientScopedCheckoutFixture as Fixture;
use Prisma\Sif\Tests\Support\TestDatabase;

/** Actual PAY router/forms/sessions, signed SIF HTTP, bank ingress and worker. */
final class RecipientScopedPayBrowserHttpTest
{
    private array $cookies = [];

    public function testTwoRecipientsCompleteCheckoutThroughPayFormsAndLostResponseRecovery(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            [$legacyName, $legacyDsn] = (new RecipientScopedSignedHttpTest())->legacy($db);
            $root = dirname(__DIR__, 3);
            $processes = []; $logs = [];
            try {
                $environment = array_replace(getenv(), [
                    'SIF_ENV' => 'test', 'SIF_UC088_RECIPIENT_PAYMENTS_ENABLED' => '1',
                    'PRISMA_UC130_ENABLED' => '0',
                    'SIF_LEGACY_DB_DSN' => $legacyDsn,
                    'SIF_LEGACY_DB_USER' => (string) getenv('SIF_DB_USER'),
                    'SIF_LEGACY_DB_PASSWORD' => (string) getenv('SIF_DB_PASSWORD'),
                    'SIF_RUNTIME_SECRETS_FILE' => sys_get_temp_dir() . '/uc088-pay-nonexistent-' . bin2hex(random_bytes(6)) . '.ini',
                    'SIF_INTERNAL_API_KEY_ID' => 'uc088-pay-http',
                    'SIF_INTERNAL_API_SECRET' => 'synthetic-uc088-pay-server-hmac-secret',
                    'SIF_INTERNAL_API_ALLOW_HTTP' => '1', 'SIF_REDSYS_EXPECTED_PAY_HOST' => 'pay-test.prisma.cat',
                    'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET' => 'synthetic-uc088-pay-group-checkout-secret',
                    'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET' => 'synthetic-uc088-pay-pack-checkout-secret',
                    'SIF_REDSYS_GROUP_CUTOVER_ENABLED' => '0',
                    'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED' => '0',
                    'SIF_PAY_WEB_ROOT' => $root . '/web',
                    'REDSYS_MERCHANT_CODE' => '999008881', 'REDSYS_TERMINAL' => '1',
                    'SIF_REDSYS_MERCHANT_KEY' => 'MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3',
                    'SIF_REDSYS_CALLBACK_URL' => 'https://pay-test.prisma.cat/api/redsys/callback.php',
                ]);
                $backend = $this->server($root . '/sif/public', null, $environment, $processes, $logs);
                $environment['SIF_INTERNAL_API_BASE_URL'] = 'http://' . $backend;
                $front = $this->server($root . '/sif/public', $root . '/sif/public/pay-web.php', $environment, $processes, $logs);
                $badEnvironment = $environment;
                $badEnvironment['SIF_REDSYS_MERCHANT_KEY'] = 'invalid-base64-test-key';
                $badFront = $this->server($root . '/sif/public', $root . '/sif/public/pay-web.php', $badEnvironment, $processes, $logs);
                $token = $this->token($environment['SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET']);
                $initial = ['idPag' => '950', 'group_checkout_token' => $token];
                Assert::same(409, $this->http($front, '/efectPagGrupsAuto/', 'POST', [])['status']);
                Assert::same(410, $this->http($front, '/respostaPagamentReceptor.php', 'GET')['status']);
                $form = $this->http($front, '/confirmarFacturacioGrup/', 'POST', $initial);
                Assert::same(200, $form['status']);
                Assert::same(false, str_contains($form['body'], '22222222B'));
                $confirmed = $this->confirm($front, $initial, $this->input($form['body'], 'billing_csrf'), 751, '120.00', Fixture::billing());
                Assert::same(200, $confirmed['status']);
                $launch = ['source_type' => 'GRUP', 'idPag' => '950', 'checkout_token' => $token,
                    'recipient_billing_nonce' => $this->input($confirmed['body'], 'recipient_billing_nonce')];
                Assert::same(503, $this->http($badFront, '/pagamentReceptor/', 'POST', $launch)['status']);
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
                $bank = $this->http($front, '/pagamentReceptor/', 'POST', $launch, [], false);
                Assert::same(200, $bank['status']);
                $firstParameters = json_decode(base64_decode($this->input($bank['body'], 'Ds_MerchantParameters'), true), true, 32, JSON_THROW_ON_ERROR);
                $firstOrder = $firstParameters['DS_MERCHANT_ORDER'];
                Assert::same('12000', $firstParameters['DS_MERCHANT_AMOUNT']);
                Assert::same('https://pay-test.prisma.cat/api/redsys/callback.php', $firstParameters['DS_MERCHANT_MERCHANTURL']);
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
                // Ignore the first response and its return cookie, as after a
                // connection loss following the committed SIF intent.
                $resumed = $this->http($front, '/confirmarFacturacioGrup/', 'POST', $initial);
                Assert::same(200, $resumed['status']);
                Assert::same(true, str_contains($resumed['body'], 'reprendre'));
                $launch['recipient_billing_nonce'] = $this->input($resumed['body'], 'recipient_billing_nonce');
                $bank = $this->http($front, '/pagamentReceptor/', 'POST', $launch);
                Assert::same(200, $bank['status']);
                $parameters = json_decode(base64_decode($this->input($bank['body'], 'Ds_MerchantParameters'), true), true, 32, JSON_THROW_ON_ERROR);
                Assert::same($firstOrder, $parameters['DS_MERCHANT_ORDER']);
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
                $return = (string) parse_url($parameters['DS_MERCHANT_URLOK'], PHP_URL_PATH) . '?' . parse_url($parameters['DS_MERCHANT_URLOK'], PHP_URL_QUERY);
                parse_str((string) parse_url($parameters['DS_MERCHANT_URLOK'], PHP_URL_QUERY), $query);
                $view = $query['view'];
                Assert::same(false, str_contains($return, $firstOrder));
                Assert::same(410, $this->http($front, $return . '&view=' . $view, 'GET')['status']);
                Assert::same(410, $this->http($front, $return . '&view%5B%5D=' . $view, 'GET')['status']);
                $bankPostReturn = $this->http($front, $return, 'POST', ['Ds_Signature' => 'untrusted']);
                Assert::same(303, $bankPostReturn['status']);
                Assert::same('view=' . $view, parse_url((string) $this->header($bankPostReturn['headers'], 'Location'), PHP_URL_QUERY));
                $before = $this->status($front, $view);
                Assert::same('PENDING', $before['payment']['status']);
                Fixture::approvedReceipt($db, $firstOrder, 950, '120.00');
                Fixture::runWorker($db, $firstOrder);
                $this->assertConfirmed($front, $view);
                $canonical = $this->http($front, $return . '&Ds_SignatureVersion=untrusted&Ds_Signature=ignored', 'GET');
                Assert::same(303, $canonical['status']);
                $cleanLocation = $this->header($canonical['headers'], 'Location');
                Assert::same('/respostaPagamentReceptor.php', parse_url((string) $cleanLocation, PHP_URL_PATH));
                Assert::same('view=' . $view, parse_url((string) $cleanLocation, PHP_URL_QUERY));
                $cleanHost = parse_url((string) $cleanLocation, PHP_URL_HOST);
                Assert::same(true, $cleanHost === null || $cleanHost === 'pay-test.prisma.cat');
                $returned = $this->http($front, $return, 'GET');
                Assert::same(200, $returned['status']);
                Assert::same($view, $this->input($returned['body'], 'recipient_previous_view'));
                $next = $this->http($front, '/confirmarFacturacioGrup/', 'POST', $initial + ['recipient_previous_view' => $view]);
                Assert::same(200, $next['status']);
                Assert::same(true, str_contains($next['body'], '80.00'));
                $second = $this->confirm($front, $initial, $this->input($next['body'], 'billing_csrf'), 752, '80.00', Fixture::billing('87654321X'));
                Assert::same(200, $second['status']);
                $launch['recipient_billing_nonce'] = $this->input($second['body'], 'recipient_billing_nonce');
                $bankTwo = $this->http($front, '/pagamentReceptor/', 'POST', $launch);
                Assert::same(200, $bankTwo['status']);
                $secondParameters = json_decode(base64_decode($this->input($bankTwo['body'], 'Ds_MerchantParameters'), true), true, 32, JSON_THROW_ON_ERROR);
                $secondOrder = $secondParameters['DS_MERCHANT_ORDER'];
                Assert::same(false, $secondOrder === $firstOrder);
                Assert::same('8000', $secondParameters['DS_MERCHANT_AMOUNT']);
                Fixture::approvedReceipt($db, $secondOrder, 950, '80.00');
                Fixture::runWorker($db, $secondOrder);
                parse_str((string) parse_url($secondParameters['DS_MERCHANT_URLOK'], PHP_URL_QUERY), $secondQuery);
                $this->assertConfirmed($front, $secondQuery['view']);
                $done = $this->http($front, '/confirmarFacturacioGrup/', 'POST', $initial + ['recipient_previous_view' => $secondQuery['view']]);
                Assert::same(200, $done['status']);
                Assert::same(true, str_contains($done['body'], 'no té saldo pendent'));
                Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
                Assert::same(2, (int) $db->query('SELECT COUNT(DISTINCT BILLING_NIF_CIF) FROM factura')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(DISTINCT IDPAG) FROM payment_transaction')->fetchColumn());
            } finally {
                foreach (array_reverse($processes) as $process) { proc_terminate($process); proc_close($process); }
                foreach ($logs as $log) fclose($log);
                $db->exec('DROP DATABASE `' . $legacyName . '`');
            }
        });
    }

    private function confirm(string $front, array $initial, string $csrf, int $id, string $amount, array $billing): array
    {
        $fields = $initial + ['recipient_confirm' => '1', 'billing_csrf' => $csrf,
            'selected_inscription_ids' => [(string) $id], 'recipient_amount' => $amount,
            'payer_name' => 'Pagador de prova independent', 'payer_document' => '44444444G'];
        foreach ($billing as $key => $value) $fields['billing_' . $key] = $value;
        return $this->http($front, '/confirmarFacturacioGrup/', 'POST', $fields);
    }

    private function status(string $front, string $view): array
    {
        $result = $this->http($front, '/ajax/consultar_estat_pagament_receptor.php?view=' . $view, 'GET', [], ['X-Requested-With: XMLHttpRequest']);
        Assert::same(200, $result['status']);
        return json_decode($result['body'], true, 32, JSON_THROW_ON_ERROR);
    }

    private function assertConfirmed(string $front, string $view): void
    {
        $result = $this->status($front, $view);
        Assert::same(true, $result['ok']); Assert::same('CONFIRMED', $result['payment']['status']);
        foreach (['uuid_payment','uuid_intent','ds_order','recipient_key','billing'] as $field) {
            Assert::same(false, array_key_exists($field, $result['payment']));
        }
    }

    private function token(string $secret): string
    {
        $payload = 'g1.950.' . (time() + 1800);
        return $payload . '.' . rtrim(strtr(base64_encode(hash_hmac('sha256', 'UC014|GROUP_CHECKOUT|' . $payload, $secret, true)), '+/', '-_'), '=');
    }

    private function input(string $html, string $name): string
    {
        if (preg_match('/name="' . preg_quote($name, '/') . '"[^>]*value="([^"]*)"/', $html, $match) !== 1) {
            throw new \RuntimeException('PAY form is missing input ' . $name);
        }
        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function header(array $headers, string $name): ?string
    {
        foreach ($headers as $header) if (stripos($header, $name . ':') === 0) return trim(substr($header, strlen($name) + 1));
        return null;
    }

    private function http(string $address, string $path, string $method, array $post = [], array $extra = [], bool $rememberCookies = true): array
    {
        $cookies = [];
        foreach ($this->cookies as $key => $value) $cookies[] = $key . '=' . $value;
        $headers = array_merge(['Host: pay-test.prisma.cat', 'Origin: https://pay-test.prisma.cat',
            'Sec-Fetch-Site: same-origin', 'Content-Type: application/x-www-form-urlencoded',
            'Cookie: ' . implode('; ', $cookies)], $extra);
        $context = stream_context_create(['http' => ['method' => $method, 'content' => $method === 'POST' ? http_build_query($post) : '',
            'header' => implode("\r\n", $headers), 'timeout' => 15, 'ignore_errors' => true, 'follow_location' => 0]]);
        $body = file_get_contents('http://' . $address . $path, false, $context);
        $received = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? null);
        if (!is_string($body) || !is_array($received) || !preg_match('/^HTTP\/\S+ (\d{3})/', $received[0] ?? '', $match)) {
            throw new \RuntimeException('No response from local PAY server');
        }
        if ($rememberCookies) foreach ($received as $header) {
            if (preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i', $header, $cookie)) $this->cookies[$cookie[1]] = $cookie[2];
        }
        return ['status' => (int) $match[1], 'headers' => $received, 'body' => $body];
    }

    private function server(string $root, ?string $router, array $environment, array &$processes, array &$logs): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $number, $message);
        if ($socket === false) throw new \RuntimeException('Cannot reserve isolated PAY HTTP port');
        $address = stream_socket_get_name($socket, false); fclose($socket);
        $log = tmpfile();
        if (!is_string($address) || $log === false) throw new \RuntimeException('Cannot prepare HTTP test resources');
        $command = [PHP_BINARY, '-S', $address, '-t', $root];
        if ($router !== null) $command[] = $router;
        $process = proc_open($command, [0 => ['pipe','r'], 1 => $log, 2 => $log], $pipes, dirname(__DIR__, 3), $environment);
        if (!is_resource($process)) throw new \RuntimeException('Cannot start local PAY HTTP server');
        $processes[] = $process; $logs[] = $log; fclose($pipes[0]);
        $deadline = microtime(true) + 5;
        do {
            $connection = @stream_socket_client('tcp://' . $address, $number, $message, 0.1);
            if ($connection !== false) { fclose($connection); return $address; }
            if (microtime(true) > $deadline) throw new \RuntimeException('Local PAY server did not become ready');
            usleep(10000);
        } while (true);
    }
}
