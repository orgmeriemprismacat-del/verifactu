<?php
declare(strict_types=1);

/** Persisted DEV-only QA projections. Never reads or writes operational SIF tables. */
final class PendingRefundDevExamples
{
    private const BATCH = 'FAC044-20261225';
    private const PREFIX = 'DEV-TEST-FAC044-20261225-';
    private const CHILDREN = ['lot','event','invoice','charge','settlement','transfer'];

    public static function requested(): bool
    {
        return ($_GET['mostra'] ?? null) === '1';
    }

    private static function assertScope(): void
    {
        if (getenv('SIF_ENV') !== 'development'
            || !in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)
            || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
            || getenv('INTRA_PENDING_REFUNDS_DEV') !== '1' || !self::requested()) {
            throw new RuntimeException('DEV_EXAMPLES_NOT_AVAILABLE', 403);
        }
    }

    /** Existing read-only connection enforces intra_dev. Caller checked session and FAC044 READ. */
    public static function cases(): array
    {
        self::assertScope();
        require_once __DIR__.'/ConnexioIntranet.php';
        $reader = new ConnexioIntranet();
        try {
            $reader->connectarBD();
            $rows = self::read($reader, 'SELECT case_id,payload FROM intra_dev.fac044_qa_case WHERE batch_id=? ORDER BY case_id LIMIT 101');
            $children=[];
            foreach (self::CHILDREN as $kind) {
                // All identifiers come only from the fixed constant, never from HTTP.
                $children[$kind]=self::read($reader, 'SELECT t.case_id,t.payload FROM intra_dev.fac044_qa_'.$kind
                    .' t JOIN intra_dev.fac044_qa_case c ON c.case_id=t.case_id WHERE c.batch_id=? ORDER BY t.case_id,t.ordinal LIMIT 1001');
            }
            return self::project($rows,$children);
        } finally {
            $reader->desconectarBD();
        }
    }

    private static function read(ConnexioIntranet $reader,string $sql): array
    {
        $q=$reader->prepare($sql);
        try {
            $batch=self::BATCH;
            $q->bind_param('s',$batch);
            $q->execute();
            $q->store_result();
            $q->bind_result($id,$payload);
            $out=[];
            while ($q->fetch()) $out[]=['case_id'=>$id,'payload'=>$payload];
            return $out;
        } finally {
            $reader->closeStmt();
        }
    }

    /** Pure projection for SQL acceptance tests. No trusted operational IDs or grants. */
    public static function project(array $rows,array $children): array
    {
        if (count($rows)>100) throw new RuntimeException('DEV_EXAMPLES_TOO_MANY');
        $grouped=[];
        foreach (self::CHILDREN as $kind) {
            $parts=$children[$kind]??null;
            if (!is_array($parts)||count($parts)>1000) throw new RuntimeException('DEV_EXAMPLES_RELATIONS_INVALID');
            foreach ($parts as $part) {
                $id=self::id($part['case_id']??null);
                $grouped[$id][$kind][]=self::payload($part['payload']??null);
            }
        }
        $out=[];$seen=[];
        foreach ($rows as $row) {
            $id=self::id($row['case_id']??null);
            if (isset($seen[$id])) throw new RuntimeException('DEV_EXAMPLES_DUPLICATE');
            $seen[$id]=true;
            $raw=self::payload($row['payload']??null);
            // Whitelist the presentation metadata. Never trust a SQL row to enable a real permission or deep link.
            $fields=['reference','student','dni','course','course_code','origin','state','age_days','version',
                'reason','notes','requested_cents','authorized_cents','reserved_cents','resolution','fiscal_status',
                'net_coverage_cents','payer','beneficiary','requester','cancelled_edition','cancellation_date',
                'specialist_role','change_discount_percent','kept_at_origin_cents'];
            $c=array_intersect_key($raw,array_flip($fields));
            $c['case_id']=$id;$c['reference']=$id;
            $c['enrollment_ids']=[];
            // These booleans only expose local example forms. The controller emits no CSRF and rejects all writes.
            $c['manage']=true;$c['decide']=true;$c['can_resolve']=true;
            $c['retention_preview_only']=true;$c['protected_split_available']=false;
            $parts=$grouped[$id]??[];
            unset($grouped[$id]);
            $c['decision_lots']=$parts['lot']??[];$c['history']=$parts['event']??[];
            $c['invoices']=$parts['invoice']??[];$c['charges']=$parts['charge']??[];
            $settlements=$parts['settlement']??[];
            $transfers=$parts['transfer']??[];
            if (count($settlements)>1||count($transfers)>1) throw new RuntimeException('DEV_EXAMPLES_SETTLEMENT_INVALID');
            $c['confirmed_cents']=0;
            if ($settlements!==[]) {
                $c['confirmed_cents']=self::amount($settlements[0]['cents']??null);
                $c['projection_status']=self::status($settlements[0]['projection_status']??null);
            }
            if ($transfers!==[]) {
                $c['transferred_cents']=self::amount($transfers[0]['cents']??null);
                $c['transfer_projection_status']=self::status($transfers[0]['projection_status']??null);
            }
            $reserved=0;
            foreach ($c['decision_lots'] as $lot) $reserved+=self::amount($lot['cents']??null);
            if ($reserved!==self::amount($c['reserved_cents']??null)) throw new RuntimeException('DEV_EXAMPLES_RESERVE_MISMATCH');
            $out[]=$c;
        }
        if ($grouped!==[]) throw new RuntimeException('DEV_EXAMPLES_ORPHAN');
        return $out;
    }

    private static function id(mixed $id): string
    {
        if (!is_string($id)||preg_match('/^'.self::PREFIX.'[0-9]{3}$/D',$id)!==1)
            throw new RuntimeException('DEV_EXAMPLES_ID_INVALID');
        return $id;
    }
    private static function payload(mixed $value): array
    {
        if (!is_string($value)||strlen($value)>32768) throw new RuntimeException('DEV_EXAMPLES_PAYLOAD_INVALID');
        $json=json_decode($value,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($json)||array_is_list($json)) throw new RuntimeException('DEV_EXAMPLES_PAYLOAD_INVALID');
        return $json;
    }
    private static function amount(mixed $value): int
    {
        if (!is_int($value)||$value<0||$value>999999999999) throw new RuntimeException('DEV_EXAMPLES_AMOUNT_INVALID');
        return $value;
    }
    private static function status(mixed $value): string
    {
        if (!in_array($value,['ACKNOWLEDGED','PENDING','REVIEW'],true)) throw new RuntimeException('DEV_EXAMPLES_STATUS_INVALID');
        return $value;
    }
}
