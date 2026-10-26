<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** A server-created capability: immutable commercial row + exact locked WEB source.
 * Its constructor is private so the owner entrypoint never accepts browser arrays.
 */
final class Uc130CourseCheckoutContext
{
    private function __construct(
        private readonly \PDO $commercial,
        private readonly \PDO $web,
        private readonly array $trustedContext,
        private readonly array $trustedInput
    ) {}

    public function context(\PDO $web): array
    {
        if ($web !== $this->web || !$web->inTransaction() || !$this->commercial->inTransaction()) {
            throw SifException::conflict('UC130 committed source locks are no longer held');
        }
        return $this->trustedContext;
    }

    public function input(): array { return $this->trustedInput; }

    /** @return list<self> Caller holds both transactions through owner consumption. */
    public static function load(
        \PDO $commercial, \PDO $web, \PDO $sif, array $grant, string $secret
    ): array {
        if (!$commercial->inTransaction() || !$web->inTransaction()) {
            throw new \LogicException('UC130 source transactions are required');
        }
        self::assertGrant($grant, $secret);
        self::assertTransactionalTables($commercial, ['uc130_payment_handoff','uc130_commercial_group','uc130_commercial_draft','uc130_commercial_line','uc130_membership']);
        self::assertTransactionalTables($web, ['inscripcions','curs','aula']);
        $group = self::one($commercial,
            'SELECT * FROM uc130_commercial_group WHERE group_id=? FOR UPDATE', [$grant['group_id']]);
        $row = self::one($commercial,
            'SELECT * FROM uc130_payment_handoff WHERE handoff_id=? FOR UPDATE', [$grant['handoff_id']]);
        if (($group['company_reference'] ?? null) !== ($grant['company_reference'] ?? null)
            || ($row['group_id'] ?? null) !== $grant['group_id']
            || (int) ($row['commercial_version'] ?? 0) !== $grant['commercial_version']
            || (int) ($group['commercial_version'] ?? 0) !== $grant['commercial_version']
            || !in_array($row['state'] ?? null, ['QUEUED', 'ACKNOWLEDGED'], true)
            || !hash_equals((string) ($row['payload_hash'] ?? ''), $grant['payload_hash'])) {
            throw SifException::conflict('UC130 handoff changed or has a stale commercial version');
        }
        $draft = self::query($commercial,
            "SELECT draft_id FROM uc130_commercial_draft WHERE group_id=? AND state='DRAFT' LIMIT 1 FOR UPDATE",
            [$grant['group_id']])->fetchColumn();
        if ($draft !== false) throw SifException::conflict('UC130 commercial draft is not confirmed');
        try { $snapshot = json_decode($row['snapshot_json'], true, 64, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { throw SifException::conflict('UC130 handoff snapshot is corrupt'); }
        if (!is_array($snapshot) || !hash_equals(self::hash($snapshot), $grant['payload_hash'])
            || ($snapshot['contract_version'] ?? null) !== 'UC130-PAYMENT-SNAPSHOT-V1'
            || ($snapshot['group_id'] ?? null) !== $grant['group_id']
            || ($snapshot['commercial_version'] ?? null) !== $grant['commercial_version']
            || ($snapshot['company_reference'] ?? null) !== ($group['company_reference'] ?? null)) {
            throw SifException::conflict('UC130 immutable snapshot/hash does not match committed commercial state');
        }
        $ids = $snapshot['enrollment_ids'] ?? null;
        $lines = $snapshot['lines'] ?? null;
        if (!is_array($ids) || !array_is_list($ids) || !$ids || count($ids) > 200
            || !is_array($lines) || !array_is_list($lines) || count($ids) !== count($lines)) {
            throw SifException::validation('UC130 invalid commercial selection');
        }
        if (($grant['enrollment_ids'] ?? null) !== $ids) throw SifException::conflict('UC130 signed enrollment scope changed');
        $sorted = $ids; sort($sorted, SORT_NUMERIC);
        if ($sorted !== $ids || count(array_unique($ids)) !== count($ids)) {
            throw SifException::validation('UC130 enrollment IDs must be unique and ordered');
        }
        // Other commercial outboxes may have entered REVIEW after this signed
        // handoff was originally QUEUED. Their affected enrollments must not be
        // consumed via a still-live, overlapping older handoff.
        self::assertNoReviewedOverlap($commercial,$grant['group_id'],$ids);
        $requestedMap=array_key_exists('requested_cents',$grant) ? $grant['requested_cents'] : [];
        if (!is_array($requestedMap) || array_diff(array_keys($requestedMap), $ids)) {
            throw SifException::validation('UC130 requested installment scope is invalid');
        }
        foreach ($requestedMap as $requested) if (!is_int($requested) || $requested<1 || $requested>100000000000) {
            throw SifException::validation('UC130 requested installment must use exact positive cents');
        }
        $proofs = []; $sum = 0;
        foreach ($lines as $i => $line) {
            $id = $ids[$i];
            if (!is_int($id) || $id < 1 || !is_array($line) || ($line['id_insc'] ?? null) !== $id
                || !is_int($line['commercial_cents'] ?? null) || $line['commercial_cents'] < 1
                || $line['commercial_cents'] > 100000000000) {
                throw SifException::validation('UC130 invalid commercial line');
            }
            $stored = self::one($commercial,
                "SELECT l.* FROM uc130_commercial_line l
                 JOIN uc130_membership m ON m.group_id=l.group_id AND m.enrollment_id=l.enrollment_id
                   AND m.source_system=l.source_system AND m.ended_at IS NULL
                 WHERE l.group_id=? AND l.commercial_version=? AND l.enrollment_id=? AND l.source_system='WEB' FOR UPDATE",
                [$grant['group_id'], $grant['commercial_version'], $id]);
            foreach (['course_edition'=>'course_edition_reference','source_reference'=>'source_reference',
                'tariff_version'=>'tariff_version','price_basis'=>'price_basis','origin_idpag_reference'=>'origin_idpag_reference'] as $key=>$column) {
                if (($line[$key] ?? null) !== ($stored[$column] ?? null)) {
                    throw SifException::conflict('UC130 committed commercial line was changed');
                }
            }
            if ((int) $stored['commercial_cents'] !== $line['commercial_cents']) {
                throw SifException::conflict('UC130 committed commercial price was changed');
            }
            if ($line['price_basis'] === 'agreed') {
                $agreement = $line['agreement'] ?? null;
                if (!is_array($agreement) || ($agreement['cents'] ?? null) !== $line['commercial_cents']) {
                    throw SifException::conflict('UC130 agreed price evidence is missing');
                }
                foreach (['reason'=>'agreement_reason','actor'=>'agreement_actor',
                    'valid_from'=>'agreement_valid_from','valid_until'=>'agreement_valid_until'] as $key=>$column) {
                    // DATETIME(6) preserves an optional .000000; canonical UC130 dates have seconds.
                    if (!is_string($agreement[$key] ?? null)
                        || (str_starts_with($key, 'valid_') ? preg_replace('/\.0+$/', '', (string) $stored[$column]) : (string) $stored[$column]) !== $agreement[$key]) {
                        throw SifException::conflict('UC130 agreed price evidence changed');
                    }
                }
            } elseif ($line['price_basis'] !== 'tariff') {
                throw SifException::conflict('UC130 unknown commercial price basis');
            }
            $inscription = self::one($web, 'SELECT ID,IDPAG,`ANY`,MES,CURS,Grup,DATA_BAIXA,ENTITAT,DATA_INSC,NOM,COGNOMS,DNI,CORREU,ADRECA,Codi_Postal,Poblacio,FACTURA_RELACIONADA,A_PAGAR,`INSC CURS`,PAGAMENT,FRACCIONAT,FRACCIO,TIPUS_DESC,VALID_DESC,TIPUS_INSC FROM inscripcions WHERE ID=? FOR UPDATE', [$id]);
            $idpag = self::positive($inscription['IDPAG'] ?? null);
            if ((string) $idpag !== ($line['origin_idpag_reference'] ?? null)
                || !in_array((string) ($inscription['INSC CURS'] ?? ''), ['0','1','M'], true)
                || ($inscription['DATA_BAIXA'] ?? null)!==null
                || ($inscription['TIPUS_INSC'] ?? null) === 'T') {
                throw SifException::conflict('UC130 historical enrollment/payment source changed');
            }
            $entity=trim((string)($inscription['ENTITAT'] ?? ''));
            if ($entity!=='') {
                $entityHash=hash('sha256',strtoupper((string)preg_replace('/[\\s.\\-]+/u','',$entity)));
                if (!is_string($grant['company_cif_hash'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$grant['company_cif_hash'])
                    || !hash_equals($grant['company_cif_hash'],$entityHash)) {
                    throw SifException::conflict('UC130 current enrollment company assignment changed');
                }
            }
            if (!preg_match('/^WEB:inscripcions:'.preg_quote((string) $id, '/').'\|curs:(.+)$/D', (string) ($line['source_reference'] ?? ''), $match)) {
                throw SifException::validation('UC130 exact course source reference is missing');
            }
            $editions=self::query($web,'SELECT c.ID_CURS,c.`ANY`,c.MES,c.CURS,c.NOM_CURS,c.DATAI,c.DATAF,c.HORES,c.ID_PREU,c.ID_AULA,c.ESTAT
                FROM curs c LEFT JOIN aula a ON a.ID_AULA=c.ID_AULA
                WHERE c.`ANY`=? AND c.MES=? AND c.CURS=? AND (a.AULA=? OR c.ID_AULA IS NULL)
                ORDER BY c.ID_CURS LIMIT 2 FOR UPDATE',
                [$inscription['ANY'],$inscription['MES'],$inscription['CURS'],$inscription['Grup']])->fetchAll(\PDO::FETCH_ASSOC);
            if(count($editions)!==1 || (string)$editions[0]['ID_CURS']!==$match[1]) {
                throw SifException::conflict('UC130 current course aula/edition changed or is ambiguous');
            }
            $course=$editions[0];
            foreach (['ANY','MES','CURS'] as $field) {
                if ((string) ($course[$field] ?? '') !== (string) ($inscription[$field] ?? '')) {
                    throw SifException::conflict('UC130 course edition no longer matches its enrollment');
                }
            }
            $edition = $inscription['ANY'].'/'.$inscription['MES'].'/'.$inscription['CURS'].' · '.$course['ID_CURS'];
            if ($line['course_edition'] !== $edition) throw SifException::conflict('UC130 exact course edition changed');
            // Separate specialized discount owners must remain authoritative.
            // A commercial group cannot silently reprice USOC/AP or a frozen promotion.
            if ((int) ($inscription['TIPUS_DESC'] ?? 0) !== 0) {
                throw SifException::conflict('UC130 specialized discount requires its existing owner checkout');
            }
            try {
                self::assertTransactionalTables($web,['course_enrollment_pricing_snapshot']);
                if(self::query($web,'SELECT ID_INSC FROM course_enrollment_pricing_snapshot WHERE ID_INSC=? FOR UPDATE',[$id])->fetchColumn()!==false) {
                    throw SifException::conflict('UC130 frozen promotional price requires its existing coupon owner checkout');
                }
            } catch (\PDOException $error) {
                // Same historical absent-table boundary as the canonical reader;
                // permission/connection/schema errors remain hard failures.
                if((string)$error->getCode()!=='42S02') throw $error;
            }
            // A different economic family must resolve its own outstanding
            // bank/retirement evidence before CURS can collect this enrollment.
            $other=self::query($sif,"SELECT UUID_INTENT FROM redsys_payment_intent
                WHERE SOURCE_TYPE IN ('GRUP','PACK') AND (IDPAG=?
                  OR JSON_CONTAINS(JSON_EXTRACT(SNAPSHOT_JSON,'$.items[*].inscription.ID'),CAST(? AS JSON))=1
                  OR JSON_CONTAINS(JSON_EXTRACT(SNAPSHOT_JSON,'$.items[*].inscription.ID'),CAST(? AS JSON))=1)
                LIMIT 1",[$idpag,(string)$id,json_encode((string)$id,JSON_THROW_ON_ERROR)])->fetchColumn();
            if($other!==false) throw SifException::conflict('UC130 existing GRUP/PACK checkout requires its economic owner reconciliation');
            $confirmation = (new Uc130BillingConsentService($secret))->readConfirmation(
                $sif, $commercial, $grant, $id, $snapshot['recipient'] ?? []
            );
            $slice = $snapshot; $slice['enrollment_ids'] = [$id]; $slice['lines'] = [$line];
            $slice['total_cents'] = $line['commercial_cents'];
            $legacyTotal = self::money(self::cents($inscription['A_PAGAR'] ?? null));
            $inscription['A_PAGAR'] = self::money($line['commercial_cents']); // memory only; no WEB UPDATE
            $context = ['inscription'=>$inscription,'course'=>$course,
                'confirmed_billing'=>$confirmation['billing'],'declared_payer'=>$confirmation['payer'],'billing_confirmed_at'=>$confirmation['confirmed_at'],
                'uc130_commercial_snapshot'=>$slice,
                'uc130_handoff'=>['handoff_id'=>$grant['handoff_id'],'payload_hash'=>$grant['payload_hash'],
                    'enrollment_ids'=>$ids,'legacy_contract_total'=>$legacyTotal]];
            $checkout=['request_id'=>$grant['checkout_request_id'], 'command_hash'=>self::hash([
                'request_id'=>$grant['checkout_request_id'],'payload_hash'=>$grant['payload_hash'],
                'actor'=>$grant['actor'],'terminal'=>$grant['terminal'],'requested_cents'=>$requestedMap,
                'recipient'=>$slice['recipient'],'payer'=>$confirmation['payer']])];
            $prior=self::query($sif, "SELECT * FROM redsys_payment_intent WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=?
                AND JSON_UNQUOTE(JSON_EXTRACT(SNAPSHOT_JSON,'$.uc130_checkout.request_id'))=? LIMIT 2",
                [(string)$id,$grant['checkout_request_id']])->fetchAll(\PDO::FETCH_ASSOC);
            if(count($prior)>1) throw SifException::conflict('UC130 checkout request has multiple owner intents for one enrollment');
            $existing=null;
            if($prior!==[]) {
                $existing=$prior[0];$old=json_decode((string)$existing['SNAPSHOT_JSON'],true);
                if(!is_array($old) || ($old['uc130_checkout']['command_hash'] ?? null)!==$checkout['command_hash']
                    || self::hash($old['uc130_commercial_snapshot'] ?? null)!==self::hash($slice)
                    || self::hash($old['uc130_handoff'] ?? null)!==self::hash($context['uc130_handoff'])
                    || self::hash($old['confirmed_billing'] ?? null)!==self::hash($confirmation['billing'])
                    || self::hash($old['declared_payer'] ?? null)!==self::hash($confirmation['payer'])
                    || (int)$existing['IDPAG']!==$idpag || $existing['TERMINAL']!==$grant['terminal']) {
                    throw SifException::conflict('UC130 checkout request conflicts with its immutable owner receipt');
                }
            }
            $paid = self::cents($inscription['PAGAMENT'] ?? '0.00');
            $requested = $line['commercial_cents'] - $paid;
            if ($requested < 0) throw SifException::conflict('UC130 WEB paid projection exceeds the approved commercial contract');
            if ($requested===0 && $existing===null) {
                throw SifException::conflict('UC130_SELECT_REMAINING_ONLY: prepare a new subset for enrollments still awaiting a receipt');
            }
            if($existing!==null) $requested=self::cents($existing['EXPECTED_AMOUNT']);
            elseif (array_key_exists($id,$requestedMap)) {
                if ($requestedMap[$id]>$requested) throw SifException::conflict('UC130 requested installment exceeds the remaining commercial balance');
                $requested=$requestedMap[$id];
            }
            if($requested<=0) throw SifException::conflict('UC130 owner request must identify a positive original receipt');
            $context['uc130_checkout']=$checkout+['requested_cents'=>$requested];
            $proofs[] = new self($commercial, $web, $context,
                ['idpag'=>$idpag,'terminal'=>$grant['terminal'],'created_by'=>$grant['actor'],
                    'existing_request_intent_uuid'=>$existing['UUID_INTENT'] ?? null,
                    'requested_amount'=>self::money($requested),'billing_confirmation'=>$confirmation]);
            $sum += $line['commercial_cents'];
        }
        if (($snapshot['total_cents'] ?? null) !== $sum) throw SifException::conflict('UC130 commercial total does not match its lines');
        return $proofs;
    }

    /** Fail closed across *all* handoffs of the group, not only the one in
     * the grant. Caller holds an authorized commercial transaction. */
    public static function assertNoReviewedOverlap(\PDO $commercial,string $groupId,array $selectedIds,bool $sharedLock=false): void
    {
        if (!$commercial->inTransaction()) throw new \LogicException('UC130 REVIEW gate requires a commercial transaction');
        $lock=$sharedLock?' FOR SHARE':' FOR UPDATE';
        $rows=self::query($commercial,
            "SELECT group_id,commercial_version,payload_hash,snapshot_json FROM uc130_payment_handoff WHERE group_id=? AND state='REVIEW'".$lock,
            [$groupId])->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            try {$snapshot=json_decode($row['snapshot_json'],true,64,JSON_THROW_ON_ERROR);}
            catch (\Throwable) { throw SifException::conflict('UC130 REVIEW evidence is unreadable'); }
            $ids=is_array($snapshot)?($snapshot['enrollment_ids']??null):null;
            if (!is_array($snapshot) || ($snapshot['group_id']??null)!==$groupId
                || ($snapshot['commercial_version']??null)!==(int)($row['commercial_version']??0)
                || !is_string($row['payload_hash']??null)
                || !hash_equals($row['payload_hash'],self::hash($snapshot))
                || !is_array($ids) || !array_is_list($ids) || $ids===[] || count($ids)>200) {
                throw SifException::conflict('UC130 REVIEW evidence requires reconciliation');
            }
            foreach ($ids as $id) if (!is_int($id)||$id<1) {
                throw SifException::conflict('UC130 REVIEW enrollment scope is invalid');
            }
            $ordered=$ids; sort($ordered,SORT_NUMERIC);
            if ($ordered!==$ids || count(array_unique($ids))!==count($ids)) {
                throw SifException::conflict('UC130 REVIEW enrollment order or uniqueness is invalid');
            }
            if (array_intersect($selectedIds,$ids)!==[]) {
                throw SifException::conflict('UC130 overlapping handoff is under REVIEW');
            }
        }
    }

    /** A grant is minted only by the authenticated, company-scoped private bridge. */
    public static function signGrant(array $claims, string $secret): array
    {
        if (strlen($secret) < 32) throw new \InvalidArgumentException('UC130 grant key must contain at least 32 bytes');
        unset($claims['signature']);
        return $claims + ['signature'=>hash_hmac('sha256', self::json($claims), $secret)];
    }

    public static function signBillingConsentGrant(array $claims, string $secret): array
    {
        return self::signGrant($claims, $secret);
    }

    public static function assertBillingConsentGrant(array $grant, string $secret): void
    {
        $signature=$grant['signature'] ?? null; $claims=$grant; unset($claims['signature']);
        if (strlen($secret)<32 || !is_string($signature)
            || !hash_equals(hash_hmac('sha256',self::json($claims),$secret),$signature)
            || ($grant['contract'] ?? null)!=='UC130-BILLING-CONSENT-GRANT-V1'
            || !is_int($grant['commercial_version'] ?? null) || $grant['commercial_version']<1
            || !is_int($grant['expires_at'] ?? null) || $grant['expires_at']<time() || $grant['expires_at']>time()+300
            || !is_string($grant['company_reference'] ?? null) || trim($grant['company_reference'])==='' || strlen($grant['company_reference'])>128
            || !is_string($grant['actor'] ?? null) || !preg_match('/^[^\\x00-\\x1f\\x7f]{1,120}$/uD',$grant['actor'])
            || !is_string($grant['terminal'] ?? null) || !preg_match('/^[0-9]{1,3}$/D',$grant['terminal'])) {
            throw SifException::validation('UC130 authenticated billing consent grant is invalid');
        }
        foreach (['group_id','request_id'] as $key) {
            if (!is_string($grant[$key] ?? null) || !preg_match('/^[a-f0-9-]{36}$/D',$grant[$key])) {
                throw SifException::validation('UC130 billing consent source is invalid');
            }
        }
        $ids=$grant['enrollment_ids'] ?? null;
        if (!is_array($ids) || !array_is_list($ids) || !$ids || count($ids)>200) {
            throw SifException::validation('UC130 billing consent enrollment scope is invalid');
        }
        foreach ($ids as $id) if (!is_int($id) || $id<1) throw SifException::validation('UC130 billing consent enrollment is invalid');
        $sorted=$ids; sort($sorted,SORT_NUMERIC);
        if ($sorted!==$ids || count(array_unique($ids))!==count($ids)) throw SifException::validation('UC130 billing consent enrollment scope is ambiguous');
    }

    public static function assertGrant(array $grant, string $secret): void
    {
        $signature = $grant['signature'] ?? null; $claims = $grant; unset($claims['signature']);
        if (strlen($secret) < 32 || !is_string($signature)
            || !hash_equals(hash_hmac('sha256', self::json($claims), $secret), $signature)
            || ($grant['contract'] ?? null) !== 'UC130-OWNER-GRANT-V1'
            || !is_int($grant['commercial_version'] ?? null) || $grant['commercial_version'] < 1
            || !is_int($grant['expires_at'] ?? null) || $grant['expires_at'] < time() || $grant['expires_at'] > time()+300
            || !is_string($grant['company_reference'] ?? null) || trim($grant['company_reference'])==='' || strlen($grant['company_reference'])>128
            || !is_string($grant['actor'] ?? null) || !preg_match('/^[^\x00-\x1f\x7f]{1,120}$/uD', $grant['actor'])
            || !is_string($grant['terminal'] ?? null) || !preg_match('/^[0-9]{1,3}$/D', $grant['terminal'])
            || !is_string($grant['payload_hash'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $grant['payload_hash'])) {
            throw SifException::validation('UC130 authenticated owner consumption grant is invalid');
        }
        foreach (['handoff_id','group_id','consent_uuid','checkout_request_id'] as $key) {
            if (!is_string($grant[$key] ?? null) || !preg_match('/^[a-f0-9-]{36}$/D', $grant[$key])) {
                throw SifException::validation('UC130 consumption grant source is invalid');
            }
        }
    }

    public static function hash(mixed $value): string { return hash('sha256', self::json($value)); }
    private static function json(mixed $value): string
    {
        $normalize = static function (mixed $v) use (&$normalize): mixed {
            if (!is_array($v)) return $v;
            if (!array_is_list($v)) ksort($v, SORT_STRING);
            foreach ($v as $k=>$item) $v[$k] = $normalize($item);
            return $v;
        };
        return json_encode($normalize($value), JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    private static function assertTransactionalTables(\PDO $db, array $tables): void
    {
        foreach ($tables as $table) {
            if (!$db->inTransaction() || !preg_match('/^[a-z][a-z0-9_]*$/D',$table)) throw new \LogicException('UC130 table attestation requires a locked constant table');
            // Retain metadata before attesting ENGINE: ALTER cannot replace
            // InnoDB between this check and the subsequent locking read.
            $db->query('SELECT 1 FROM `'.$table.'` LIMIT 0');
            $engine = self::query($db, 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table])->fetchColumn();
            if ($engine !== 'InnoDB') throw SifException::unavailable('UC130 authoritative source must use InnoDB locks');
        }
    }

    private static function positive(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)
            || (string) (int) $value !== (string) $value) throw SifException::conflict('UC130 historical IDPAG is invalid');
        return (int) $value;
    }
    private static function cents(mixed $amount): int
    {
        if ((!is_string($amount) && !is_int($amount)) || !preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', (string) $amount, $m)) {
            throw SifException::conflict('UC130 WEB amount is not an exact decimal');
        }
        return (int) $m[1]*100+(int) str_pad($m[2] ?? '', 2, '0');
    }
    private static function money(int $cents): string { return intdiv($cents,100).'.'.str_pad((string) ($cents%100),2,'0',STR_PAD_LEFT); }
    private static function query(\PDO $db, string $sql, array $args): \PDOStatement
    { $q=$db->prepare($sql); $q->execute($args); return $q; }
    private static function one(\PDO $db, string $sql, array $args): array
    {
        $rows=self::query($db,$sql,$args)->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw SifException::conflict('UC130 committed source is missing or ambiguous');
        return $rows[0];
    }
}
