<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocCourseChangePricingReader;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Repository\UsocLifecycleExecutionRepository;

/** Authenticated preparation only; never closes enrollments or invokes fiscal effects. */
final class UsocCourseChangeCommandService
{
    public function __construct(
        private \PDO $db,
        private UsocCourseChangePricingReader $pricing,
        private UsocFinancingCaseRepository $cases,
        private UsocLifecycleExecutionRepository $executions,
        private UsocCourseChangePreviewService $previews,
        private UsocCourseChangeExecutionPreparationService $preparation
    ) {}

    public function preview(\PDO $web, ?\PDO $intranet, int $idInsc, int $idpag, array $target): array
    {
        $this->requireCase($idInsc, $idpag);
        $resolved = $this->pricing->load($web, $intranet, $idInsc, $idpag, $target);
        return ['ok' => true, 'pricing' => $resolved,
            'pricing_fingerprint' => UsocCourseChangePricingReader::fingerprint($resolved),
            'preview' => $this->previews->preview($this->db, $idInsc, $idpag, $resolved)];
    }

    public function prepare(
        \PDO $web, ?\PDO $intranet, int $idInsc, int $idpag,
        string $requestId, string $actorId, array $roles, array $target, string $expectedPricingFingerprint
    ): array {
        $requestId = $this->requestId($requestId);
        $actorId = trim($actorId);
        if ($actorId === '' || preg_match('/^[a-f0-9]{64}$/D', $expectedPricingFingerprint) !== 1) {
            throw SifException::validation('USOC preparation requires actor and preview pricing fingerprint');
        }
        $selector = UsocCourseChangePricingReader::targetRequest($target);
        $existing = $this->executions->findByRequestId($this->db, $requestId);
        if ($existing !== null) {
            $this->assertOwner($existing, $actorId);
            if ((int) $existing['ID_INSC'] !== $idInsc || (int) $existing['IDPAG'] !== $idpag) {
                throw SifException::conflict('USOC course change source differs from original request');
            }
            $request = $this->decode($existing['REQUEST_JSON'] ?? '', 'USOC request');
            $resolved = $request['target'] ?? null;
            if (!is_array($resolved) || !is_array($resolved['target_request'] ?? null)
                || UsocCourseChangePricingReader::fingerprint($resolved['target_request']) !== UsocCourseChangePricingReader::fingerprint($selector)) {
                throw SifException::conflict('USOC course change target differs from original request');
            }
        } else {
            $this->requireCase($idInsc, $idpag);
            $resolved = $this->pricing->load($web, $intranet, $idInsc, $idpag, $target);
        }
        $fingerprint = UsocCourseChangePricingReader::fingerprint($resolved);
        if (!hash_equals($fingerprint, $expectedPricingFingerprint)) {
            throw SifException::conflict('USOC target price changed; preview again before preparing');
        }
        $result = $this->preparation->prepare($this->db, $idInsc, $idpag, $requestId, $actorId, $roles,
            UsocCourseChangePricingReader::canonical($resolved));
        return ['ok' => true, 'preparation' => $result, 'pricing' => $resolved, 'pricing_fingerprint' => $fingerprint];
    }

    public function status(string $actorId, string $requestId): array
    {
        $row = $this->executions->findByRequestId($this->db, $this->requestId($requestId));
        if ($row === null) throw SifException::conflict('USOC course change execution not found');
        $this->assertOwner($row, trim($actorId));
        $request = $this->decode($row['REQUEST_JSON'] ?? '', 'USOC request');
        $plan = $this->decode($row['PLAN_JSON'] ?? '', 'USOC plan');
        $result = trim((string) ($row['RESULT_JSON'] ?? '')) === '' ? [] : $this->decode($row['RESULT_JSON'], 'USOC result');
        return ['ok' => true, 'execution' => [
            'request_id' => (string) $row['REQUEST_ID'], 'uuid_execution' => (string) $row['UUID_EXECUTION'],
            'id_insc' => (int) $row['ID_INSC'], 'idpag' => (int) $row['IDPAG'],
            'operation' => 'course_change', 'state' => (string) $row['STATE'],
            'phase' => (string) ($result['phase'] ?? $row['STATE']),
            'review_reason' => $row['REVIEW_REASON'] ?? null,
            'pricing' => $request['target'] ?? null, 'preview' => $plan,
            'result' => $result, 'can_execute' => false,
        ]];
    }

    private function requireCase(int $idInsc, int $idpag): void
    {
        if ($idInsc <= 0 || $idpag <= 0) throw SifException::validation('Invalid USOC source identity');
        $case = $this->cases->findByInscriptionAndIdpag($this->db, $idInsc, $idpag);
        if ($case === null) throw SifException::conflict('USOC course change requires an existing financing case');
        if (in_array((string) ($case['STATUS'] ?? ''), ['REVIEW_REQUIRED', 'CANCELLED'], true)) {
            throw SifException::conflict('USOC source case is not available for preparation');
        }
    }

    private function assertOwner(array $row, string $actorId): void
    {
        if (($row['OPERATION'] ?? '') !== 'COURSE_CHANGE') throw SifException::conflict('Request belongs to another operation');
        if ($actorId === '' || ($row['ACTOR_ID'] ?? '') !== $actorId) {
            throw SifException::forbidden('USOC course change belongs to another actor');
        }
    }

    private function requestId(string $value): string
    {
        if (preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $value) !== 1) throw SifException::validation('Invalid USOC request id');
        return $value;
    }

    private function decode(mixed $json, string $label): array
    {
        if (!is_string($json)) throw SifException::conflict('Invalid stored ' . $label);
        $result = json_decode($json, true);
        if (!is_array($result)) throw SifException::conflict('Invalid stored ' . $label);
        return $result;
    }
}
