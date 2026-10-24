<?php
declare(strict_types=1);

/**
 * UC-015 — executable, side-effect-free contract for actual PACK email templates.
 * No SMTP, DB, network, learner data or real credentials.
 * Run: php web/tests/uc015_pack_payment_email_link_test.php
 */
$web = dirname(__DIR__);
require_once $web . '/inc/PrismaPayUrls.php';
require_once $web . '/inc/GroupedPaymentAccessToken.php';

$original = getenv('SIF_ENV');
putenv('SIF_ENV=development');
$count = 0;
$check = static function(bool $ok, string $label) use (&$count): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$count;
};

try {
    $key = str_repeat('UC015-SYNTHETIC-', 3);
    $now = new DateTimeImmutable('2026-10-16T00:00:00Z');
    $gp2 = GroupedPaymentAccessToken::encode(8321, $key, $now->modify('+15 minutes'), $now);
    $iv = str_repeat(chr(1), 16);
    $cipher = openssl_encrypt('8321', 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if (!is_string($cipher)) throw new RuntimeException('Synthetic cipher unavailable');
    $v1 = base64_encode($iv . hash_hmac('sha256', $cipher, $key, true) . $cipher);
    $check(str_contains($v1, '+') && str_contains($v1, '/') && str_contains($v1, '='),
        'legacy fixture exercises reserved URL characters');

    foreach (['GP2' => $gp2, 'V1' => $v1] as $version => $token) {
        $url = PrismaPayUrls::url('/pagaments/') . '#' . $token;
        $check(parse_url($url, PHP_URL_HOST) === 'pay-dev.prisma.cat',
            $version . ' uses matching PAY-DEV origin');
        $check(parse_url($url, PHP_URL_PATH) === '/pagaments/',
            $version . ' does not put the bearer in HTTP path');
        $check(parse_url($url, PHP_URL_QUERY) === null,
            $version . ' does not put the bearer in query');
        $check(parse_url($url, PHP_URL_FRAGMENT) === $token,
            $version . ' fragment is byte-exact');

        // The real public PACK email template includes the payment anchor.
        $missatge = null;
        include $web . '/templates/dades/pagaments/missatgeTextManeresPagar2.php';
        $check(is_string($missatge), $version . ' payment template produces content');
        $rendered = str_replace(
            ['[URL_PAGAMENT]', '[TYPE]', '[TITOL]', '[CODI]'],
            [$url, 'pack', 'Pack sintètic', 'P000'],
            $missatge
        );
        $check((bool) preg_match("~<a href='([^']+)'~D", $rendered, $matches),
            $version . ' HTML contains clickable anchor');
        $check(($matches[1] ?? null) === $url,
            $version . ' payment href does not transform fragment or V1 +/= bytes');
        $check(substr_count($rendered, $url) === 2,
            $version . ' visible link and href agree exactly');

        // The internal short PACK template includes the same prepared URL.
        $mailing = 'No';
        $pagFrac = 'No';
        $missatge = null;
        include $web . '/templates/inscripcions/enviamentPackCurt.php';
        $check(is_string($missatge) && str_contains($missatge, '[URL_PAGAMENT]'),
            $version . ' internal template has expected placeholder');
        $internal = str_replace('[URL_PAGAMENT]', $url, $missatge);
        $check(str_contains($internal, $url)
            && substr_count($internal, $url) === 1,
            $version . ' internal short receipt retains token');
    }
    echo "UC015 PACK payment email template: {$count} PASS / 0 FAIL (offline)\n";
} finally {
    if ($original === false) putenv('SIF_ENV');
    else putenv('SIF_ENV=' . $original);
}
