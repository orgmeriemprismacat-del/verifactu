<?php
declare(strict_types=1);

require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

/** Compatibility rules for the existing newsletter REQUEST flow only.
 * Does not confirm consent, activate mailing, or create another list.
 */
final class NewsletterSubmissionRequest
{
    public static function email(array $post, array $query): string
    {
        if ($query !== [] || array_diff(array_keys($post), ['correu', 'comprova']) !== []) {
            throw new InvalidArgumentException('INVALID_NEWSLETTER_REQUEST');
        }
        $email = $post['correu'] ?? null;
        $trap = $post['comprova'] ?? null;
        if (!is_string($email) || !is_string($trap) || $trap !== ''
            || strlen($email) > 100 || strpbrk($email, "\r\n\0") !== false) {
            throw new InvalidArgumentException('INVALID_NEWSLETTER_REQUEST');
        }
        // The original confirmation lowercases addresses; one normalized key
        // also serializes case variants against the legacy mailing collation.
        $email = strtolower(trim($email));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('INVALID_NEWSLETTER_REQUEST');
        }
        return $email;
    }

    public static function assertWebHost(string $host): void
    {
        $expected = (string) parse_url(PrismaPayUrls::webBase(), PHP_URL_HOST);
        $host = strtolower($host);
        if ($host !== $expected && !($expected === 'www.prisma.cat' && $host === 'prisma.cat')) {
            throw new InvalidArgumentException('INVALID_NEWSLETTER_ORIGIN');
        }
    }

    /** Local dependency status, never a claim that consent was confirmed. */
    public static function dependencyStatus(): array
    {
        $publicPath = str_replace('/', DIRECTORY_SEPARATOR, dirname(PrismaWebLayout::path('index.php')));
        $public = realpath($publicPath);
        $safeRoot = $public !== false && $public === $publicPath && !is_link($publicPath);
        $expected = !$safeRoot ? '' : $public . DIRECTORY_SEPARATOR . 'mailing'
            . DIRECTORY_SEPARATOR . 'subscripcio.php';
        $actual = $expected === '' ? false : realpath($expected);
        $available = $actual !== false && $actual === $expected
            && is_file($actual) && !is_link($expected) && is_readable($actual)
            && filesize($actual) > 0;
        return ['scope'=>'LOCAL_NEWSLETTER_CONFIRMATION_DEPENDENCY',
            'logicalHandler'=>'mailing/subscripcio.php', 'available'=>$available,
            'handlerSemanticsVerified'=>false, 'subscriptionConfirmed'=>false];
    }

    public static function confirmationUrl(string $token): string
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            throw new InvalidArgumentException('INVALID_NEWSLETTER_CAPABILITY');
        }
        // Same reviewed route, but no plaintext mailbox or forgeable activation.
        return PrismaPayUrls::webUrl('/mailing/subscripcio.php?token=' . $token);
    }
}
