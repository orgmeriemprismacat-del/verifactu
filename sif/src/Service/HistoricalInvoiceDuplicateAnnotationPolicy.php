<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Finite reviewed historical equivalences; never a permission to move money. */
final class HistoricalInvoiceDuplicateAnnotationPolicy
{
    public const FORMAT = 'PRISMA_UC011_SAME_HISTORICAL_ANNULMENT_V1';
    public const DECISION_ID = 'DEC-UC011-HISTORICAL-DUPLICATE-ANNULMENTS-2026-11-05-01';
    public const ARTIFACT_SHA256 = 'c2aad5c9d6e9932f9a4cac8f419c3291b024db86523abf3042a9b4d9cb3ceaef';
    public const POLICY_SHA256 = '0c877c11a2ede332fcbef0a6c9544f46ffa63f702360178c476723a5a7cb04c1';
    /** Digests contain no personal source records or invoice numbers. */
    public const APPROVED_GROUP_BINDINGS = [
        '0cf51871f251da616cc581e37b15211533f77d47d9dbef8eb34b8563a7de9b2b',
        'bb499a9c575cf814be8453640ceb610a8965158f62577dbb374e9c4b74a6aad7',
        '03dee574b910c22337425398fa6fd4ed6a59e49c46029085051387e809619bc8',
        '0bcea1dcbda7ff26ac5695bb98472ac5a694a048ede6dcf4f6b38e88cdcebe57'
    ];
    public const APPROVED_MEMBER_IDENTITY_SHA256 = [
        'c042052016b0704753b1141a9768454b23339ae73260aebc635480548294129f',
        'e0b3dfdab14e8007c0ea6ce938966c27c4f0347c5c5efd335c5ac1d3a9c0dc09',
        'df99d482df601dff3d11d43490fbbe3139c5f8fb23175e5556587714e929b649',
        'beede762631eb82e838021b46fe40ae7fd2e595e5230110f9f870cf4d244e9b4',
        '35a3db132d5191b668cd3bb2876183e267a40fd248c38bb1e1c876d8b4c2a1af',
        '39e3f540d057019f72664ab745a029ce53e0e101edb38cd3940400708f8e8006',
        '8446f16e6d0197588efa2d21309cc3d6ae3bd5e281fad34a5866bc711743d362',
        'db3072323e9f420ff2e2535c28eef9d675f00478f2db76acdd56941bbf1aa2b4',
        '935d41583545b52016288c20ea6e359a200320e8ce6c4dbde084ac96e3abfe9e'
    ];
    public const ACTION = 'ANNOTATE_HISTORICAL_ANNULMENT';
    public const OPERATION = 'HISTORICAL_ANNULMENT_ANNOTATION';
    public const REASON = 'APPROVED_REPEATED_LEGACY_ANNULMENT';

    private function __construct(private array $document) {}

