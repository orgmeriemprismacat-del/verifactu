<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc111JasomStageTrustedContextSource.php');
require_once PrismaWebLayout::path('inc/Uc111JasomStageTrustedContext.php');
// Production loads the actual #1109 source inspector and CAS transitions.
// Isolated unit tests may predeclare synthetic doubles without touching DB.
if (!class_exists('Uc111JasomStageOutboxDelivery', false)) {
    require_once PrismaWebLayout::path('inc/Uc111JasomStageOutboxDelivery.php');
}
if (!class_exists('Uc111JasomStageSourceInspector', false)) {
    require_once PrismaWebLayout::path('inc/Uc111JasomStageSourceInspector.php');
}
if (!class_exists('Uc111JasomStageSessionGuard', false)) {
    require_once PrismaWebLayout::path('inc/Uc111JasomStageSessionGuard.php');
}
if (!class_exists('Uc111JasomEnrollmentFacts', false)) {
    require_once PrismaWebLayout::path('inc/Uc111JasomEnrollmentFacts.php');
}

/**
 * Backend-only orchestration for #1109 outbox and #1018 HMAC client.
 * No built-in identity/fiscal resolver or default scheduled/HTTP entrypoint.
 * Requires an approved context source and an explicit one-shot CLI opt-in.
 */
final class Uc111JasomStageDispatchCoordinator
{
    public function __construct(
        private Uc111JasomStageTrustedContextSource $source,
        private object $client
    ) {
        if (!is_callable([$client, 'stageCommitted'])) {
            throw new InvalidArgumentException('UC111_STAGE_TRANSPORT_CONTRACT_REQUIRED');
        }
    }

