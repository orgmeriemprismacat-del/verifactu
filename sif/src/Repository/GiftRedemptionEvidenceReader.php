<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

/** UC-018 / #2030: read-only reconciliation, never authorization to redeem. */
final class GiftRedemptionEvidenceReader
{
    public const VERIFIED = 'CONSUMED_VERIFIED';
    public const HISTORICAL = 'HISTORICAL_WEB_ONLY';
    public const REVIEW = 'REVIEW';
    public const NO_EVIDENCE = 'NO_EVIDENCE';
    public const SIF_WITHOUT_WEB = 'SIF_WITHOUT_WEB';
    public const CHANGE_REVIEW = 'CHANGE_REVIEW';
    public const CHANGE_UNVERIFIED = 'CHANGE_UNVERIFIED';
    public const RIGHT_TRANSFERRED = 'RIGHT_TRANSFERRED';
    public const RIGHT_MOVED = 'RIGHT_MOVED';
    private const MAX_CHANGE_DEPTH = 12;
    private const WEB_SCOPE_SQL = "SELECT ID, DNI, TIPUS_INSC FROM inscripcions
        WHERE ID = ? AND TIPUS_INSC IN ('I','R') LIMIT 2";
    private const WEB_LINK_SQL = "SELECT r.ID, r.CODI FROM regal r
        INNER JOIN inscripcions i ON r.USAT = i.ID
        WHERE i.ID = ? AND i.TIPUS_INSC IN ('I','R') LIMIT 2";