    public static function fromJson(string $bytes, string $externalSha256): self
    {
        self::need(self::isDigest($externalSha256)
            && hash_equals(self::ARTIFACT_SHA256, $externalSha256)
            && strlen($bytes) <= 2097152 && hash_equals($externalSha256, hash('sha256', $bytes)),
            'HISTORICAL_ANNULMENT_ARTIFACT_CHANGED');
        try { $d = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw SifException::validation('HISTORICAL_ANNULMENT_JSON_INVALID'); }
        self::need(is_array($d) && !array_is_list($d), 'HISTORICAL_ANNULMENT_OBJECT_REQUIRED');
        self::exactKeys($d, ['format','decision_id','policy_sha256','source_proof_sha256','groups','documents']);
        self::need($d['format'] === self::FORMAT && $d['decision_id'] === self::DECISION_ID
            && $d['policy_sha256'] === self::POLICY_SHA256 && self::isDigest($d['source_proof_sha256'])
            && is_array($d['groups']) && array_is_list($d['groups']) && count($d['groups']) === 4
            && is_array($d['documents']) && array_is_list($d['documents']) && count($d['documents']) === 13,
            'HISTORICAL_ANNULMENT_SCOPE_REQUIRED');
        $documents = []; $numbers = []; $previous = 0;
        foreach ($d['documents'] as $row) {
            self::need(is_array($row), 'HISTORICAL_ANNULMENT_DOCUMENT_REQUIRED');
            self::exactKeys($row, ['legacy_id','num_visible','material_sha256','source_row_sha256','header','lines']);
            $id = $row['legacy_id'];
            self::need(is_int($id) && $id > $previous && $id <= 2147483647
                && is_string($row['num_visible']) && preg_match('/^[AR][0-9]{4}\/[1-9][0-9]*$/D',$row['num_visible']) === 1
                && !isset($numbers[$row['num_visible']]) && self::isDigest($row['material_sha256'])
                && self::isDigest($row['source_row_sha256']) && is_array($row['header'])
                && !array_is_list($row['header']) && is_array($row['lines']) && array_is_list($row['lines'])
                && $row['lines'] !== [], 'HISTORICAL_ANNULMENT_DOCUMENT_SCOPE_CHANGED');
            $requiredHeader = ['IDEMPOTENCY_KEY','IDEMPOTENCY_PAYLOAD_HASH','TIPUS_SERIE','ANY_FACT','NUM_SEQ','NUM_VISIBLE',
                'TIPUS_FACTURA','DATA_EMISSIO','DATA_OPERACIO','DATA_PAGAMENT','EMESA_ABANS_COBRAMENT','E_FACT',
                'EMISSOR_NIF','EMISSOR_NOM','ESTAT_COBRAMENT','ESTAT_FACTURA','ESTAT_AEAT',
                'BILLING_NOM_RAO','BILLING_NIF_CIF','BILLING_ADRECA','BILLING_CP','BILLING_POBLACIO',
                'BILLING_PROVINCIA','BILLING_PAIS','BILLING_EMAIL','DESCRIPCIO_OPERACIO','IMPORT_BASE','DESC_IMPORT',
                'BASE_IMPOSABLE','IVA_REGIM','IVA_PCT','IVA_IMPORT','INVERSIO_SUBJECTE_PASSIU',
                'CAUSA_EXEMPCIO_NO_SUBJECTA','RECARREC_EQUIVALENCIA_PCT','RECARREC_EQUIVALENCIA_IMPORT',
                'TOTAL','SOURCE_CHANNEL','CREATED_BY'];
            self::exactKeys($row['header'], $requiredHeader);
            self::need($row['header']['NUM_VISIBLE'] === $row['num_visible']
                && $row['header']['IDEMPOTENCY_PAYLOAD_HASH'] === $row['material_sha256'],
                'HISTORICAL_ANNULMENT_DOCUMENT_IDENTITY_CHANGED');
            $requiredLine = ['ORDRE','CONCEPTE','DETALL','QUANTITAT','PREU_UNITARI','IMPORT_BASE','DESC_ORIGEN','DESC_MODE',
                'DESC_ID','DESC_CODI_PROMO','DESC_PCT','DESC_IMPORT','DESC_TEXT_VISIBLE','DESC_MOTIU_INTERN',
                'BASE_IMPOSABLE','IVA_REGIM','IVA_PCT','IVA_IMPORT','INVERSIO_SUBJECTE_PASSIU',
                'CAUSA_EXEMPCIO_NO_SUBJECTA','RECARREC_EQUIVALENCIA_PCT','RECARREC_EQUIVALENCIA_IMPORT',
                'TOTAL','SOURCE_TYPE','SOURCE_ID'];
            foreach ($row['lines'] as $line) { self::need(is_array($line), 'HISTORICAL_ANNULMENT_LINE_REQUIRED'); self::exactKeys($line,$requiredLine); }
            $previous = $id; $documents[$id] = $row; $numbers[$row['num_visible']] = true;
        }
        $members = []; $originals = []; $bindings = [];
        foreach ($d['groups'] as $g) {
            self::need(is_array($g), 'HISTORICAL_ANNULMENT_GROUP_REQUIRED');
            self::exactKeys($g,['original_legacy_id','representative_legacy_id','member_legacy_ids']);
            self::need(is_int($g['original_legacy_id']) && isset($documents[$g['original_legacy_id']])
                && is_int($g['representative_legacy_id']) && is_array($g['member_legacy_ids'])
                && array_is_list($g['member_legacy_ids']) && in_array(count($g['member_legacy_ids']),[2,3],true)
                && in_array($g['representative_legacy_id'],$g['member_legacy_ids'],true),
                'HISTORICAL_ANNULMENT_GROUP_SCOPE_CHANGED');
            $last = 0;
            foreach ($g['member_legacy_ids'] as $id) {
                self::need(is_int($id) && $id > $last && isset($documents[$id]) && !isset($members[$id])
                    && $id !== $g['original_legacy_id'] && $documents[$id]['header']['TIPUS_SERIE'] === 'R',
                    'HISTORICAL_ANNULMENT_GROUP_MEMBER_CHANGED');
                $members[$id] = true; $last = $id;
            }
            self::need($documents[$g['original_legacy_id']]['header']['TIPUS_SERIE'] === 'A',
                'HISTORICAL_ANNULMENT_ORIGINAL_MUST_BE_A');
            $originals[$g['original_legacy_id']] = true;
            $bindings[] = self::hash(self::sourceBinding($g,$documents));
        }
        $expected = self::APPROVED_GROUP_BINDINGS; sort($bindings); sort($expected);
        self::need(count($members) === 9 && count($originals) === 4 && $bindings === $expected,
            'HISTORICAL_ANNULMENT_REVIEWED_BINDINGS_CHANGED');
        $scopes=[];foreach(array_keys($members) as $id)$scopes[]=self::memberIdentityDigest($documents[$id]['header']);
        $approvedScopes=self::APPROVED_MEMBER_IDENTITY_SHA256;sort($scopes);sort($approvedScopes);
        self::need($scopes===$approvedScopes,'HISTORICAL_ANNULMENT_READ_SCOPE_CHANGED');
        return new self($d);
    }

