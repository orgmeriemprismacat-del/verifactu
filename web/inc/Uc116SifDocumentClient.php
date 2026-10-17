<?php
declare(strict_types=1);

/** Internal WEB -> PAY bridge: the browser never receives SIF credentials. */
final class Uc116SifDocumentClient
{
    private const PATHS = [
        'enrollment' => '/api/discount-evidence/enrollment.php',
        'evidence' => '/api/discount-evidence/manage.php',
        'acceptance' => '/api/discount-evidence/acceptance-check.php',
    ];

    public function __construct(
        private string $environment,
        private string $keyId,
        private string $secret,
        private string $actor,
        private string $role
    ) {
        if (!in_array($environment, ['development', 'preproduction', 'production'], true)
            || !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $keyId)
            || strlen($secret) < 32
            || !preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor)
            || !preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $role)) {
            throw new RuntimeException('UC116_WEB_SIF_CONFIGURATION_INVALID');
        }
    }

    public static function fromEnvironment(): self
    {
        return new self(
            (string) (getenv('SIF_ENV') ?: ''),
            (string) (getenv('WEB_UC116_SIF_KEY_ID') ?: ''),
            (string) (getenv('WEB_UC116_SIF_SECRET') ?: ''),
            (string) (getenv('WEB_UC116_SIF_ACTOR') ?: ''),
            (string) (getenv('WEB_UC116_SIF_ROLE') ?: '')
        );
    }

    /** @return array{url:string,headers:list<string>,body:string} */
    public function prepare(string $destination, array $payload): array
    {
        if (!isset(self::PATHS[$destination])) {
            throw new InvalidArgumentException('UC116_INVALID_INTERNAL_ROUTE');
        }
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($body) > 3000000) {
            throw new InvalidArgumentException('UC116_INTERNAL_REQUEST_TOO_LARGE');
        }
        $hosts = [
            'development' => 'pay-dev.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
        ];
        $path = self::PATHS[$destination];
        $nonce = random_bytes(16);
        $nonce[6] = chr((ord($nonce[6]) & 0x0f) | 0x40);
        $nonce[8] = chr((ord($nonce[8]) & 0x3f) | 0x80);
        $transport = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($nonce), 4));
        $timestamp = (string) time();
        $canonical = implode("\n", ['POST', $path, $timestamp, $transport, $this->actor, $this->role, hash('sha256', $body)]);
        return [
            'url' => 'https://' . $hosts[$this->environment] . $path,
            'body' => $body,
            'headers' => [
                'Content-Type: application/json; charset=utf-8', 'Accept: application/json',
                'X-SIF-Key-Id: ' . $this->keyId,
                'X-SIF-Timestamp: ' . $timestamp,
                'X-SIF-Request-Id: ' . $transport,
                'X-SIF-Actor-Id: ' . $this->actor,
                'X-SIF-Actor-Roles: ' . $this->role,
                'X-SIF-Signature: ' . hash_hmac('sha256', $canonical, $this->secret),
            ],
        ];
    }

    public function call(string $destination, array $payload): array
    {
        $request = $this->prepare($destination, $payload);
        if (!function_exists('curl_init')) {
            throw new RuntimeException('UC116_INTERNAL_TRANSPORT_UNAVAILABLE', 503);
        }
        $handle = curl_init($request['url']);
        if ($handle === false) throw new RuntimeException('UC116_INTERNAL_TRANSPORT_UNAVAILABLE', 503);
        $response = '';
        try {
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $request['body'],
                CURLOPT_HTTPHEADER => $request['headers'],
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 35,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$response): int {
                    if (strlen($response) + strlen($chunk) > 4000000) return 0;
                    $response .= $chunk;
                    return strlen($chunk);
                },
            ]);
            if (curl_exec($handle) === false) {
                throw new RuntimeException('UC116_INTERNAL_RESULT_UNCERTAIN', 503);
            }
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $json = json_decode($response, true, 16, JSON_THROW_ON_ERROR);
            if ($status !== 200 || !is_array($json) || ($json['ok'] ?? null) !== true
                || !is_array($json['result'] ?? null)) {
                throw new RuntimeException('UC116_INTERNAL_REQUEST_REJECTED', 503);
            }
            return $json['result'];
        } catch (JsonException $invalid) {
            throw new RuntimeException('UC116_INTERNAL_RESPONSE_INVALID', 503);
        } finally {
            curl_close($handle);
        }
    }
}
