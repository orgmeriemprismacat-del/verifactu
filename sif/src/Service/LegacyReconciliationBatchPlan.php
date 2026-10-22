<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Tools\Uc082\RunIdentity;

/** Adapts the existing #926/#918 contracts; does not recreate either comparator. */
final class LegacyReconciliationBatchPlan
{
    public function __construct(
        private RunIdentity $identity,
        private LegacyDivergenceSnapshotInspector $inspector
    ) {}

    public function prepare(array $manifest, string $sifBytes, string $webBytes): array
    {
        if (!in_array($manifest['rule_version'] ?? '', ['UC082-IDENTITY-V1','UC082-IDENTITY-V2'], true)) {
            throw new \InvalidArgumentException('Unsupported UC082 rule version');
        }
        foreach (['SIF', 'WEB'] as $name) {
            $capture = $manifest['sources'][$name]['captured_at'] ?? null;
            // Caller guard for UC082-PRECISION-01; original #926 stays unchanged.
            if (!is_string($capture) || preg_match(
                '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,6})?(?:Z|[+-]\d\d:\d\d)$/D',
                $capture
            ) !== 1) throw new \InvalidArgumentException('Unsupported capture precision');
        }
        $identity = $this->identity->inspect($manifest, $sifBytes, $webBytes);
        if ($identity['status'] === 'INCOMPLETE_SOURCE_SCOPE') {
            throw new \InvalidArgumentException('Cannot persist an incomplete capture as a lot');
        }
        $sif = json_decode($sifBytes, true, 64, JSON_THROW_ON_ERROR);
        $web = json_decode($webBytes, true, 64, JSON_THROW_ON_ERROR);
        foreach (['SIF' => [$sif, $sifBytes], 'WEB' => [$web, $webBytes]] as $name => [$data, $bytes]) {
            if (!is_array($data)
                || ($data['captured_at'] ?? null) !== $manifest['sources'][$name]['captured_at']
                || hash('sha256', $bytes) !== $manifest['sources'][$name]['cursor']) {
                throw new \InvalidArgumentException('Capture descriptor does not identify its bytes');
            }
            // Additional V2 evidence is derived only from the captured bytes.
            // Older offline inventories without a finish marker remain readable,
            // but they cannot prove that a later economic read was posterior.
            if (array_key_exists('read_finished_at', $data)) {
                $rawFinished = $data['read_finished_at'];
                if (!is_string($rawFinished) || preg_match(
                    '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,6})?(?:Z|[+-]\d\d:\d\d)$/D',
                    $rawFinished
                ) !== 1) throw new \InvalidArgumentException('UC082_INVALID_READ_FINISHED_AT');
                try {
                    $finished = new \DateTimeImmutable($rawFinished);
                    // getLastErrors must be checked immediately: parsing the
                    // following start timestamp would otherwise erase warnings.
                    $errors = \DateTimeImmutable::getLastErrors();
                    $started = new \DateTimeImmutable($data['captured_at']);
                } catch (\Exception $error) {
                    throw new \InvalidArgumentException('UC082_INVALID_READ_FINISHED_AT', 0, $error);
                }
                if ((is_array($errors) && ($errors['warning_count'] || $errors['error_count']))
                    || $finished < $started) {
                    throw new \InvalidArgumentException('UC082_INVALID_READ_FINISHED_AT');
                }
                $identity['source_evidence'][$name]['read_finished_at'] =
                    $finished->format('Y-m-d\TH:i:s.uP');
            }
        }
        if (!is_array($sif) || !is_array($web)
            || ($sif['system'] ?? '') !== 'SIF' || ($web['system'] ?? '') !== 'WEB'
            || ($sif['environment'] ?? null) !== ($web['environment'] ?? null)
            || !in_array($sif['environment'] ?? '', ['development','preproduction'], true)
            || !is_array($sif['scope_ids'] ?? null) || !is_array($web['scope_ids'] ?? null)
            || $sif['scope_ids'] !== $web['scope_ids'] || $sif['scope_ids'] === []
            || count($sif['scope_ids']) > 1000
            || !is_array($sif['sif_invoices'] ?? null)
            || !is_array($sif['sif_relations'] ?? null)
            || !is_array($web['legacy_inscriptions'] ?? null)
            || !array_is_list($sif['sif_invoices']) || !array_is_list($sif['sif_relations'])
            || !array_is_list($web['legacy_inscriptions'])
            || count($sif['sif_invoices']) > 2000 || count($web['legacy_inscriptions']) > 1000
            || count($sif['sif_relations']) > 10000) {
            throw new \InvalidArgumentException('Invalid bounded capture');
        }
        $ids = [];
        if (LegacyReconciliationSnapshotCapture::scope($sif['scope_ids']) !== $sif['scope_ids']
            || $manifest['scope_key'] !== $sif['environment'] . ':INSCRIPCIO:'
                . hash('sha256', json_encode($sif['scope_ids']))) {
            throw new \InvalidArgumentException('Scope metadata does not match bounded capture');
        }
        foreach ($sif['scope_ids'] as $id) {
            if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,9}$/D', $id) || isset($ids[$id])) {
                throw new \InvalidArgumentException('Invalid or duplicate capture scope');
            }
            $ids[$id] = true;
        }
        // Do not let missing out-of-scope WEB rows become invented discrepancies.
        foreach ($sif['sif_relations'] as $row) {
            if (!is_array($row) || ($row['source_type'] ?? '') !== 'INSCRIPCIO'
                || !isset($ids[(string) ($row['source_id'] ?? '')])) {
                throw new \InvalidArgumentException('SIF relation outside bounded scope');
            }
        }
        foreach ($web['legacy_inscriptions'] as $row) {
            if (!is_array($row) || !isset($ids[(string) ($row['id'] ?? '')])) {
                throw new \InvalidArgumentException('WEB row outside bounded scope');
            }
        }
        $diagnostic = $this->inspector->inspect([
            'inventory_mode' => $manifest['rule_version'] === 'UC082-IDENTITY-V1' ? 'RELATIONS_ONLY' : 'FULL',
            'scope_complete' => true,
            'sif_invoices' => $sif['sif_invoices'],
            'sif_relations' => $sif['sif_relations'],
            'legacy_inscriptions' => $web['legacy_inscriptions'],
        ]);
        if ($manifest['rule_version'] === 'UC082-IDENTITY-V2'
            && (($diagnostic['inspector_version'] ?? '') !== 'UC053-IDENTITY-V2'
                || ($diagnostic['inventory_mode'] ?? '') !== 'FULL')) {
            throw new \DomainException('UC082_FULL_INVENTORY_DEPENDENCY_MISSING');
        }
        $items = [];
        $seen = [];
        foreach ($diagnostic['items'] as $item) {
            $semantic = implode('|', [$item['source_type'], $item['source_id'],
                $item['uuid_factura'], $item['relation_type']]);
            $ordinal = $seen[$semantic] ?? 0;
            $seen[$semantic] = $ordinal + 1;
            $reference = hash('sha256', $semantic . '|' . $ordinal);
            $items[$reference] = [
                'reference' => $reference,
                'code' => $item['diagnostic_code'],
                // UUID in evidence may be absent in factura; don't violate its FK.
                'evidence' => $item,
            ];
        }
        // Even no identity differences is not a financially reconciled scope.
        $reference = hash('sha256', 'UC082|UNVERIFIED_ECONOMIC_SCOPE');
        $items[$reference] = ['reference' => $reference,
            'code' => 'ECONOMIC_SCOPE_NOT_VERIFIED',
            'evidence' => ['scope_hash' => hash('sha256', json_encode($sif['scope_ids'], JSON_THROW_ON_ERROR))]];
        ksort($items, SORT_STRING);
        foreach ($items as &$item) $item['hash'] = hash('sha256', json_encode($item, JSON_THROW_ON_ERROR));
        unset($item);
        return [
            'key' => 'UC082:' . $identity['idempotency_key_sha256'],
            'input_hash' => $identity['input_hash'],
            'plan_hash' => hash('sha256', json_encode(array_values($items), JSON_THROW_ON_ERROR)),
            'scope_hash' => hash('sha256', $manifest['scope_key']),
            'environment' => $sif['environment'],
            'rule_version' => $manifest['rule_version'],
            'inventory_mode' => $manifest['rule_version'] === 'UC082-IDENTITY-V1' ? 'RELATIONS_ONLY' : 'FULL',
            'source_evidence' => $identity['source_evidence'],
            'capture_times_differ' => $identity['capture_times_differ'],
            'items' => array_values($items),
            'diagnostic_summary' => $diagnostic['summary'],
        ];
    }
}
