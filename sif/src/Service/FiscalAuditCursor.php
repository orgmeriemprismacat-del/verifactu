<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Purpose-bound continuation token; never an identity, grant or read authorization. */
final class FiscalAuditCursor
{
    public const TTL_SECONDS = 900;
    public const MAX_BYTES = 3000;
    private const DOMAIN = "uc035.cursor.v1\n";
    private string $secret;
    private string $bindingHash;

    /** $binding is constructed by the authenticated server, never by browser input. */
    public function __construct(string $secret, array $binding, private ?int $now = null)
    {
        $this->secret = trim($secret);
        if (strlen($this->secret) < 32
            || ($now !== null && ($now < 0 || $now > PHP_INT_MAX - self::TTL_SECONDS))) {
            throw SifException::unavailable('Fiscal audit cursor protection is not configured');
        }
        try {
            $keys = array_keys($binding);
            sort($keys, SORT_STRING);
            if ($keys !== ['actor_id', 'environment', 'roles', 'scope']) {
                throw new \InvalidArgumentException();
            }
            $actor = $this->bindingText($binding['actor_id'], 120);
            $environment = strtolower($this->bindingText($binding['environment'], 40));
            if (!is_array($binding['roles']) || $binding['roles'] === []) {
                throw new \InvalidArgumentException();
            }
            $roles = [];
            foreach ($binding['roles'] as $role) {
                $roles[] = strtoupper($this->bindingText($role, 80));
            }
            $roles = array_values(array_unique($roles));
            sort($roles, SORT_STRING);
            $scope = $binding['scope'];
            if (is_string($scope)) {
                $scope = $this->bindingText($scope, 1000);
            } elseif (!is_array($scope) || $scope === []) {
                throw new \InvalidArgumentException();
            }
            $json = $this->encode(['actor_id' => $actor, 'roles' => $roles,
                'environment' => $environment, 'scope' => $scope]);
            $this->bindingHash = hash('sha256', $json);
        } catch (\Throwable $exception) {
            throw SifException::unavailable('Fiscal audit cursor binding is unavailable');
        }
    }

    public function issue(array $state): string
    {
        try {
            $now = $this->now ?? time();
            $encoded = $this->base64url($this->encode(['v' => 1, 'iat' => $now,
                'exp' => $now + self::TTL_SECONDS, 'binding' => $this->bindingHash, 'state' => $state]));
            $signature = hash_hmac('sha256', self::DOMAIN . $encoded, $this->secret, true);
            $cursor = $encoded . '.' . $this->base64url($signature);
            if (strlen($cursor) > self::MAX_BYTES) {
                throw new \InvalidArgumentException();
            }
            return $cursor;
        } catch (\Throwable $exception) {
            throw SifException::validation('Invalid fiscal audit cursor state');
        }
    }

    public function read(string $cursor): array
    {
        try {
            if (strlen($cursor) > self::MAX_BYTES
                || preg_match('/^([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/D', $cursor, $parts) !== 1) {
                throw new \InvalidArgumentException();
            }
            $signature = $this->decodeBase64url($parts[2]);
            if (strlen($signature) !== 32
                || !hash_equals(hash_hmac('sha256', self::DOMAIN . $parts[1], $this->secret, true), $signature)) {
                throw new \InvalidArgumentException();
            }
            $payload = json_decode($this->decodeBase64url($parts[1]), true, 20, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            if (!is_array($payload)) {
                throw new \InvalidArgumentException();
            }
            $keys = array_keys($payload); sort($keys, SORT_STRING);
            $now = $this->now ?? time();
            if ($keys !== ['binding', 'exp', 'iat', 'state', 'v'] || $payload['v'] !== 1
                || !is_int($payload['iat']) || !is_int($payload['exp']) || $payload['iat'] < 0
                || $payload['exp'] - $payload['iat'] !== self::TTL_SECONDS
                || $payload['iat'] > $now || $now >= $payload['exp']
                || !is_string($payload['binding']) || !hash_equals($this->bindingHash, $payload['binding'])
                || !is_array($payload['state'])) {
                throw new \InvalidArgumentException();
            }
            // Apply the same JSON-safe/depth contract after decoding.
            return $this->canonicalize($payload['state']);
        } catch (\Throwable $exception) {
            throw SifException::validation('Invalid or expired fiscal audit cursor');
        }
    }

    private function bindingText(mixed $value, int $maximum): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1 || preg_match('/\p{Cc}/u', $value) === 1) {
            throw new \InvalidArgumentException();
        }
        $value = trim($value);
        $length = preg_match_all('/./us', $value);
        if ($length < 1 || $length > $maximum) {
            throw new \InvalidArgumentException();
        }
        return $value;
    }

    private function encode(array $value): string
    {
        return json_encode($this->canonicalize($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private function canonicalize(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 16 || is_object($value) || is_resource($value)) {
            throw new \InvalidArgumentException();
        }
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item, $depth + 1);
        }
        return $value;
    }

    private function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function decodeBase64url(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false || $this->base64url($decoded) !== $value) {
            throw new \InvalidArgumentException();
        }
        return $decoded;
    }
}
