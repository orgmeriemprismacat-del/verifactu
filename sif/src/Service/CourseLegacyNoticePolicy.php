<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * The original realitzaPagamentAutomatic.php sends several DIFFERENT notices.
 * This pure role registry never sends SMTP or stores secrets. The payer's own
 * accepted fiscal email is owned by COURSE_PAYMENT_CONFIRMED (not repeated).
 */
final class CourseLegacyNoticePolicy
{
    private const ACCEPTED = [
        'COURSE_TPV_GESTIO' => ['GESTIO', 'gestio@prisma.cat'],
        'COURSE_TPV_SUPORT' => ['SUPORT', 'suport.informatic@prisma.cat'],
        'COURSE_TPV_RESGUARD' => ['RESGUARD', 'resguard.gestio@formacio.prisma.cat'],
    ];
    private const DEBT = ['COURSE_TPV_MOROSITAT' => ['SECRETARIA', 'secretaria@prisma.cat']];
    private const DENIED = [
        'COURSE_TPV_DENEGAT_GESTIO' => ['GESTIO', 'gestio@prisma.cat'],
        'COURSE_TPV_DENEGAT_RESGUARD' => ['RESGUARD', 'resguard.gestio@formacio.prisma.cat'],
        'COURSE_TPV_DENEGAT_COMPRADOR' => ['COMPRADOR', null],
    ];

