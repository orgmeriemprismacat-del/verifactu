<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * One negative-payment notification domain: CURS, PACK, GRUP and REGAL.
 * Pure policy: no SMTP, fiscal records, payments or mutable WEB lookups.
 */
final class RedsysDeniedPaymentNoticePolicy
{
    public const GIFT_BUYER = 'GIFT_TPV_DENEGAT_COMPRADOR';
    public const GIFT_RESGUARD = 'GIFT_TPV_DENEGAT_RESGUARD';

    private const ROLES = [
        'REGAL' => [
            self::GIFT_BUYER => ['COMPRADOR', null],
            self::GIFT_RESGUARD => ['RESGUARD', 'resguard.gestio@formacio.prisma.cat'],
        ],
        'CURS' => [
            'COURSE_TPV_DENEGAT_GESTIO' => ['GESTIO', 'gestio@prisma.cat'],
            'COURSE_TPV_DENEGAT_RESGUARD' => ['RESGUARD', 'resguard.gestio@formacio.prisma.cat'],
            'COURSE_TPV_DENEGAT_COMPRADOR' => ['COMPRADOR', null],
        ],
        'PACK' => [
            'PACK_TPV_DENEGAT_GESTIO' => ['GESTIO', 'gestio@prisma.cat'],
            'PACK_TPV_DENEGAT_RESGUARD' => ['RESGUARD', 'resguard.gestio@formacio.prisma.cat'],
            'PACK_TPV_DENEGAT_COMPRADOR' => ['COMPRADOR', null],
        ],
        'GRUP' => [
            'GROUP_TPV_DENEGAT_GESTIO' => ['GESTIO', 'gestio@prisma.cat'],
            'GROUP_TPV_DENEGAT_RESGUARD' => ['RESGUARD', 'resguard.gestio@formacio.prisma.cat'],
            'GROUP_TPV_DENEGAT_RESPONSABLE' => ['RESPONSABLE_GRUP', null],
        ],
    ];

