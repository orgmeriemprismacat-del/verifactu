<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * #2113 transitional DEV fence for the original individual CURS order.
 * Signed evidence/DS_ORDER are retained by the existing queue/incident path.
 * Never reinterpret an original order as WITHDRAWN_COURSE_DEBT.
 */
final class RedsysCancellationCallbackFence
{
    public function run(\PDO $web, array $job, callable $process, \PDO $sif): array
    {
        $type=strtoupper(trim((string) ($job['SOURCE_TYPE'] ?? '')));
        ManualLinkedRuntime::assertCoherentFence();
        if ((getenv('SIF_ENV') !== 'development'&&!ManualLinkedRuntime::fenceEnabled())
            || !in_array($type,['CURS','USOC_ALUMNE','PACK','GRUP'],true)) {
            return $process();
        }

        if(ManualLinkedRuntime::fenceEnabled()){
            TransitionalBusinessRuntime::assertDatabase($sif,'sif');
            TransitionalBusinessRuntime::assertDatabase($web,'web');
        }
        $snapshot = json_decode((string) ($job['SNAPSHOT_JSON'] ?? ''), true);
        $id = (string) ($job['SOURCE_ID'] ?? '');
        $idpag = (string) ($snapshot['payment']['idpag'] ?? '');
        if (in_array($type,['PACK','GRUP'],true)) {
            if (!is_array($snapshot) || !preg_match('/^[1-9][0-9]*$/D',$idpag)
                || !is_array($snapshot['items']??null))
                throw SifException::conflict('CUR010 shared callback frozen identity missing');
            return CourseCancellationIngressFence::withIdpag($sif,$web,(int)$idpag,$process,$snapshot['items']);
        }
        if (!is_array($snapshot) || !preg_match('/^[1-9][0-9]*$/D', $id)
            || !preg_match('/^[1-9][0-9]*$/D', $idpag)
            || (string) ($snapshot['inscription']['ID'] ?? '') !== $id) {
            throw SifException::conflict('Original course callback identity is not verifiable');
        }

        if ($web === $sif || $web->inTransaction() || $sif->inTransaction()) {
            throw SifException::unavailable('Cancellation callback fence requires independent WEB and SIF sessions');
        }

        if ($type==='USOC_ALUMNE') {
            return CourseCancellationIngressFence::withEnrollment($sif,$web,(int)$id,(int)$idpag,$snapshot['inscription'],$process);
        }
        // Acquire the edition exclusion before the per-enrollment WEB lock.
        // A signed late authorization remains in the original queue; it is
        // never converted to an ordinary settlement by this adapter.
        return CourseCancellationIngressFence::withEnrollment($sif,$web,(int)$id,(int)$idpag,$snapshot['inscription'],
            fn():array=>$this->underEnrollmentLock($web,$process,$sif,$id,$idpag,$snapshot['inscription']),true);
    }

    private function underEnrollmentLock(\PDO $web,callable $process,\PDO $sif,string $id,string $idpag,array $expected):array
    {
        // Same WEB mutex as IntranetCancellationCommand and applyTransitional.
        // Lock contention is transient, not evidence that the payment failed.
        $lock = 'intra-cancel-2008:' . $id;
        $stmt = $web->prepare('SELECT GET_LOCK(?,2)');
        if (!$stmt || !$stmt->execute([$lock]) || (int) $stmt->fetchColumn() !== 1) {
            throw SifException::unavailable('Cancellation callback WEB lock unavailable');
        }
        try {
            $stmt = $web->prepare(
                'SELECT ID, IDPAG, `ANY`, MES, CURS, `INSC CURS` AS state, DATA_BAIXA FROM inscripcions WHERE ID=?'
            );
            if (!$stmt || !$stmt->execute([$id])) {
                throw SifException::unavailable('Cancellation callback WEB state unavailable');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || count($rows) !== 1
                || (string) ($rows[0]['ID'] ?? '') !== $id
                || (string) ($rows[0]['IDPAG'] ?? '') !== $idpag
                || [(string)($rows[0]['ANY']??''),(string)($rows[0]['MES']??''),(string)($rows[0]['CURS']??'')]
                    !==[(string)($expected['ANY']??''),(string)($expected['MES']??''),(string)($expected['CURS']??'')]
                || !array_key_exists('DATA_BAIXA', $rows[0])
                || !isset($rows[0]['state'])) {
                throw SifException::conflict('Original course callback WEB identity changed; reconcile signed receipt');
            }
            if ((string) $rows[0]['state'] === 'X'
                || !in_array((string) $rows[0]['DATA_BAIXA'], ['', '0000-00-00', '0000-00-00 00:00:00'], true)) {
                // A 409 becomes a durable queue INCIDENT via RedsysCallbackWorker.
                // Includes previously committed receipts needing postcommit review:
                // do not replay legacy projection or send ordinary payment notices.
                throw SifException::conflict('REDSYS_CALLBACK_AFTER_WITHDRAWAL: reconcile signed receipt before any settlement');
            }
            // The economic decision can commit in SIF before WEB changes to X.
            // A crash in that gap must not turn a late authorization into an
            // ordinary CHARGE, invoice or notice. Read the durable canonical
            // case while the same WEB mutex excludes the cancellation executor.
            try {
                $case = $sif->prepare(
                    "SELECT REQUEST_ID, ENROLLMENT_ID, STATE FROM enrollment_cancellation_case
                     WHERE ENROLLMENT_ID=? AND STATE IN ('ECONOMIC_FISCAL_APPLIED',
                         'ACADEMIC_REVIEW_REQUIRED','ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED')
                     LIMIT 2"
                );
                if (!$case || !$case->execute([$id])) {
                    throw SifException::unavailable('Cancellation callback SIF state unavailable');
                }
                $applied = $case->fetchAll(\PDO::FETCH_ASSOC);
                if (!is_array($applied)) {
                    throw SifException::unavailable('Cancellation callback SIF state unavailable');
                }
            } catch (\PDOException $failure) {
                // Inaccessible SIF state is retryable, never proof of absence.
                throw SifException::unavailable('Cancellation callback SIF state unavailable');
            }
            if ($applied !== []) {
                throw SifException::conflict('REDSYS_CALLBACK_DURING_WITHDRAWAL: reconcile signed receipt before any settlement');
            }
            // Keep the lock across fiscal work AND WEB projection/notice enqueue.
            return $process();
        } finally {
            $release = $web->prepare('SELECT RELEASE_LOCK(?)');
            if (!$release || !$release->execute([$lock]) || (int) $release->fetchColumn() !== 1) {
                throw SifException::unavailable('Cancellation callback WEB lock release failed');
            }
        }
    }
}
