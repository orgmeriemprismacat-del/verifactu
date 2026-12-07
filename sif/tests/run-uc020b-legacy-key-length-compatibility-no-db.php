<?php

declare(strict_types=1);

/**
 * Legacy WEB keyEncriptar compatibility for documentary email links.
 *
 * No actual WEB data, no network, no SMTP, no payment creation.
 * The 6-byte fixture represents the existing legacy key length, NOT the key.
 */

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__, 2) . '/web/app/inc/LegacyPaymentToken.php';

use Prisma\Sif\Service\CoursePaymentContinuationLink;

final class LegacyKeyReadPdo extends PDO
{
    public function __construct(public ?string $keyValue) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'FROM params')) {
            throw new LogicException('Unexpected query in legacy-key compatibility test');
        }
        return new LegacyKeyRow($this->keyValue);
    }
}

final class LegacyKeyRow extends PDOStatement
{
    public function __construct(private ?string $key) {}

    public function execute(?array $params = null): bool
    {
        if ($params !== ['keyEncriptar']) {
            throw new LogicException('Unexpected key lookup in test');
        }
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->key === null ? [] : [['VALOR' => $this->key]];
    }

    public function errorCode(): ?string
    {
        return '00000';
    }
}

$passes = 0;
$check = static function (bool $ok, string $name) use (&$passes): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    $passes++;
};

$legacySixByteKey = 'abc123'; // Synthetic only; NEVER the real WEB key.
$url = (new CoursePaymentContinuationLink())->bookmarkableInvitationUrl(
    new LegacyKeyReadPdo($legacySixByteKey),
    3000013,
    'development'
);
$check(is_string($url) && str_starts_with($url, 'https://pay-dev.prisma.cat/pagament/#'),
    'Generates the existing canonical PAY URL with a 6-byte legacy WEB key');

$fragment = parse_url((string)$url, PHP_URL_FRAGMENT);
$check(is_string($fragment) && LegacyPaymentToken::decode(
    rawurldecode($fragment), $legacySixByteKey
) === 3000013, 'PAY WEB decoder accepts the generated legacy invite');

$check((new CoursePaymentContinuationLink())->bookmarkableInvitationUrl(
    new LegacyKeyReadPdo(null), 3000013, 'development'
) === null, 'Absent legacy key stays blocked');

$check((new CoursePaymentContinuationLink())->bookmarkableInvitationUrl(
    new LegacyKeyReadPdo('   '), 3000013, 'development'
) === null, 'Whitespace-only key stays blocked');

try {
    CoursePaymentContinuationLink::url(3000013, '', 'development');
    throw new RuntimeException('Empty key was accepted');
} catch (InvalidArgumentException) {
    $passes++;
}

$check((new CoursePaymentContinuationLink())->bookmarkableInvitationUrl(
    new LegacyKeyReadPdo(str_repeat('x', 513)), 3000013, 'development'
) === null, 'Excessive key length is still rejected');

echo "UC020b legacy WEB key parity: $passes PASS / 0 FAIL (no DB or SMTP)\n";
