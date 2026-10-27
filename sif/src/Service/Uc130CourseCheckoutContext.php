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
        $typedDocuments = self::typedDocumentSchema($web);
        $documentColumns = $typedDocuments ? ',TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT' : '';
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
            $inscriptionRows = self::documentRows($web, 'SELECT ID,IDPAG,`ANY`,MES,CURS,Grup,DATA_BAIXA,ENTITAT,DATA_INSC,NOM,COGNOMS,DNI'.$documentColumns.',CORREU,ADRECA,Codi_Postal,Poblacio,FACTURA_RELACIONADA,A_PAGAR,`INSC CURS`,PAGAMENT,FRACCIONAT,FRACCIO,TIPUS_DESC,VALID_DESC,TIPUS_INSC FROM inscripcions WHERE ID=? FOR UPDATE', [$id]);
            if (count($inscriptionRows) !== 1) throw SifException::conflict('UC130 academic source is missing or ambiguous');
            $inscription = $inscriptionRows[0];
            if ($typedDocuments && (!array_key_exists('TIPUS_DOCUMENT', $inscription)
                || !array_key_exists('PAIS_EMISSOR_DOCUMENT', $inscription))) {
                throw SifException::unavailable('UC130 academic document projection is incomplete');
            }
            self::academicDocument($inscription);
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
            $prior=self::documentRows($sif, "SELECT * FROM redsys_payment_intent WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=?
                AND JSON_UNQUOTE(JSON_EXTRACT(SNAPSHOT_JSON,'$.uc130_checkout.request_id'))=? LIMIT 2",
                [(string)$id,$grant['checkout_request_id']]);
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
                self::assertSameAcademicDocument($old['inscription'] ?? [], $inscription);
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
    /** Compare declarations, never infer a legacy type or approve fiscal identity. */
    public static function assertSameAcademicDocument(array $frozen, array $current): void
    {
        if (self::academicDocument($frozen) !== self::academicDocument($current)) {
            throw SifException::conflict('UC130 academic document changed since the original checkout');
        }
    }

    private static function academicDocument(array $row): array
    {
        $number = $row['DNI'] ?? null;
        if (!is_string($number) || $number === '') throw SifException::conflict('UC130 academic document number is missing');
        $hasType = array_key_exists('TIPUS_DOCUMENT', $row);
        $hasCountry = array_key_exists('PAIS_EMISSOR_DOCUMENT', $row);
        if ($hasType !== $hasCountry) throw SifException::conflict('UC130 academic document classification is incomplete');
        $type = $row['TIPUS_DOCUMENT'] ?? null;
        $country = $row['PAIS_EMISSOR_DOCUMENT'] ?? null;
        // Old layouts and two persisted NULLs both mean unknown, not Spanish.
        if ($type === null && $country === null) return ['number'=>$number,'type'=>null,'country'=>null];
        $countries = array_merge(array_diff(\Prisma\Sif\Aeat\AeatRecipientCountryCatalog::codes(),
            ['QU','XB','XU','XN','XG']), ['AX','BL','EH','GF','GP','MF','MQ','SJ']);
        if (!is_string($type) || !in_array($type, ['DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU'], true)
            || !is_string($country) || !in_array($country, $countries, true)
            || (in_array($type, ['DNI','NIE'], true) && $country !== 'ES')
            || strlen($number) < 3 || strlen($number) > 30
            || preg_match('/\A[A-Z0-9][A-Z0-9 .\/-]*[A-Z0-9]\z/D', $number) !== 1) {
            throw SifException::conflict('UC130 academic document declaration is invalid');
        }
        return ['number'=>$number,'type'=>$type,'country'=>$country];
    }

    /** Metadata reads must reach a successful EOF even with PDO silent mode. */
    private static function documentRows(\PDO $db, string $sql, array $args = []): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false) throw SifException::unavailable('UC130 academic document read is unavailable');
        try {
            if ($stmt->execute($args) !== true) throw SifException::unavailable('UC130 academic document read failed');
            self::documentReadSucceeded($stmt);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            self::documentReadSucceeded($stmt);
        } finally {
            $closed = $stmt->closeCursor();
        }
        if ($closed !== true) throw SifException::unavailable('UC130 academic document read did not close');
        return $rows;
    }

    private static function documentReadSucceeded(\PDOStatement $stmt): void
    {
        $info = $stmt->errorInfo();
        if ($stmt->errorCode() !== '00000' || !is_array($info) || ($info[0] ?? null) !== '00000'
            || !in_array($info[1] ?? null, [null, 0, '0'], true)
            || !in_array($info[2] ?? null, [null, ''], true)) {
            throw SifException::unavailable('UC130 academic document read is incomplete');
        }
    }

    private static function typedDocumentSchema(\PDO $db): bool
    {
        return self::documentSchemaFromColumns(self::documentRows($db,
            "SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
               AND COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')"));
    }

    private static function documentSchemaFromColumns(array $columns): bool
    {
        if ($columns === []) return false;
        if (count($columns) !== 2) throw SifException::unavailable('UC130 academic document schema is partial');
        $seen = [];
        foreach ($columns as $column) {
            $name = strtoupper((string) ($column['COLUMN_NAME'] ?? ''));
            $kind = strtolower((string) ($column['DATA_TYPE'] ?? ''));
            $length = $column['CHARACTER_MAXIMUM_LENGTH'] ?? null;
            $validType = $name === 'TIPUS_DOCUMENT' ? $kind === 'varchar'
                : ($name === 'PAIS_EMISSOR_DOCUMENT' && in_array($kind, ['char','varchar'], true));
            $minimum = $name === 'TIPUS_DOCUMENT' ? 24 : 2;
            if (!$validType || isset($seen[$name]) || (!is_int($length) && !is_string($length))
                || !ctype_digit((string) $length) || (int) $length < $minimum
                || ($column['IS_NULLABLE'] ?? null) !== 'YES' || ($column['EXTRA'] ?? null) !== '') {
                throw SifException::unavailable('UC130 academic document columns require schema review');
            }
            $seen[$name] = true;
        }
        return true;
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
