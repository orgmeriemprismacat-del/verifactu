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

    /** One validator for both staged HTTP and CLI; never rewrite a signed
     * envelope or synthesize a reservation/application selector. */
    public function inspect(array $document,string $source):array
    {
        $verified=(new RefundRegistrationEvidenceVerifier($this->config))->verify($document,$source);
        $plan=(new RefundRegistrationSourceResolver())->receiptPlan($verified);
        if(($this->config['refund_registration']['transitional_only']??false)===true)
            RefundRegistrationTransitionalScope::assertPlan($verified,$plan);
        elseif(RefundRegistrationReservationScope::selectors($plan['parts'])['cases']!==[])
            throw SifException::conflict('Signed FAC044 reserve selectors require the transitional boundary');
        return $verified;
    }

    /** Counts only: no case identifiers, lots or beneficiary data leave
     * private custody in the import response/audit summary. */
    public static function selectorSummary(array $verified):array
    {
        $scope=RefundRegistrationReservationScope::selectors($verified['allocations']);
        return ['member_case_count'=>count($scope['cases']),
            'member_part_count'=>count($scope['parts']),
            'usoc_entity_parts'=>count(RefundRegistrationSourceResolver::selectKind($verified,'USOC')['allocations']),
            'credit_application_parts'=>count(array_filter($verified['allocations'],static fn($p)=>isset($p['uuid_application'])))];
    }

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
        $verified=$this->inspect($document,$source);
        return [$document, $source];
    }

    /** Both CLI and HTTP hold the same receipt lock until the gateway commits.
     * Read failures and lock contention remain attributable audit attempts.
     */
    public function run(PDO $db, PaymentActionGateway $gateway, array $audit, callable $read): array
    {
        $attempt = $gateway->begin($audit);
        $lock = null;
        $error = null;
        try {
            [$document, $source] = $read();
            $verified=$this->inspect($document,$source);
            $environment = strtoupper($verified['environment']);
            if ($environment !== ($audit['source_environment'] ?? null)) {
                throw SifException::conflict('Refund intake environment differs from audit context');
            }
            $digest = $verified['source_evidence_sha256'];
            $lock = RefundRegistrationReceiptClaim::acquire($db, $environment, $digest);
            $result = $gateway->runStarted($attempt, function (PDO $tx) use ($audit, $document, $source, $verified, $environment, $digest): array {
                if (($this->config['refund_registration']['transitional_only'] ?? false) === true) {
                    $previous = RefundRegistrationReceiptClaim::imported($tx, $environment, $digest);
                    if ($previous !== null) {
                        if (!hash_equals($previous, $verified['evidence_id'])) {
                            throw SifException::conflict('Receipt already has a different imported attestation; review original');
                        }
                        // Re-read and verify custody. Identical replay must not append a second import.
                        return (new RefundRegistrationEvidenceSource($this->config))->import($document, $source);
                    }
                }
                return $this->publish($tx, $audit, $document, $source,$verified);
            });
        } catch (\Throwable $e) {
            $error = $e;
            $attempt->fail($e);
            throw $e;
        } finally {
            if ($lock !== null) {
                try { RefundRegistrationReceiptClaim::release($db, $lock); }
                catch (\Throwable $release) { if ($error === null) throw $release; }
            }
        }
        return $result;
    }

    /** Shared CLI and HTTP audit contract, inside the existing gateway transaction. */
    private function publish(PDO $db, array $audit, array $document, string $source,array $verified): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Refund evidence intake requires a transaction');
        $result = (new RefundRegistrationEvidenceSource($this->config))->import($document, $source);
        (new SifAuditEventRepository())->append($db, array_replace($audit, [
            'action' => 'REFUND_EVIDENCE_IMPORTED', 'result' => 'SUCCEEDED',
            'resource_type' => 'REFUND_EVIDENCE', 'resource_id' => $result['evidence_id'],
            'changeset' => ['version' => RefundRegistrationEvidenceVerifier::VERSION,
                'evidence_id' => $result['evidence_id'], 'source_sha256' => hash('sha256', $source),
                'key_id' => $document['key_id'], 'selectors'=>self::selectorSummary($verified), 'creates_payment' => false],
        ]));
        return $result;
    }
}
