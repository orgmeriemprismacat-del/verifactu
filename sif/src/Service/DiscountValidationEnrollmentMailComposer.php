<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Original INTRA enrollment correspondence, with current SIF payment and
 * post-payment promotion rules. Pure: no token, SMTP, grant or DB writes.
 */
final class DiscountValidationEnrollmentMailComposer
{
    public const SECRETARIA = 'resguard.secretaria@formacio.prisma.cat';

    public static function compose(array $enrollment, array $event): array
    {
        $channel = $event['channel'] ?? '';
        $decision = ($event['decision'] ?? '') === 'VALIDATED' ? 'APPROVED' : ($event['decision'] ?? '');
        $role = $event['recipient_type'] ?? '';
        if (!in_array($channel, ['USOC', 'DOCUMENTARY', 'NOVICE'], true)
            || !in_array($decision, ['APPROVED', 'REJECTED'], true)
            || !in_array($role, ['ALUMNE', 'SECRETARIA'], true)) {
            throw SifException::validation('Enrollment validation notice identity invalid');
        }
        foreach (['id_insc','student_email','student_name','student_surname','course_code',
            'course_title','course_start','course_end','discount_type','discount_status',
            'novice_status','amount_cents','paid_cents'] as $key) {
            if (!array_key_exists($key, $enrollment)) {
                throw SifException::conflict('Enrollment validation notice context incomplete');
            }
        }
        $student = DiscountValidationEnrollmentMailContext::email($enrollment['student_email']);
        $secretary = DiscountValidationEnrollmentMailContext::email($event['secretary_sender_email'] ?? null);
        $copy = DiscountValidationEnrollmentMailContext::email($event['secretary_recipient_email'] ?? self::SECRETARIA);
        // Validate every data-derived header before a worker claims its job.
        // A deterministic bad name must not become an ambiguous SMTP attempt.
        $name = trim((string)$enrollment['student_name'] . ' ' . (string)$enrollment['student_surname']);
        $secretaryName = (string)($event['secretary_name'] ?? 'Secretaria PrisMa');
        foreach ([$name,$secretaryName] as $headerName) {
            if (strlen($headerName)>1024 || preg_match('/[\x00-\x1f\x7f]/',$headerName)===1) {
                throw SifException::conflict('Enrollment validation notice header name invalid');
            }
        }
        $expected = $decision === 'APPROVED' ? 1 : 2;
        // UC116 v1 projected a denied discount to type 0/1 with VALID_DESC=1.
        // Only its verified delivery factory may assert this old contract;
        // a flag alone cannot make any other category/state a valid denial.
        $legacyProjectedDenial = $channel==='DOCUMENTARY' && $decision==='REJECTED'
            && ($event['legacy_documentary_projection'] ?? null)===true
            && in_array($enrollment['discount_type'],[0,1],true)
            && $enrollment['discount_status']===1;
        if (($channel === 'NOVICE' ? $enrollment['novice_status'] : $enrollment['discount_status']) !== $expected
            && !$legacyProjectedDenial) {
            throw SifException::conflict('Enrollment validation notice decision changed');
        }
        $environment = $event['environment'] ?? getenv('SIF_ENV');
        $webOrigin = match ($environment) {
            'development' => (getenv('SIF_ENV') === 'preproduction' ? 'https://web-pre.prisma.cat' : 'https://web-dev.prisma.cat'),
            'preproduction' => 'https://web-pre.prisma.cat',
            'production' => 'https://www.prisma.cat',
            default => throw SifException::conflict('Enrollment validation notice environment invalid'),
        };
        $payHost = match ($environment) {
            'development' => (getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay-dev.prisma.cat'),
            'preproduction' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
        };
        $originalType = $event['original_discount_type'] ?? $enrollment['discount_type'];
        if (!is_int($originalType) || ($channel === 'DOCUMENTARY' && !in_array($originalType, [5,6,7,8], true))) {
            throw SifException::conflict('Enrollment validation notice original category missing');
        }
        $pendingDiscount = in_array($enrollment['discount_type'], [4,5,6,7,8], true)
            && $enrollment['discount_status'] === 0;
        $pendingNovice = $enrollment['novice_status'] === 0;
        $paymentUrl = $event['payment_url'] ?? null;
        // Another pending validation always wins over a supplied URL. An
        // enrollment notice is never permission to pay or an implied denial.
        if ($pendingDiscount || $pendingNovice) $paymentUrl = null;
        if ($paymentUrl !== null) {
            $url = is_string($paymentUrl) ? parse_url($paymentUrl) : false;
            $fragmentAllowed = true;
            if (is_array($url) && isset($url['fragment'])) {
                $fragment = $url['fragment'];
                $plain = rawurldecode($fragment);
                $shortToken = preg_match('/^[A-Za-z0-9._~-]{20,4096}$/D', $fragment) === 1;
                // Existing AES/HMAC IDPAG links are base64 with only + / =
                // percent-encoded. Reject arbitrary percent escapes and any
                // non-canonical encoding; the actual decoder is still in PAY.
                $bookmarkable = strlen($plain) >= 64 && strlen($plain) <= 2048
                    && preg_match('~^[A-Za-z0-9+/]+={0,2}$~D', $plain) === 1
                    && rawurlencode($plain) === $fragment;
                $fragmentAllowed = ($url['path'] ?? '') === '/pagament/'
                    && ($shortToken || $bookmarkable);
            }
            if (!is_array($url) || ($url['scheme'] ?? '') !== 'https'
                || ($url['host'] ?? '') !== $payHost || isset($url['user']) || isset($url['pass'])
                || isset($url['port'])
                || !$fragmentAllowed
                || ($url['path'] ?? '') === '' || strlen($paymentUrl) > 8192
                || strpbrk($paymentUrl, "\r\n\0") !== false) {
                throw SifException::conflict('Enrollment validation notice payment URL invalid');
            }
        }
        $amount = $event['student_amount_cents'] ?? $enrollment['amount_cents'];
        if (!is_int($amount) || $amount < 0 || !is_int($enrollment['paid_cents'])
            || $enrollment['paid_cents'] < 0) {
            throw SifException::conflict('Enrollment validation notice amount invalid');
        }
        if (!$pendingDiscount && !$pendingNovice && $amount > $enrollment['paid_cents'] && $paymentUrl === null) {
            throw SifException::conflict('Enrollment validation notice payment access unavailable');
        }
        $subject = 'Inscripció al curs ' . trim((string)$enrollment['course_title']);
        if (strlen($subject) > 1200 || strpbrk($subject, "\r\n\0") !== false) {
            throw SifException::conflict('Enrollment validation notice subject invalid');
        }
        $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $dates = self::dates($enrollment['course_start'], $enrollment['course_end']);
        $amountText = self::amount($amount);
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d');
        $data = $enrollment;
        $event['decision'] = $decision;
        $courseAlert = self::courseAlert((string)($enrollment['course_alert_html'] ?? ''));
        $paymentInstructions = '';
        if ($paymentUrl !== null && $amount > $enrollment['paid_cents']) {
            $missatge = '';
            require dirname(__DIR__, 2) . '/templates/mail/discount-validation/payment-instructions.php';
            $paymentInstructions = strtr($missatge, [
                '[URL_PAGAMENT]' => $e($paymentUrl), '[TITOL]' => $e($data['course_title']),
                '[CODI_CURS]' => $e($data['course_code']), '[MES]' => $e($data['course_month'] ?? ''),
            ]);
        }
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/templates/mail/discount-validation/enrollment.php';
            $html = (string)ob_get_clean();
        } catch (\Throwable $error) {
            ob_end_clean();
            throw $error;
        }
        // The HTML button deliberately hides the long token URL. Its exact
        // HTTPS destination must still appear in the real text/plain part.
        $plainSource = $html;
        if ($paymentInstructions !== '' && $paymentUrl !== null) {
            $plainSource = str_replace(
                '<!-- PAYMENT_URL_TEXT_FALLBACK -->',
                '<p>Enllaç de pagament amb targeta: ' . $e($paymentUrl) . '</p>',
                $plainSource
            );
        }
        $text = html_entity_decode(strip_tags(str_replace(
            ['</p>', '</li>', '<br>', '<br />', '</div>', '</td>', '</tr>', '</table>'],
            ["\n\n", "\n", "\n", "\n", "\n", "\n", "\n", "\n"], $plainSource
        )), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return [
            'to' => $role === 'ALUMNE' ? $student : $copy,
            'to_name' => $role === 'ALUMNE' ? $name : 'PrisMa Secretaria',
            'reply_to' => $role === 'ALUMNE' ? $secretary : $student,
            'reply_to_name' => $role === 'ALUMNE' ? $secretaryName : $name,
            'subject' => $subject, 'html' => $html, 'text' => trim($text), 'attachments' => [],
        ];
    }

    public static function dates(string $start, string $end): string
    {
        $months = [1=>'gener','febrer','març','abril','maig','juny','juliol','agost','setembre','octubre','novembre','desembre'];
        $a = \DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        $b = \DateTimeImmutable::createFromFormat('!Y-m-d', $end);
        if (!$a || !$b || $a->format('Y-m-d') !== $start || $b->format('Y-m-d') !== $end || $b < $a) {
            throw SifException::conflict('Enrollment validation notice dates invalid');
        }
        $month = static fn(\DateTimeImmutable $d): string =>
            (in_array((int)$d->format('n'), [4,8,10], true) ? "d’" : 'de ') . $months[(int)$d->format('n')];
        $from = in_array((int)$a->format('j'), [1,11], true) ? 'de l’' : 'del ';
        $to = in_array((int)$b->format('j'), [1,11], true) ? 'a l’' : 'al ';
        $left = $from . $a->format('j');
        if ($a->format('Y-m') !== $b->format('Y-m')) $left .= ' ' . $month($a);
        if ($a->format('Y') !== $b->format('Y')) $left .= ' de ' . $a->format('Y');
        return $left . ' ' . $to . $b->format('j') . ' ' . $month($b) . ' de ' . $b->format('Y');
    }

    private static function amount(int $cents): string
    {
        return (string)intdiv($cents, 100) . ($cents % 100 === 0 ? '' : ',' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT));
    }

    private static function courseAlert(string $html): string
    {
        $html = strip_tags($html, '<p><br><strong><b><em><i><ul><ol><li><a>');
        return preg_replace_callback('/<([a-z]+)\b([^>]*)>/i', static function (array $m): string {
            $tag = strtolower($m[1]);
            if ($tag !== 'a') return '<' . $tag . '>';
            if (preg_match('/\bhref\s*=\s*(["\'])(.*?)\1/is', $m[2], $link)
                && filter_var($link[2], FILTER_VALIDATE_URL) && str_starts_with($link[2], 'https://')) {
                return '<a href="' . htmlspecialchars($link[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
            }
            return '<a>';
        }, $html) ?? '';
    }
}