    private static function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || !$stmt->execute($params)) throw new \RuntimeException('Gift evidence unavailable');
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** IDs are scoped to a selected enrollment by the authenticated INTRANET caller.
     * Independently check the WEB association, without sending code or personal data.
     */
    public function read(\PDO $web, \PDO $sif, int $enrollment, ?int $gift): string
    {
        if ($enrollment <= 0 || ($gift !== null && $gift <= 0)) throw new \InvalidArgumentException('Invalid gift evidence scope');
        $scope = self::rows($web, self::WEB_SCOPE_SQL, [$enrollment]);
        if (count($scope) !== 1 || trim((string) ($scope[0]['DNI'] ?? '')) === '') return self::REVIEW;
        $legacy = self::rows($web, self::WEB_LINK_SQL, [$enrollment]);
        if ($gift === null) {
            if ($legacy !== []) return self::REVIEW;
            $result = $this->withoutWebLink($web, $sif, $enrollment);
            return $this->webSnapshotUnchanged($web, $enrollment, $scope, $legacy)
                ? $result : self::REVIEW;
        }
        if (count($legacy) !== 1 || (string) $legacy[0]['ID'] !== (string) $gift) return self::REVIEW;
        $code = trim((string) ($legacy[0]['CODI'] ?? ''));
        if ($code === '' || strlen($code) > 200) return self::REVIEW;
        $hash = hash('sha256', $code);
        unset($code);
        // Inspect both directions. An inconsistent origin or destination is not
        // a historic absence; never pick an arbitrary matching entitlement.
        $rows = self::rows($sif, "SELECT e.UUID_ENTITLEMENT, d.UUID_OPERATION AS REDEMPTION_UUID, e.HOLDER_PARTY_KEY,
            e.ENTITLEMENT_TYPE, e.CODE_HASH, e.STATUS AS RIGHT_STATUS,
            e.CONSUMED_AT, p.OPERATION_TYPE AS PURCHASE_TYPE, p.SOURCE_TYPE AS PURCHASE_SOURCE,
            p.SOURCE_ID AS PURCHASE_ID, p.STATUS AS PURCHASE_STATUS,
            d.OPERATION_TYPE AS DEST_TYPE, d.SOURCE_TYPE AS DEST_SOURCE,
            d.SOURCE_ID AS DEST_ID, d.STATUS AS DEST_STATUS,
            d.CLASSIFICATION AS DEST_CLASS, d.CLASSIFICATION_REASON AS DEST_REASON,
            (SELECT COUNT(*) FROM commercial_operation_party cp
                WHERE cp.UUID_OPERATION = d.UUID_OPERATION AND cp.PARTY_ROLE = 'PARTICIPANT') AS PARTY_COUNT,
            (SELECT COUNT(*) FROM commercial_operation_party cp
                WHERE cp.UUID_OPERATION = d.UUID_OPERATION AND cp.PARTY_ROLE = 'PARTICIPANT'
                  AND cp.PARTY_KEY = e.HOLDER_PARTY_KEY) AS HOLDER_MATCH,
            (SELECT COUNT(*) FROM commercial_entitlement_event ev
                WHERE ev.UUID_ENTITLEMENT = e.UUID_ENTITLEMENT AND ev.UUID_OPERATION = d.UUID_OPERATION
                  AND ev.ACTION = 'CONSUME' AND ev.RESULT = 'SUCCESS' AND ev.TO_STATUS = 'CONSUMED') AS CONSUME_COUNT
            FROM commercial_entitlement e
            LEFT JOIN commercial_operation p ON p.UUID_OPERATION = e.ORIGIN_UUID_OPERATION
            LEFT JOIN commercial_operation d ON d.UUID_OPERATION = e.CONSUMED_UUID_OPERATION
            WHERE e.CODE_HASH = ? OR (p.SOURCE_TYPE = 'REGAL' AND p.SOURCE_ID = ?)
               OR (d.SOURCE_TYPE = 'INSCRIPCIO' AND d.SOURCE_ID = ?) LIMIT 2",
            [$hash, (string) $gift, (string) $enrollment]);
        $dest = self::rows($sif, "SELECT UUID_OPERATION FROM commercial_operation
            WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?
              AND CLASSIFICATION_REASON = 'GIFT_REDEMPTION' LIMIT 2", [(string) $enrollment]);
        // A purchase operation without an entitlement is an incomplete SIF
        // origin, not evidence that the gift predates SIF.
        $purchase = self::rows($sif, "SELECT UUID_OPERATION FROM commercial_operation
            WHERE SOURCE_TYPE = 'REGAL' AND SOURCE_ID = ? LIMIT 2", [(string) $gift]);
        $result = self::classify($rows, count($dest), $gift, $enrollment, $hash, count($purchase));
        if(count($rows)===1&&(int)($rows[0]['DEST_ID']??0)>0
            &&($rows[0]['CODE_HASH']??null)===$hash&&(string)($rows[0]['PURCHASE_ID']??'')===(string)$gift) {
            $r=$rows[0];$original=(int)$r['DEST_ID'];
            try{
                $journal=GiftRightTransferJournal::read($sif,$gift,$original,$r['UUID_ENTITLEMENT']);
                if($journal['pending']!==null||\Prisma\Sif\Service\GiftRightCourseChange::pending($sif,$gift,$journal)!==null) $result=self::CHANGE_UNVERIFIED;
                elseif($journal['last_ack']!==null){
                    $last=end($journal['requests']);$proof=$last['prepare']['scope'];
                    $originCount=count(self::rows($sif,"SELECT UUID_OPERATION FROM commercial_operation
                        WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? AND CLASSIFICATION_REASON='GIFT_REDEMPTION' LIMIT 2",[(string)$original]));
                    $typedSql="SELECT DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT FROM inscripcions WHERE ID=? LIMIT 2";
                    $typed=self::rows($web,$typedSql,[$enrollment]);
                    if(count($typed)!==1)return self::CHANGE_UNVERIFIED;
                    $identity=\Prisma\Sif\Service\GiftRedemptionDocumentIdentity::fromRow($typed[0]);
                    $party=self::rows($sif,"SELECT PARTY_KEY,NIF_CIF,SNAPSHOT_JSON FROM commercial_operation_party
                        WHERE UUID_OPERATION=? AND PARTY_ROLE='PARTICIPANT' LIMIT 2",[$r['REDEMPTION_UUID']]);
                    $result=$journal['current']===$enrollment&&$dest===[]&&$proof['redemption']===$r['REDEMPTION_UUID']
                        &&$proof['code_hash']===$hash&&$proof['identity_hash']===hash('sha256',\Prisma\Sif\Service\GiftRedemptionDocumentIdentity::verificationKey($identity))
                        &&count($party)===1&&\Prisma\Sif\Service\GiftRedemptionDocumentIdentity::matchesStoredParty($identity,$party[0],$r['HOLDER_PARTY_KEY'])
                        &&self::classify($rows,$originCount,$gift,$original,$hash,count($purchase))===self::VERIFIED
                        &&self::rows($web,$typedSql,[$enrollment])===$typed
                        ?self::RIGHT_TRANSFERRED:self::CHANGE_UNVERIFIED;
                }
            }catch(\DomainException|\JsonException|\Prisma\Sif\Exception\SifException $ex){$result=self::CHANGE_UNVERIFIED;}
            if(in_array($result,[self::RIGHT_TRANSFERRED,self::CHANGE_UNVERIFIED],true))
                return $this->webSnapshotUnchanged($web,$enrollment,$scope,$legacy)?$result:self::REVIEW;
        }
        if ($result !== self::VERIFIED) {
            $change = $this->inspectChangeAncestry($web, $sif, $enrollment);
            if ($change !== self::NO_EVIDENCE) $result = $change;
        }
        return $this->webSnapshotUnchanged($web, $enrollment, $scope, $legacy)
            ? $result : self::REVIEW;
    }

    /** Recheck after every SIF/ancestry read, including the no-link path.
     * The exact WEB identity, type and raw code must remain unchanged.
     * No snapshot values leave this reader; this is not a distributed lock.
     */
    private function webSnapshotUnchanged(\PDO $web, int $enrollment, array $scope, array $links): bool
    {
        $currentScope = self::rows($web, self::WEB_SCOPE_SQL, [$enrollment]);
        $currentLinks = self::rows($web, self::WEB_LINK_SQL, [$enrollment]);
        return $currentScope === $scope && $currentLinks === $links;
    }

    /** Positive indication only. No rights/credentials or other enrollment IDs leave SIF. */
    private static function hasDirectSifEvidence(\PDO $sif, int $enrollment): bool
    {
        $rows = self::rows($sif, "SELECT d.UUID_OPERATION FROM commercial_operation d
            WHERE d.SOURCE_TYPE = 'INSCRIPCIO' AND d.SOURCE_ID = ?
            AND (d.CLASSIFICATION_REASON = 'GIFT_REDEMPTION'
                OR EXISTS (SELECT 1 FROM commercial_entitlement e
                    WHERE e.ENTITLEMENT_TYPE = 'GIFT' AND e.CONSUMED_UUID_OPERATION = d.UUID_OPERATION))
            LIMIT 1", [(string) $enrollment]);
        return $rows !== [];
    }

    private function withoutWebLink(\PDO $web, \PDO $sif, int $enrollment): string
    {
        if (self::hasDirectSifEvidence($sif, $enrollment)){
            $rights=self::rows($sif,"SELECT e.UUID_ENTITLEMENT,p.SOURCE_ID AS GIFT_ID
                FROM commercial_entitlement e JOIN commercial_operation d ON d.UUID_OPERATION=e.CONSUMED_UUID_OPERATION
                JOIN commercial_operation p ON p.UUID_OPERATION=e.ORIGIN_UUID_OPERATION
                WHERE e.ENTITLEMENT_TYPE='GIFT' AND d.SOURCE_TYPE='INSCRIPCIO' AND d.SOURCE_ID=?
                AND p.SOURCE_TYPE='REGAL' LIMIT 2",[(string)$enrollment]);
            if(count($rights)===1){
                try{
                    $id=(int)$rights[0]['GIFT_ID'];
                    $journal=GiftRightTransferJournal::read($sif,$id,$enrollment,$rights[0]['UUID_ENTITLEMENT']);
                    if($journal['pending']!==null||\Prisma\Sif\Service\GiftRightCourseChange::pending($sif,$id,$journal)!==null)return self::CHANGE_UNVERIFIED;
                    if($journal['last_ack']!==null&&$journal['current']!==$enrollment){
                        $linked=self::rows($web,'SELECT CODI FROM regal WHERE ID=? AND USAT=? LIMIT 2',[$id,$journal['current']]);
                        $last=end($journal['requests']);
                        return count($linked)===1&&hash('sha256',(string)$linked[0]['CODI'])===$last['prepare']['scope']['code_hash']
                            ?self::RIGHT_MOVED:self::CHANGE_UNVERIFIED;
                    }
                }catch(\DomainException|\JsonException){return self::CHANGE_UNVERIFIED;}
            }
            return self::SIF_WITHOUT_WEB;
        }
        return $this->inspectChangeAncestry($web, $sif, $enrollment);
    }

    /** A course change does not transfer the original right or make a second
     * enrollment a redemption. Walk a bounded, unique completed chain only;
     * ambiguous/unfinished/missing identity evidence must never certify a gift.
     */
    private function inspectChangeAncestry(\PDO $web, \PDO $sif, int $enrollment): string
    {
        $seen = [$enrollment => true];
        $cursor = $enrollment;
        for ($depth = 0; $depth < self::MAX_CHANGE_DEPTH; ++$depth) {
            $events = self::rows($sif, "SELECT SOURCE_ENROLLMENT_ID, STATUS, ACADEMIC_COMPLETED_AT
                FROM course_change_event WHERE TARGET_ENROLLMENT_ID = ? LIMIT 2", [$cursor]);
            if ($events === []) return self::NO_EVIDENCE;
            $source = self::changePredecessor($events, $seen);
            if ($source === null) return self::CHANGE_UNVERIFIED;
            // Do not infer identity from IDPAG or notes; compare the actual
            // original and selected enrollment in WEB, with no identity output.
            $same = self::rows($web, "SELECT a.ID FROM inscripcions a
                INNER JOIN inscripcions b ON BINARY a.DNI = BINARY b.DNI
                WHERE a.ID = ? AND b.ID = ? AND TRIM(a.DNI) <> '' LIMIT 2",
                [$source, $enrollment]);
            if (count($same) !== 1) return self::CHANGE_UNVERIFIED;
            $links = self::rows($web, "SELECT ID FROM regal WHERE USAT = ? LIMIT 2", [$source]);
            if (count($links) > 1) return self::CHANGE_UNVERIFIED;
            if ($links !== [] || self::hasDirectSifEvidence($sif, $source)) return self::CHANGE_REVIEW;
            $seen[$source] = true;
            $cursor = $source;
        }
        return self::CHANGE_UNVERIFIED;
    }

    public static function changePredecessor(array $events, array $seen): ?int
    {
        if (count($events) !== 1) return null;
        $event = $events[0];
        $raw = $event['SOURCE_ENROLLMENT_ID'] ?? null;
        if ((!is_int($raw) && !is_string($raw)) || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $raw) !== 1
            || (int) $raw > 2147483647 || isset($seen[(int) $raw])
            || ($event['STATUS'] ?? null) !== 'COMPLETED' || empty($event['ACADEMIC_COMPLETED_AT'])) return null;
        return (int) $raw;
    }

    public static function classify(array $rows, int $destinationCount, int $gift, int $enrollment, string $hash, int $purchaseCount): string
    {
        if ($rows === [] && $destinationCount === 0 && $purchaseCount === 0) return self::HISTORICAL;
        if (count($rows) !== 1 || $destinationCount !== 1 || $purchaseCount !== 1) return self::REVIEW;
        $r = $rows[0];
        return ($r['ENTITLEMENT_TYPE'] ?? null) === 'GIFT'
            && hash_equals($hash, (string) ($r['CODE_HASH'] ?? ''))
            && ($r['RIGHT_STATUS'] ?? null) === 'CONSUMED'
            && !empty($r['CONSUMED_AT'])
            && ($r['PURCHASE_TYPE'] ?? null) === 'GIFT_PURCHASE'
            && ($r['PURCHASE_SOURCE'] ?? null) === 'REGAL'
            && (string) ($r['PURCHASE_ID'] ?? '') === (string) $gift
            && in_array($r['PURCHASE_STATUS'] ?? null, ['PAID','INVOICED','COMPLETED'], true)
            && ($r['DEST_TYPE'] ?? null) === 'ENROLLMENT'
            && ($r['DEST_SOURCE'] ?? null) === 'INSCRIPCIO'
            && (string) ($r['DEST_ID'] ?? '') === (string) $enrollment
            && ($r['DEST_STATUS'] ?? null) === 'COMPLETED'
            && ($r['DEST_CLASS'] ?? null) === 'NON_BILLABLE'
            && ($r['DEST_REASON'] ?? null) === 'GIFT_REDEMPTION'
            && (int) ($r['PARTY_COUNT'] ?? 0) === 1
            && (int) ($r['HOLDER_MATCH'] ?? 0) === 1
            && (int) ($r['CONSUME_COUNT'] ?? 0) === 1
            ? self::VERIFIED : self::REVIEW;
    }
}
