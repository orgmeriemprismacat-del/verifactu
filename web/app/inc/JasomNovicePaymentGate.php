<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


/**
 * Legacy gateway-side guard for UC-111.
 *
 * Call BEFORE building the Redsys form, including for direct POSTs to the
 * checkout page. Reads the enrollment/novice decision from the database:
 * browser-supplied course codes, prices or validation flags never authorize
 * payment. This guard is NOT the full signed SIF payment-intent service.
 */
final class JasomNovicePaymentGate
{
    public static function assertCanPrepare(mysqli|WebReadOnlySession $db, array $post): array
    {
        $idpag = trim((string) ($post['idPag'] ?? ''));
        if ($idpag === '' || !ctype_digit($idpag) || (int) $idpag < 1) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }

        // A CURS checkout must never rebind one durable IDPAG to a different
        // enrollment, including a sibling now marked inactive. PACK/GRUP
        // shared-order flows are separate. This is a read-only guard.
        $stmt = $db->prepare(
            "SELECT i.ID, i.CURS, c.NOM_CURS, i.A_PAGAR, i.PAGAMENT, i.FRACCIONAT, i.TIPUS_DESC, i.VALID_DESC, r.ID, r.VALIDAT
             FROM inscripcions i
             LEFT JOIN recent_titulat r ON r.ID_INSC = i.ID
             LEFT JOIN curs c ON c.ANY = i.ANY AND c.MES = i.MES AND c.CURS = i.CURS
             WHERE i.IDPAG = ?
               AND i.`INSC CURS` IN ('0', '1', 'M')
               AND (i.TIPUS_INSC IS NULL OR i.TIPUS_INSC <> 'T')
               AND NOT EXISTS (
                   SELECT 1 FROM inscripcions other
                   WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID
                      AND other.`INSC CURS` IN ('0', '1', 'M')
               )
             LIMIT 2"
        );
        $stmt->bind_param('s', $idpag);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows !== 1) {
            $stmt->close();
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }

        $stmt->bind_result($enrollmentId, $courseCode, $courseTitle, $coursePrice, $alreadyPaid, $fractional, $discountType, $discountStatus, $noviceRowId, $noviceDecision);
        $stmt->fetch();
        $stmt->close();

        $uc019Offer = null;$uc020bOffer=null;
        if (in_array((int) $discountType, [0, 1], true)
            && (int) $discountStatus === 2) {
            // Browser-side read-only preflight only; no denial can enter
            // LEGACY TPV. SIF makes the final actor-bound COMMITTED decision
            // and invoice/ledger checks before creating the bank intent.
            require_once PrismaWebLayout::path('inc/Uc019DeniedWebOfferGuard.php');
            require_once PrismaWebLayout::path('inc/Uc020bDeniedWebOfferGuard.php');
            $uc020bOffer=Uc020bDeniedWebOfferGuard::find($db,(int)$enrollmentId,(int)$idpag,(int)$discountType,$coursePrice);
            if($uc020bOffer===null)$uc019Offer = Uc019DeniedWebOfferGuard::assertFrozenWebOffer(
                $db, (int) $enrollmentId, (int) $idpag,
                (int) $discountType, $coursePrice
            );
        }

        return self::authorizeEnrollment([
            'enrollment_id' => $enrollmentId,
            'course_code' => $courseCode,
            'course_title' => $courseTitle,
            'course_price' => $coursePrice,
            'already_paid' => $alreadyPaid,
            'fractional' => (int) $fractional,
            'discount_type' => (int) $discountType,
            'discount_status' => $discountStatus,
            'uc019_denied_web_offer' => $uc019Offer,
            'uc020b_denied_web_offer' => $uc020bOffer,
            'novice_row_present' => $noviceRowId !== null,
            'novice_decision' => $noviceDecision,
        ], $post);
    }

    /** Pure policy for deterministic unit tests; only DB-fetched values qualify. */
    public static function authorizeEnrollment(array $enrollment, array $post): array
    {
        $idpag = trim((string) ($post['idPag'] ?? ''));
        if ($idpag === '' || !ctype_digit($idpag) || (int) $idpag < 1) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }
        $courseCode = (string) ($enrollment['course_code'] ?? '');
        $courseTitle = trim((string) ($enrollment['course_title'] ?? ''));
        if ($courseCode === '' || $courseTitle === '') {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }
        $noviceDecision = $enrollment['novice_decision'] ?? null;
        if ($courseCode === 'JASOM' && ($enrollment['novice_row_present'] ?? false)) {
            // 0 = waiting for the secretary; 1 = approved; 2 = denied.
            // A null/unknown value on an existing row is NOT a denial.
            if (!in_array((string) $noviceDecision, ['1', '2'], true)) {
                throw new RuntimeException('NOVICE_REVIEW_PENDING');
            }
        }

        $total = self::cents((string) ($enrollment['course_price'] ?? ''));
        $paid = self::cents((string) ($enrollment['already_paid'] ?? '0.00'));
        $requestedRaw = trim(str_replace(',', '.', (string) ($post['importPagare'] ?? '')));
        $requested = self::cents($requestedRaw);
        $pending = $total - $paid;
        $fractional = (int) ($enrollment['fractional'] ?? 0) === 1;
        $discountType = (int) ($enrollment['discount_type'] ?? 0);
        $discountStatus = (int) ($enrollment['discount_status'] ?? 1);

        // UC-019: TIPUS_DESC=4 is never an authorisation by itself.
        // A pending/denied membership cannot reach the legacy or SIF payment
        // form, even by POST without going through the UI. The dedicated
        // reclassified offers are TYPE 0/1 with independent frozen proof.
        if ($discountType === 4
            && !in_array($enrollment['discount_status'] ?? null, [1, '1'], true)) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }

        // UC-116: only the server-read, explicit approval permits preparing
        // a documentary discount payment. Missing/denied/unknown is blocked.
        if (in_array($discountType, [5, 6, 7, 8], true)
            && !in_array($enrollment['discount_status'] ?? null, [1, '1'], true)) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }

        // UC-020 / #655: validated Alumne PrisMa may be fractional.
        // The SIF intent/settlement layer enforces coverage and confirmed balance.
        $deniedOffer = $enrollment['uc019_denied_web_offer'] ?? null;
        $deniedUsoc = in_array($discountType, [0, 1], true)
            && $discountStatus === 2;
        $deniedUsocVerified = $deniedUsoc && is_array($deniedOffer)
            && ($deniedOffer['source'] ?? null) === 'WEB_DENIAL_PREVIEW_ONLY'
            && ($deniedOffer['target_type'] ?? null) === $discountType
            && ($deniedOffer['amount'] ?? null) === self::amount($total);
        $documentaryOffer=$enrollment['uc020b_denied_web_offer']??null;
        $documentaryDeniedVerified=$deniedUsoc&&is_array($documentaryOffer)
            &&($documentaryOffer['source']??null)==='UC020B_WEB_DENIAL_PREVIEW_ONLY'
            &&($documentaryOffer['target_type']??null)===$discountType
            &&($documentaryOffer['amount']??null)===self::amount($total);
        $deniedVerified=$deniedUsocVerified||$documentaryDeniedVerified;
        // UC-019 is forbidden on the old TPV, and a browser POST cannot
        // invent this marker: assertCanPrepare derives it from the WEB
        // immutable offer after the DEV/SIF-only gates and exact amount.
        if ($deniedUsoc && !$deniedVerified) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }
        if ($discountType === 1 && $discountStatus !== 1 && !$deniedVerified) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }

        if ($total <= 0 || $paid < 0 || $paid >= $total || $requested <= 0
            || $requested > $pending
        ) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }
        if (!$fractional && $requested !== $pending) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }

        // Prevent a tampered enrollment ID/course code in the checkout POST
        // from being used to set a different payment callback destination.
        if (isset($post['codiCurs']) && (string) $post['codiCurs'] !== (string) $courseCode) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }

        return [
            'idpag' => $idpag,
            'enrollment_id' => (int) ($enrollment['enrollment_id'] ?? 0),
            'course_code' => (string) $courseCode,
            'course_title' => $courseTitle,
            'total_amount' => self::amount($total),
            'already_paid_amount' => self::amount($paid),
            'payment_amount' => self::amount($requested),
            'fractional' => $fractional,
            'discount_type' => $discountType,
            'discount_status' => $discountStatus,
            'uc019_denied_offer' => $deniedUsocVerified ? $deniedOffer : null,
            'uc020b_denied_offer' => $documentaryDeniedVerified ? $documentaryOffer : null,
            'novice_decision' => $noviceDecision === null ? null : (int) $noviceDecision,
        ];
    }

    private static function cents(string $value): int
    {
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value)) {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }

        [$euros, $decimal] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($decimal, 2, '0');
    }

    private static function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
