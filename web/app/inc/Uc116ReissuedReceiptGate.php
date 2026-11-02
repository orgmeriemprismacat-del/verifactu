<?php
declare(strict_types=1);

/**
 * Recovered access is authorized only by the existing UC-107 audited portal/
 * secretary reissue. A random V2 bearer with no matching reissue audit cannot
 * replace the original UC-107 requestToken. This class never issues tokens.
 */
final class Uc116ReissuedReceiptGate
{
    /** @return array{capability_hash:string,audit_request_hash:string} */
    public static function authorize(PDO $db, int $enrollmentId, string $v2Token): array
    {
        $environment = (string) (getenv('SIF_ENV') ?: '');
        $ttl = (string) (getenv('WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS') ?: '');
        if (!in_array($environment, ['development','preproduction'], true)
            || getenv('WEB_UC116_REISSUED_RECEIPT_ENABLED') !== '1'
            || getenv('UC107_CONFIRMATION_RECOVERY_ENABLED') !== '1'
            || !preg_match('/^[1-9][0-9]{1,3}$/D', $ttl)
            || (int) $ttl < 60 || (int) $ttl > 900) {
            throw new RuntimeException('UC116_RECOVERED_ACCESS_UNAVAILABLE', 503);
        }
        if ($enrollmentId < 1 || !preg_match('/^uc107v2\.[A-Za-z0-9_-]{39,240}$/D', $v2Token)) {
            throw new RuntimeException('UC116_RECOVERED_ACCESS_INVALID', 403);
        }
        // UTC server clock and existing UC-107 reissue audit. Recheck before
        // and inside the WEB acceptance transaction. No public ID/PII is proof.
        $stmt = $db->prepare(
            'SELECT REQUEST_HASH, CHANNEL, ENROLLMENT_ID, TOKEN_SHA256, ACTOR_ID, VERIFICATION_REF '
            . 'FROM uc107_confirmation_reissue_audit WHERE ENROLLMENT_ID=? AND TOKEN_SHA256=? '
            . "AND CHANNEL IN ('PORTAL','SECRETARIA') "
            . 'AND CREATED_AT >= DATE_SUB(UTC_TIMESTAMP(6), INTERVAL ? SECOND) '
            . 'ORDER BY AUDIT_ID DESC LIMIT 2'
        );
        $tokenHash = hash('sha256', $v2Token);
        $stmt->execute([$enrollmentId, $tokenHash, (int) $ttl]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1) {
            throw new RuntimeException('UC116_RECOVERED_RECEIPT_UNVERIFIED', 403);
        }
        $row = $rows[0];
        if (!in_array((string) ($row['CHANNEL'] ?? ''), ['PORTAL','SECRETARIA'], true)
            || (string) ($row['ENROLLMENT_ID'] ?? '') !== (string) $enrollmentId
            || !preg_match('/^[a-f0-9]{64}$/D', (string) ($row['REQUEST_HASH'] ?? ''))
            || !is_string($row['TOKEN_SHA256'] ?? null)
            || !hash_equals($tokenHash, $row['TOKEN_SHA256'])
            || trim((string) ($row['ACTOR_ID'] ?? '')) === ''
            || trim((string) ($row['VERIFICATION_REF'] ?? '')) === '') {
            throw new RuntimeException('UC116_RECOVERED_RECEIPT_UNVERIFIED', 403);
        }
        return [
            'capability_hash' => hash('sha256', "UC116_REISSUED_V2_ACCEPTANCE\0" . $v2Token),
            'audit_request_hash' => $row['REQUEST_HASH'],
        ];
    }
}
