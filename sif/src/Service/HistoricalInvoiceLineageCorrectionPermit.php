<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Exact reviewed documentary annotations; never a general lineage writer. */
final class HistoricalInvoiceLineageCorrectionPermit
{
    public const FORMAT = 'PRISMA_UC011_REVIEWED_LINEAGE_ANNOTATIONS3_V1';
    public const DECISION_ID = 'DEC-UC011-HISTORICAL-LINEAGE-CORRECTION-2026-11-05-01';
    public const POLICY_SHA256 = '791da4c8a78bbf68e41a855f1e2dab2b4b833183600b480b3ba94c7710be3e95';
    public const APPROVAL_SHA256 = 'e7680c055ab15c2af8b27edd792fc0c11e8de442732fc9e8419ce92d9c9afd78';
    public const ARTIFACT_SHA256 = '42445aeab95463151b6b71eb6c747fb1e0c207fea64d78f4f77ca90b7c07ec2e';
    public const BINDINGS_SHA256 = '3797aa99f0b77a971b4e4f4c993910bc155adedde3592ee94bbccafe3f9c8042';
    public const BODY_SHA256 = '522814770247d8778d55b8631be7554e72fd1d24d494077ff44487f1772bb761';
    public const OPERATION_LEAVES = ['8d06d13133363fa9d10049c75f37e4bd301a1d2428fc5d645fce3d4899434524','f7da10e8e5b18c21d1c157d99b726d07d2eedd13761282f4b8d0828fa14aed01','eeed98468f836d0ccfa9e8e211f7d341f65ae8c40834a76bef2b57ed7e99fecd'];
    public const ACTION = 'CORRECTED_HISTORICAL_LINEAGE';

    private function __construct(private array $document) {}

    public static function fromJson(string $bytes, string $expectedSha256): self
    {
        self::need($expectedSha256 === self::ARTIFACT_SHA256 && strlen($bytes) <= 1048576
            && hash_equals($expectedSha256, hash('sha256', $bytes)), 'Reviewed lineage artifact digest differs');
        try { $d = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw SifException::validation('Invalid lineage annotation artifact'); }
        self::need(is_array($d) && !array_is_list($d), 'Lineage artifact object required');
        $keys = array_keys($d); sort($keys);
        $expected = ['format','decision_id','policy_sha256','approval_sha256','bindings_sha256','body_sha256','operations','expected_graph']; sort($expected);
        self::need($keys === $expected && $d['format'] === self::FORMAT && $d['decision_id'] === self::DECISION_ID
            && $d['policy_sha256'] === self::POLICY_SHA256 && $d['approval_sha256'] === self::APPROVAL_SHA256
            && $d['bindings_sha256'] === self::BINDINGS_SHA256 && $d['body_sha256'] === self::BODY_SHA256,
            'Lineage artifact policy or fields differ');
        self::need(is_array($d['operations']) && array_is_list($d['operations']) && count($d['operations']) === 3
            && self::hash($d['operations']) === self::BINDINGS_SHA256
            && is_array($d['expected_graph']) && count($d['expected_graph']) === 9
            && self::hash($d['expected_graph']) === self::BODY_SHA256, 'Exact reviewed lineage cohort required');
        foreach ($d['operations'] as $operation) self::assertCompiledOperation($operation);
        return new self($d);
    }

    public function operations(): array { return $this->document['operations']; }
    public function expectedGraph(): array { return $this->document['expected_graph']; }

    public static function hash(array $value): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash(['historical_lineage_material'=>$value]);
    }

    public static function normalizeRows(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            self::need(is_array($row), 'Expected scalar database row');
            foreach ($row as &$v) {
                self::need($v === null || is_scalar($v), 'Expected scalar database cell');
                if ($v !== null) $v = (string) $v;
            }
            unset($v); $result[] = $row;
        }
        usort($result, static fn(array $a,array $b): int => (int)$a['ID'] <=> (int)$b['ID']);
        return $result;
    }

    public static function assertCompiledOperation(array $operation): void
    {
        self::need(in_array(self::hash($operation), self::OPERATION_LEAVES, true), 'Unreviewed lineage operation');
    }

    public static function annotation(array $operation): array
    {
        self::assertCompiledOperation($operation);
        return ['format'=>'PRISMA_CORRECTED_HISTORICAL_LINEAGE_ANNOTATION_V1',
            'decision_id'=>self::DECISION_ID,'policy_sha256'=>self::POLICY_SHA256,
            'approval_sha256'=>self::APPROVAL_SHA256,'artifact_sha256'=>self::ARTIFACT_SHA256,
            'bindings_sha256'=>self::BINDINGS_SHA256,'body_sha256'=>self::BODY_SHA256,
            'operation'=>$operation,'raw_edge_and_historical_material_preserved'=>true,
            'new_payment_refund_fiscal_record_or_entitlement'=>false];
    }

    public static function before(array $operation): array
    {
        self::assertCompiledOperation($operation);
        return ['raw_edge'=>$operation['raw_edge'],'effective_parent_before_annotation'=>$operation['raw_parent']];
    }

    public static function correlation(): string { return 'UC011_LINEAGE:' . self::ARTIFACT_SHA256; }

    public static function need(bool $condition, string $message): void
    {
        if (!$condition) throw SifException::conflict($message);
    }
}