    /**
     * @return array{ok:bool,stage_status:string} No UUIDs/person identifiers.
     */
    public function dispatch(mysqli $webDb, int $idInsc): array
    {
        if (PHP_SAPI !== 'cli'
            || !in_array((string) getenv('SIF_ENV'), ['development', 'test', 'preproduction'], true)
            || getenv('UC111_STAGE_OUTBOX_DISPATCH_ENABLED') !== '1'
            || getenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED') !== '1') {
            throw new RuntimeException('UC111_STAGE_DISPATCH_DISABLED',503);
        }
        // Runtime integration MUST supply a fresh, dedicated non-pooled WEB
        // connection with no explicit business transaction. mysqli does not
        // expose a reliable portable inTransaction() property to test here.
        // The consumer must NOT create a receipt, invoice, person or fiscal
        // payload; these are fully persisted/approved prerequisites.
        // A caller cannot bypass the selector's clean WEB session contract.
        // No reads, claim or remote request under uncommitted WEB writes.
        Uc111JasomStageSessionGuard::assertOutsideTransaction($webDb);
        $first=Uc111JasomStageSourceInspector::inspect($webDb,$idInsc);
        // Academic facts are persisted WEB witnesses, never fiscal or person
        // authority. They still must remain identical across the remote call.
        $facts=Uc111JasomEnrollmentFacts::witness($webDb,$idInsc);
        if ($facts['idpag']!==$first['idpag']) {
            throw new RuntimeException('UC111_STAGE_ACADEMIC_SOURCE_CHANGED',503);
        }
        $raw=$this->source->resolve($webDb,$idInsc,$first['idpag'],$first['fingerprint']);
        $context=Uc111JasomStageTrustedContext::validate(
            $raw,$idInsc,$first['idpag'],$first['fingerprint']
        );
        // A resolver must not leave the CAS claim inside its own transaction.
        // Otherwise closing/rolling back the session could restore PENDING.
        Uc111JasomStageSessionGuard::assertOutsideTransaction($webDb);
        // Resolve-before-claim: no network and no claim without authorization.
        $token=Uc111JasomStageOutboxDelivery::claim($webDb,$idInsc);
        try {
            $second=Uc111JasomStageSourceInspector::inspect($webDb,$idInsc,'PROCESSING',$token);
            if ($second!==$first) {
                throw new RuntimeException('UC111_STAGE_SOURCE_CHANGED');
            }
            $secondFacts=Uc111JasomEnrollmentFacts::witness($webDb,$idInsc);
            if ($secondFacts['idpag']!==$second['idpag']
                || !hash_equals($facts['sha256'],$secondFacts['sha256'])) {
                throw new RuntimeException('UC111_STAGE_ACADEMIC_SOURCE_CHANGED');
            }
            // Identity and fiscal authority may have been revoked or edited
            // between resolver read and claim; require an identical second
            // independently verified view before sending any PAY traffic.
            $rechecked=$this->source->resolve($webDb,$idInsc,$second['idpag'],$second['fingerprint']);
            $checked=Uc111JasomStageTrustedContext::validate(
                $rechecked,$idInsc,$second['idpag'],$second['fingerprint']
            );
            if (!hash_equals($context['seal'],$checked['seal'])) {
                throw new RuntimeException('UC111_STAGE_TRUSTED_CONTEXT_CHANGED');
            }
        } catch (Throwable $failure) {
            $this->review($webDb,$idInsc,$token,'SOURCE_CHANGED');
            throw new RuntimeException('UC111_STAGE_REVIEW_REQUIRED',503);
        }
        // The trusted resolver may have changed this mysqli session while
        // checking identity/price: recheck immediately before the PAY POST.
        try {
            Uc111JasomStageSessionGuard::assertOutsideTransaction($webDb);
        } catch (Throwable $failure) {
            $this->review($webDb,$idInsc,$token,'SOURCE_CHANGED');
            throw new RuntimeException('UC111_STAGE_REVIEW_REQUIRED',503);
        }
        try {
            // Existing #1018 HTTPS+HMAC client: only AFTER WEB commit/claim.
            $operation=$this->client->stageCommitted(
                $idInsc,$checked['party_key'],$checked['price']
            );
        } catch (Throwable $failure) {
            // A timeout or transport exception cannot prove PAY did nothing.
            $this->review($webDb,$idInsc,$token,'NETWORK_OUTCOME_UNKNOWN');
            throw new RuntimeException('UC111_STAGE_REVIEW_REQUIRED',503);
        }
        try {
            if (!is_array($operation)) {
                throw new RuntimeException('UC111_STAGE_REMOTE_RESULT_UNTRUSTED');
            }
            Uc111JasomStageOutboxDelivery::assertSuccessfulStageResult($operation);
        } catch (Throwable $failure) {
            $this->review($webDb,$idInsc,$token,'PAY_RESULT_UNTRUSTED');
            throw new RuntimeException('UC111_STAGE_REVIEW_REQUIRED',503);
        }
        // PAY may have accepted the stage while the WEB enrollment or
        // authority changed in transit. Never ACK a success against a stale
        // enrollment/identity/fiscal snapshot: retain the PAY result for
        // operator reconciliation instead of sending another stage request.
        try {
            $afterPay=Uc111JasomStageSourceInspector::inspect(
                $webDb,$idInsc,'PROCESSING',$token
            );
            if ($afterPay!==$first) {
                throw new RuntimeException('UC111_STAGE_SOURCE_CHANGED_AFTER_PAY');
            }
            $afterFacts=Uc111JasomEnrollmentFacts::witness($webDb,$idInsc);
            if ($afterFacts['idpag']!==$afterPay['idpag']
                || !hash_equals($facts['sha256'],$afterFacts['sha256'])) {
                throw new RuntimeException('UC111_STAGE_ACADEMIC_SOURCE_CHANGED_AFTER_PAY');
            }
            $finalRaw=$this->source->resolve(
                $webDb,$idInsc,$afterPay['idpag'],$afterPay['fingerprint']
            );
            $finalContext=Uc111JasomStageTrustedContext::validate(
                $finalRaw,$idInsc,$afterPay['idpag'],$afterPay['fingerprint']
            );
            if (!hash_equals($checked['seal'],$finalContext['seal'])) {
                throw new RuntimeException('UC111_STAGE_CONTEXT_CHANGED_AFTER_PAY');
            }
        } catch (Throwable $failure) {
            $this->review($webDb,$idInsc,$token,'SOURCE_CHANGED');
            throw new RuntimeException('UC111_STAGE_REVIEW_REQUIRED',503);
        }
        try {
            // Never stage an ACK in an implicit transaction opened by the
            // final post-PAY source/authority verification.
            Uc111JasomStageSessionGuard::assertOutsideTransaction($webDb);
            $commercialHash=null;
            if (preg_match('/^WEB:JASOM:'.$idInsc.':([a-f0-9]{64})$/D',
                $checked['price']['price_source_ref'],$sourceRefMatch)===1) {
                $commercialHash=$sourceRefMatch[1];
            }
            Uc111JasomStageOutboxDelivery::acknowledge(
                $webDb,$idInsc,$token,$operation,$first['idpag'],$commercialHash
            );
        } catch (Throwable $failure) {
            // ACK might have committed before the connection failed. Do not
            // claim a successful receipt or issue a second request.
            $this->review($webDb,$idInsc,$token,'NETWORK_OUTCOME_UNKNOWN');
            throw new RuntimeException('UC111_STAGE_REVIEW_REQUIRED',503);
        }
        return ['ok'=>true,'stage_status'=>'ACKNOWLEDGED'];
    }

    private function review(mysqli $db,int $id,string $token,string $reason): void
    {
        try {
            // Do not write a misleading, uncommitted review inside a resolver's
            // transaction. The already committed PROCESSING claim blocks retry.
            Uc111JasomStageSessionGuard::assertOutsideTransaction($db);
            Uc111JasomStageOutboxDelivery::requireReview($db,$id,$token,$reason);
        }
        catch (Throwable $ignored) { /* PROCESSING remains non-retryable. */ }
    }
}