    // Separate opt-in: old CURS/PACK/GRUP cron settings never enable REGAL.
    public static function giftEnabled(): bool
    {
        return (in_array(getenv('SIF_ENV'), ['development','preproduction'], true)
                || (getenv('SIF_ENV') === 'production' && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') === '1'))
            && getenv('SIF_GIFT_DENIED_NOTICE_ENABLED') === '1'
            && getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') === '1'
            && getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') === '1';
    }

    /** Separate production lanes. Enqueue and SMTP authorization cannot cross lanes. */
    public static function productionCommercialReady(bool $send = false): bool
    {
        return TransitionalCronEnvironment::productionMailReady('DENIED', $send);
    }

    public static function giftEnqueueAllowed(): bool
    {
        return self::giftEnabled() && getenv('SIF_GIFT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED') === '1';
    }

    public static function giftSmtpAllowed(): bool
    {
        if (getenv('SIF_ENV') !== 'production') return self::giftEnabled() && self::smtpAllowed();
        return self::giftEnqueueAllowed()
            && getenv('SIF_GIFT_DENIED_NOTICE_SMTP_PROD_ENABLED') === '1'
            && getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1';
    }

    /** @return list<string> */
    public static function types(bool $apply = false, bool $send = false): array
    {
        if (getenv('SIF_ENV') !== 'production') {
            return self::giftEnabled() ? ['REGAL','CURS','PACK','GRUP'] : ['CURS','PACK','GRUP'];
        }
        $types = [];
        if (self::productionCommercialReady($send)
            && (!$apply && !$send || getenv('SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED') === '1')) {
            $types = ['CURS','PACK','GRUP'];
        }
        if ($send ? self::giftSmtpAllowed() : ($apply ? self::giftEnqueueAllowed() : self::giftEnabled())) {
            $types[] = 'REGAL';
        }
        return $types;
    }

    /** @return list<string> */
    public static function codes(bool $send = false): array
    {
        $types = self::types(false, $send);
        return $types === [] ? [] : array_merge(...array_map([self::class,'codesFor'], $types));
    }

    public static function environmentAllowed(): bool
    {
        return in_array(getenv('SIF_ENV'), ['development','preproduction'], true)
            || (getenv('SIF_ENV') === 'production' && self::types() !== []);
    }

    public static function enqueueAllowed(): bool
    {
        return self::environmentAllowed() && (getenv('SIF_ENV') === 'production'
            ? self::types(true) !== []
            : getenv('SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_DEV_ENABLED') === '1');
    }

    public static function smtpAllowed(): bool
    {
        return self::environmentAllowed()
            && getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1'
            && (getenv('SIF_ENV') === 'production'
                ? self::types(false,true) !== []
                : getenv('SIF_PAYMENT_DENIED_NOTICE_SMTP_DEV_ENABLED') === '1'
                    && CourseLegacyNoticePolicy::smtpRecipientPolicyReady());
    }

    public static function sifDatabase(): ?string
    {
        return match (getenv('SIF_ENV')) {
            'development' => 'sif_dev',
            'preproduction' => 'sif_pre',
            'production' => self::environmentAllowed() ? 'factures' : null,
            default => null,
        };
    }

    public static function webDatabases(): array
    {
        return match (getenv('SIF_ENV')) {
            'development' => ['web_dev'],
            'preproduction' => ['web_pre'],
            'production' => (self::productionCommercialReady() || self::giftEnabled()) ? [TransitionalBusinessRuntime::schema('web')] : [],
            default => [],
        };
    }

    public static function giftPayHost(): ?string
    {
        return match (getenv('SIF_ENV')) {
            'development' => 'pay-dev.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat',
            'production' => self::giftEnabled() ? 'pay.prisma.cat' : null,
            default => null,
        };
    }

    /** @return list<string> */
    public static function codesFor(string $type): array
    {
        return array_keys(self::ROLES[$type] ?? []);
    }

    public static function typeFor(string $code): string
    {
        foreach (self::ROLES as $type => $roles) {
            if (isset($roles[$code])) return $type;
        }
        throw SifException::validation('Unknown Redsys denied-payment template');
    }

    public static function key(string $code, string $order): string
    {
        $type = self::typeFor($code);
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw SifException::validation('Invalid Redsys denied-payment order');
        }
        if ($type === 'CURS') {
            // Preserve the existing original CURS keys and avoid any backfill.
            return CourseLegacyNoticePolicy::key($code, $order);
        }
        return 'NOTIFY|REDSYS_DENIED|' . $code . '|ORDER:' . $order;
    }

    /**
     * @return array{type:string,email:string}
     * Requires the IMMUTABLE original SIF intent snapshot, not live WEB data.
     */
    public static function recipient(
        string $code, array $snapshot, int $idpag, string $sourceId
    ): array {
        $sourceType = self::typeFor($code);
        if ($sourceType === 'REGAL') {
            $gift = $snapshot['gift'] ?? null;
            if ($idpag !== 0 || !is_array($gift)
                || !preg_match('/^[1-9][0-9]{0,9}$/D', $sourceId)
                || (string)($gift['ID'] ?? '') !== $sourceId
                || !is_string($gift['MAILC'] ?? null)
                || !self::validEmail($email = strtolower(trim($gift['MAILC'])))) {
                throw SifException::conflict('Denied REGAL buyer identity inconsistent');
            }
            [$role, $fixed] = self::ROLES['REGAL'][$code];
            return ['type'=>$role,'email'=>$fixed ?? $email];
        }
        if ($idpag <= 0
            || (string) ($snapshot['payment']['idpag'] ?? '') !== (string) $idpag) {
            throw SifException::conflict('Denied-payment frozen IDPAG does not match original intent');
        }
        if ($sourceType === 'CURS') {
            if ((string) ($snapshot['inscription']['ID'] ?? '') !== $sourceId) {
                throw SifException::conflict('Denied CURS has a different frozen enrollment');
            }
            return CourseLegacyNoticePolicy::recipient($code, $snapshot);
        }

        [$role, $fixed] = self::ROLES[$sourceType][$code];
        if ($sourceType === 'PACK') {
            $packId = $snapshot['pack']['ID_PACK']
                ?? $snapshot['pack']['id_pack']
                ?? $snapshot['pack']['id']
                ?? null;
            $items = $snapshot['items'] ?? null;
            if ((string) $packId !== $sourceId || !is_array($items)
                || $items === [] || count($items) > 2000) {
                throw SifException::conflict('Denied PACK frozen pack scope is incomplete');
            }
            $contact = null;
            foreach ($items as $item) {
                $enrollment = is_array($item) ? ($item['inscription'] ?? null) : null;
                if (!is_array($enrollment)
                    || !ctype_digit((string) ($enrollment['ID'] ?? ''))
                    || (int) $enrollment['ID'] <= 0
                    || (isset($enrollment['IDPAG'])
                        && (string) $enrollment['IDPAG'] !== (string) $idpag)) {
                    throw SifException::conflict('Denied PACK item ownership inconsistent');
                }
                $email = strtolower(trim((string) ($enrollment['CORREU']
                    ?? $enrollment['correu'] ?? '')));
                if (!self::validEmail($email)
                    || ($contact !== null && !hash_equals($contact, $email))) {
                    throw SifException::conflict('Denied PACK needs one frozen purchaser contact');
                }
                $contact = $email;
            }
            $email = $fixed ?? $contact;
        } else {
            // Group source IDs can contain the frozen paid-before amount.
            if (preg_match('/^IDPAG:' . preg_quote((string) $idpag, '/') .
                '(?:\\|PAID_BEFORE:[0-9]+)?$/D', $sourceId) !== 1) {
                throw SifException::conflict('Denied GRUP does not belong to the original IDPAG');
            }
            // The group responsible is NOT the fiscal invoice recipient and
            // must not be replaced with the first participating student.
            $email = $fixed ?? ($snapshot['responsible']['CORREU'] ?? null);
            $ids = GroupBillingConfirmationPolicy::idsFromSnapshot($snapshot);
            $scope = $snapshot['confirmed_group_scope'] ?? null;
            if (!is_array($scope)
                || (string) ($scope['idpag'] ?? '') !== (string) $idpag
                || ($scope['inscription_ids'] ?? null) !== $ids) {
                throw SifException::conflict('Denied GRUP responsible scope not frozen/confirmed');
            }
        }
        if (!is_string($email)) {
            throw SifException::conflict('Denied-payment recipient unavailable');
        }
        $email = strtolower(trim($email));
        if (!self::validEmail($email)) {
            throw SifException::conflict('Denied-payment recipient invalid');
        }
        return ['type' => $role, 'email' => $email];
    }

    private static function validEmail(string $email): bool
    {
        return $email !== '' && strlen($email) <= 190
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && strpbrk($email, "\r\n\0") === false;
    }

    /** @return array{title:string,label:string} */
    public static function subjectContext(string $type, array $snapshot): array
    {
        if ($type === 'CURS') {
            $title = $snapshot['course']['NOM_CURS'] ?? null;
            $label = 'Curs';
        } elseif ($type === 'PACK') {
            $title = $snapshot['pack']['TITOL'] ?? $snapshot['pack']['titol'] ?? null;
            $label = 'Pack';
        } elseif ($type === 'REGAL') {
            $title = $snapshot['gift']['NOM_CURS'] ?? null;
            $label = 'Curs o val regal';
        } else {
            $title = $snapshot['items'][0]['course']['NOM_CURS'] ?? null;
            $label = 'Inscripció de grup';
        }
        if (!is_string($title) || trim($title) === '' || strlen($title) > 250
            || strpbrk($title, "\r\n\0") !== false) {
            throw SifException::conflict('Denied-payment original commercial title unavailable');
        }
        return ['title' => trim($title), 'label' => $label];
    }

    /**
     * The attempt time displayed in the original WEB email comes from the
     * authenticated Redsys merchant parameters, never from the cron clock.
     * Optional for old receipts that lack a trustworthy date/time pair.
     */
    public static function bankDateTime(array $bank): ?string
    {
        $raw = json_decode((string) ($bank['SIGNED_CALLBACK_JSON'] ?? ''), true);
        $signed = is_array($raw) ? ($raw['redsys']['merchant_parameters'] ?? null) : null;
        if (!is_string($signed) || $signed === '' || strlen($signed) > 16384
            || !is_string($bank['PAYLOAD_HASH'] ?? null)
            || !hash_equals((string) $bank['PAYLOAD_HASH'], hash('sha256', $signed))) {
            return null;
        }
        $encoded = strtr($signed, '-_', '+/');
        $decoded = base64_decode(
            $encoded . str_repeat('=', (4 - strlen($encoded) % 4) % 4), true
        );
        $params = is_string($decoded) ? json_decode($decoded, true) : null;
        if (!is_array($params)
            || (string) ($params['Ds_Order'] ?? '') !== (string) ($bank['DS_ORDER'] ?? '')
            || (string) ($params['Ds_Response'] ?? '') !== (string) ($bank['RESPONSE_CODE'] ?? '')) {
            return null;
        }
        $date = trim((string) ($params['Ds_Date'] ?? ''));
        $hour = trim((string) ($params['Ds_Hour'] ?? ''));
        if (preg_match('/^([0-3][0-9])\/([01][0-9])\/(20[0-9]{2})$/D', $date, $dm) === 1) {
            $day = (int) $dm[1];
            $month = (int) $dm[2];
            $year = (int) $dm[3];
        } elseif (preg_match('/^(20[0-9]{2})-([01][0-9])-([0-3][0-9])$/D', $date, $dm) === 1) {
            $year = (int) $dm[1];
            $month = (int) $dm[2];
            $day = (int) $dm[3];
        } else {
            return null;
        }
        if (!checkdate($month, $day, $year)
            || preg_match('/^([0-2][0-9]):([0-5][0-9])(?::([0-5][0-9]))?$/D', $hour, $tm) !== 1
            || (int) $tm[1] > 23) {
            return null;
        }
        return sprintf('%02d/%02d/%04d %02d:%02d:%02d',
            $day, $month, $year,
            (int) $tm[1], (int) $tm[2], isset($tm[3]) ? (int) $tm[3] : 0
        );
    }

    /** Requires matching authoritative signed notification and journal row. */
    public static function verifyBankRow(array $row): array
    {
        $type = (string) ($row['SOURCE_TYPE'] ?? '');
        $order = (string) ($row['DS_ORDER'] ?? '');
        $response = (string) ($row['RESPONSE_CODE'] ?? '');
        $snapshot = json_decode((string) ($row['SNAPSHOT_JSON'] ?? ''), true);
        $idpag = (string) ($row['IDPAG'] ?? '');
        if ((getenv('SIF_ENV') === 'production' && !in_array($type,self::types(),true))
            || !in_array($type, ['CURS', 'PACK', 'GRUP', 'REGAL'], true)
            || ($type === 'REGAL' && (!self::giftEnabled()
                || !in_array($row['INTENT_STATUS'] ?? null, ['PENDING','CANCELLED'], true)
                || trim((string) ($row['INTENT_TERMINAL'] ?? '')) === ''))
            || !is_array($snapshot)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || ($type === 'REGAL' ? (!array_key_exists('IDPAG',$row) || $row['IDPAG'] !== null) : !preg_match('/^[1-9][0-9]*$/D', $idpag))
            || ($row['BANK_STATUS'] ?? null) !== 'ERROR'
            || (int) ($row['SIGNATURE_VALID'] ?? 0) !== 1
            || !CourseLegacyNoticePolicy::isFinalPaymentDenialCode($response)
            || ($row['EVIDENCE_STATUS'] ?? null) !== 'CAPTURED'
            || !is_string($row['PAYLOAD_HASH'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $row['PAYLOAD_HASH']) !== 1
            || !hash_equals($row['PAYLOAD_HASH'], (string) ($row['EVIDENCE_HASH'] ?? ''))
            || $response !== (string) ($row['EVIDENCE_RESPONSE'] ?? '')
            || (string) ($row['BANK_AMOUNT'] ?? '') !== (string) ($row['EVIDENCE_AMOUNT'] ?? '')
            || ($row['INTENT_CURRENCY'] ?? null) !== 'EUR'
            || (string) ($row['CURRENCY_CODE'] ?? '') !== '978'
            || !RedsysTerminalIdentity::matches($row['TERMINAL'] ?? null, $row['INTENT_TERMINAL'] ?? null)
            || (int) ($row['BANK_ID'] ?? 0) < 1
            || CourseLegacyNoticePolicy::cents($row['EXPECTED_AMOUNT'] ?? null) <= 0
            || CourseLegacyNoticePolicy::cents($row['EXPECTED_AMOUNT'] ?? null)
                !== CourseLegacyNoticePolicy::cents($row['BANK_AMOUNT'] ?? null)
            || CourseLegacyNoticePolicy::cents($row['EXPECTED_AMOUNT'] ?? null)
                !== CourseLegacyNoticePolicy::cents($type === 'REGAL' ? ($snapshot['gift']['IMPORT'] ?? null) : ($snapshot['payment']['amount'] ?? null))
            || ($type !== 'REGAL' && (string) ($snapshot['payment']['idpag'] ?? '') !== $idpag)
        ) {
            throw SifException::conflict('Redsys denial lacks definitive signed, consistent custody');
        }
        // Resolve every role before writing any outbox record.
        foreach (self::codesFor($type) as $code) {
            self::recipient($code, $snapshot, (int) $idpag, (string) $row['SOURCE_ID']);
        }
        return $snapshot;
    }
}