    public function groups(): array { return $this->document['groups']; }
    public function documents(): array { $out=[]; foreach($this->document['documents'] as $r)$out[$r['legacy_id']]=$r; return $out; }

    /** Non-personal approved identity/material references; exact digest is compiled. */
    public static function sourceBinding(array $group, array $documents): array
    {
        $project = static fn(int $id): array => [
            'legacy_id'=>$id, 'num_visible'=>$documents[$id]['num_visible'],
            'material_sha256'=>$documents[$id]['material_sha256'],
            'source_row_sha256'=>$documents[$id]['source_row_sha256'],
        ];
        return ['original'=>$project($group['original_legacy_id']),
            'representative_legacy_id'=>$group['representative_legacy_id'],
            'members'=>array_map($project,$group['member_legacy_ids'])];
    }

    public static function assertApprovedSourceBinding(array $binding): void
    {
        self::need(in_array(self::hash($binding),self::APPROVED_GROUP_BINDINGS,true),
            'HISTORICAL_ANNULMENT_STORED_BINDING_UNAPPROVED');
    }
    public static function hash(array $value): string { return (new PayloadIdempotencyValidator())->calculateHash($value); }
    /** Bind the opaque scope to high-entropy reviewed material, not enumerable legacy IDs. */
    public static function memberIdentityDigest(array $header): ?string
    {
        $key=$header['IDEMPOTENCY_KEY']??null;$material=$header['IDEMPOTENCY_PAYLOAD_HASH']??null;
        if(!is_string($key)||$key===''||!self::isDigest($material))return null;
        return hash('sha256',$key.'|'.$material);
    }
    /** Canonical key order survives MySQL JSON's object-key serialization. */
    public static function canonical(mixed $value): mixed
    {
        if(!is_array($value))return $value;
        if(!array_is_list($value))ksort($value,SORT_STRING);
        foreach($value as &$child)$child=self::canonical($child);unset($child);return $value;
    }
    public static function isDigest(mixed $v): bool { return is_string($v) && preg_match('/^[a-f0-9]{64}$/D',$v) === 1; }
    public static function need(bool $ok,string $reason): void { if(!$ok)throw SifException::conflict($reason); }
    public static function exactKeys(array $v,array $wanted): void { $keys=array_keys($v);sort($keys);sort($wanted);self::need($keys===$wanted,'HISTORICAL_ANNULMENT_FIELDS_CHANGED'); }
}
