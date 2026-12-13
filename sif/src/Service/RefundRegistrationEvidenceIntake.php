<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Private intake only: no payment, reservation, projection or notification writer. */
final class RefundRegistrationEvidenceIntake
{
    public function __construct(private array $config) {}

    /** Only a separately authorized DEV/TEST operator can import a staged signed envelope. */
    public function authorizeHttp(array $actor): string
    {
        $p = $this->config['refund_registration'] ?? [];
        $environment = RefundRegistrationEvidenceVerifier::environment((string) ($this->config['env'] ?? ''));
        if (!in_array($environment, ['development', 'test'], true)
            || ($p['transitional_only'] ?? false) !== true
            || ($p['evidence_import_enabled'] ?? false) !== true
            || ($p['evidence_http_import_enabled'] ?? false) !== true) {
            throw SifException::forbidden('Staged refund evidence intake is disabled');
        }
        $allowedActor = $p['evidence_http_import_actor'] ?? null;
        if (!is_string($allowedActor) || trim($allowedActor) === ''
            || !is_string($actor['actor_id'] ?? null) || !hash_equals($allowedActor, $actor['actor_id'])) {
            throw SifException::forbidden('Refund evidence intake actor is not authorized');
        }
        $normalize = static fn (array $roles): array => array_map(
            static fn (string $role): string => strtoupper(trim($role)), array_values(array_filter($roles, 'is_string')));
        $granted = array_values(array_intersect($normalize((array) ($actor['roles'] ?? [])), $normalize((array) ($p['write_roles'] ?? []))));
        if ($granted === []) throw SifException::forbidden('Refund evidence intake requires a write role');
        return $granted[0];
    }

    /** The caller supplies only the canonical envelope digest, never a filesystem path. */
    public function readStaged(array $input): array
    {
        if (array_keys($input) !== ['evidence_id'] || !is_string($input['evidence_id'])
            || !preg_match('/^[a-f0-9]{64}$/D', $input['evidence_id'])) {
            throw SifException::validation('Refund intake requires a canonical evidence identifier');
        }
        $p = $this->config['refund_registration'] ?? [];
        $stage = $p['evidence_staging_dir'] ?? '';
        $custody = $p['private_evidence_dir'] ?? '';
        if (!is_string($stage) || !is_string($custody)) throw SifException::unavailable('Refund intake directories are unavailable');
        $stage = RefundRegistrationEvidenceSource::assertPrivateDirectory($stage);
        $custody = RefundRegistrationEvidenceSource::assertPrivateDirectory($custody);
        if ($stage === $custody || str_starts_with($stage, $custody . '/') || str_starts_with($custody, $stage . '/')) {
            throw SifException::unavailable('Refund staging and custody must be separate');
        }
        $id = $input['evidence_id'];
        $json = RefundRegistrationEvidenceSource::readPrivateFile($stage . '/' . $id . '.json', 131072);
        try { $document = json_decode($json, true, 32, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { throw SifException::validation('Staged refund attestation is not valid JSON'); }
        if (!is_array($document) || array_is_list($document)
            || !hash_equals($id, RefundRegistrationEvidenceVerifier::documentId($document))) {
            throw SifException::conflict('Staged refund attestation does not match its identifier');
        }
        $source = RefundRegistrationEvidenceSource::readPrivateFile($stage . '/' . $id . '.source', 4 * 1024 * 1024);
        $verified = (new RefundRegistrationEvidenceVerifier($this->config))->verify($document, $source);
        RefundRegistrationTransitionalScope::assertPlan($verified, (new RefundRegistrationSourceResolver())->plan($verified));
        return [$document, $source];
    }

    /** Shared CLI and HTTP audit contract, inside the existing gateway transaction. */
    public function publish(PDO $db, array $audit, array $document, string $source): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Refund evidence intake requires a transaction');
        $result = (new RefundRegistrationEvidenceSource($this->config))->import($document, $source);
        (new SifAuditEventRepository())->append($db, array_replace($audit, [
            'action' => 'REFUND_EVIDENCE_IMPORTED', 'result' => 'SUCCEEDED',
            'resource_type' => 'REFUND_EVIDENCE', 'resource_id' => $result['evidence_id'],
            'changeset' => ['version' => RefundRegistrationEvidenceVerifier::VERSION,
                'evidence_id' => $result['evidence_id'], 'source_sha256' => hash('sha256', $source),
                'key_id' => $document['key_id'], 'creates_payment' => false],
        ]));
        return $result;
    }
}