    /** @return list<string> */
    public static function acceptedCodes(): array
    {
        return array_keys(self::ACCEPTED + self::DEBT);
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::ACCEPTED + self::DEBT + self::DENIED);
    }

    public static function eventFor(string $code): string
    {
        if (isset(self::ACCEPTED[$code]) || isset(self::DEBT[$code])) return 'ACCEPTED';
        if (isset(self::DENIED[$code])) return 'DENIED';
        throw SifException::validation('Unsupported legacy course notice');
    }

    /** @return array{type:string,email:string} */
    public static function recipient(string $code, array $signedSnapshot): array
    {
        $entry = (self::ACCEPTED + self::DEBT + self::DENIED)[$code] ?? null;
        if (!is_array($entry)) throw SifException::validation('Legacy course notice role invalid');
        [$type, $address] = $entry;
        if ($address === null) {
            // The rejected payment has no fiscal invoice/CHARGE. The original
            // buyer's email is the frozen enrollment contact, never a live WEB
            // lookup or untrusted request parameter.
            $address = $signedSnapshot['inscription']['CORREU'] ?? null;
        }
        if (!is_string($address)) throw SifException::conflict('Legacy course recipient unavailable');
        $address = strtolower(trim($address));
        if (strlen($address) > 190 || !filter_var($address, FILTER_VALIDATE_EMAIL)
            || strpbrk($address, "\r\n") !== false) {
            throw SifException::conflict('Legacy course recipient invalid');
        }
        return ['type' => $type, 'email' => $address];
    }

    public static function debtPaid(array $signedSnapshot, array $sourcePayload): bool
    {
        $originalStatus = $signedSnapshot['inscription']['INSC CURS'] ?? null;
        if ($originalStatus !== 'M') return false;
        if (($sourcePayload['payment_status'] ?? null) !== 'PAID') return false;
        return ($sourcePayload['remaining_after'] ?? null) === '0.00';
    }

    /** @return list<string> */
    public static function forAccepted(array $signedSnapshot, array $payload): array
    {
        $codes = array_keys(self::ACCEPTED);
        // The canonical payment mail now sends its mandatory archive copy
        // in the SAME SMTP transaction. Do not also enqueue a separate
        // accepted RESGUARD message through the legacy staff-notice planner.
        // Denied payments keep their own independent recipient policy.
        if (PaymentResguardCopyPolicy::shouldArchive(
            (string) getenv('SIF_ENV'), true
        )) {
            $codes = array_values(array_diff($codes, ['COURSE_TPV_RESGUARD']));
        }
        if (self::debtPaid($signedSnapshot, $payload)) {
            $codes[] = 'COURSE_TPV_MOROSITAT';
        }
        return $codes;
    }

    /** @return list<string> */
    /**
     * Only an unequivocal signed, final Redsys payment refusal may produce a
     * "payment denied" mail. Intermediate 3DS (8210/8220/9997-9999),
     * completed non-payment operations (0300/0400/0481/0900), and merchant
     * or gateway technical failures do not establish a bank denial.
     *
     * This predicate is NOT a signature check: callers must also verify
     * canonical signed callback custody, amount, identity and no CHARGE.
     */
    public static function isFinalPaymentDenialCode(mixed $response): bool
    {
        if (!is_string($response) || preg_match('/^[0-9]{1,4}$/D', $response) !== 1) {
            return false;
        }
        $code = (int) $response;
        return ($code >= 101 && $code <= 299)
            || in_array($code, [9754, 9915], true);
    }

    /**
     * CURS DEV bank-retirement eligibility, deliberately separate from the
     * legacy denied-email predicate: do not expand SMTP behaviour as part of
     * payment retry. A signed callback with STATUS=ERROR is NOT by itself proof
     * of a definitive refusal (3DS, duplicated order and gateway errors also
     * arrive as non-zero Ds_Response).
     *
     * The numeric 0101-0299 family covers card/issuer denials. Redsys also
     * documents terminal refusals under 9xxx; enumerate only outcomes known
     * to be refused/cancelled, NOT every 9xxx error. Unknown codes remain in
     * review until their bank disposition is documented and verified.
     *
     * This predicate NEVER authorises retirement on its own: a unique,
     * signature-valid notification + immutable evidence, same frozen amount,
     * currency, terminal and four empty money/queue/fiscal sources remain
     * required inside the enrollment/order locks.
     */
    public static function isVerifiedFinalUnpaidResponseForRetry(mixed $response): bool
    {
        if (!is_string($response) || preg_match('/^[0-9]{1,4}$/D', $response) !== 1) {
            return false;
        }
        if (self::isFinalPaymentDenialCode($response)) {
            return true;
        }
        return in_array((int) $response, [
            9064, // Invalid card digits: not authorized
            9078, // Operation not permitted for this card
            9093, // Card does not exist
            9094, // International processor refused
            9104, // Cardholder not enabled for secure authentication
            9218, // Merchant does not accept secure operations on this entry
            9253, // Card check-digit failed
            9256, // Merchant cannot preauthorize
            9257, // Card does not allow preauthorization
            9261, // Operation stopped by Redsys restrictions
            9600, // Issuer cannot authenticate (AReq N)
            9601, // Issuer rejected authentication (AReq R)
            9651, // Required SCA could not be performed
            9653, // Authentication rejected
            9671, // TRA Lynx denial
            9672, // Authentication blocked after three attempts
            9673, // Customer cancelled the operation
            9675, // Payer rejected charge
            9676, // Processor rejected operation
            9677, // Insufficient balance
            9680, // 3DS authentication failure without fallback
            9885, // Operation rejected by anti-repeat controls
        ], true);
    }

    public static function forDenied(): array
    {
        return array_keys(self::DENIED);
    }

    public static function key(string $code, string $order): string
    {
        if (!in_array($code, self::codes(), true)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw SifException::validation('Invalid legacy notice idempotency key');
        }
        return 'NOTIFY|COURSE_LEGACY|' . $code . '|ORDER:' . $order;
    }

    /**
     * A local SIF/MySQL wall-clock cutoff is mandatory for the DEV migration.
     * Invalid calendar dates must not silently roll over to a different day.
     */
    public static function validCutoff(string $cutoff): bool
    {
        if (preg_match(
            '/^20\d\d-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01]) (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',
            $cutoff
        ) !== 1) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s', $cutoff, new \DateTimeZone('Europe/Madrid')
        );
        return $date instanceof \DateTimeImmutable
            && $date->format('Y-m-d H:i:s') === $cutoff;
    }

    /**
     * The original notification and payment intent must both be created
     * on/after cutoff, including in a late mail-recovery attempt.
     */
    public static function createdAfterCutoff(mixed $createdAt, string $cutoff): bool
    {
        return self::validCutoff($cutoff)
            && is_string($createdAt)
            && preg_match(
                '/^20\d\d-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01]) (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?$/D',
                $createdAt
            ) === 1
            && substr($createdAt, 0, 19) >= $cutoff;
    }

    /**
     * The existing WEB runtime already owns WEB_DEV_SMTP_MODE and its QA
     * recipient. PAY/SIF never includes WEB's host-locked bootstrap, but its
     * shared private runtime loader can expose these existing nonsecret
     * settings. When provided, DEV's WEB mail policy must not be contradicted
     * by the separate SIF worker.
     *
     * Empty WEB mode means there is no shared policy to reconcile; the
     * original strict SIF QA recipient guard remains mandatory.
     */
    public static function smtpRecipientPolicyReady(): bool
    {
        if (getenv('SIF_ENV') === 'preproduction') {
            // Historical flag name also covers real PRE recipients. It is
            // private to this PRE runtime and never enables production AEAT.
            return getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') === '1';
        }
        if (getenv('SIF_ENV') !== 'development') return false;
        $qa = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
        return filter_var($qa, FILTER_VALIDATE_EMAIL) !== false
            && strpbrk($qa, "\r\n") === false
            && self::webRuntimeQaCompatible(
                getenv('WEB_DEV_SMTP_MODE'), getenv('WEB_DEV_SMTP_TEST_RECIPIENT'), $qa
            );
    }

    public static function webRuntimeQaCompatible(
        mixed $webMode, mixed $webRecipient, mixed $sifRecipient
    ): bool {
        $mode = is_string($webMode) ? strtolower(trim($webMode)) : '';
        if ($mode === '') return true;
        if ($mode !== 'redirect') return false;
        if (!is_string($webRecipient) || !is_string($sifRecipient)) return false;
        $web = strtolower(trim($webRecipient));
        $sif = strtolower(trim($sifRecipient));
        foreach ([$web, $sif] as $email) {
            if ($email === '' || strlen($email) > 254
                || filter_var($email, FILTER_VALIDATE_EMAIL) === false
                || preg_match('/[\x00-\x1f\x7f]/D', $email) === 1) {
                return false;
            }
        }
        // Compare only in memory. Never return/log either address.
        return hash_equals($web, $sif);
    }

    public static function isValidMoney(mixed $amount): bool
    {
        return (is_string($amount) || is_int($amount))
            && preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', (string) $amount) === 1;
    }

    public static function cents(mixed $value): int
    {
        if (!self::isValidMoney($value)) {
            throw SifException::validation('Invalid immutable course notice amount');
        }
        [$whole,$part] = array_pad(explode('.', (string) $value, 2),2,'');
        return (int)$whole*100+(int)str_pad($part,2,'0');
    }
}
