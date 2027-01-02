<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository;

final class InvoiceBeforePaymentCommandService
{
    public function __construct(
        private \PDO $legacyWebDb,
        private \PDO $legacyIntranetDb,
        private InvoiceBeforePaymentLegacyPreparationService $preparation,
        private ?InvoiceBeforePaymentService $issuer = null,
        private ?\PDO $sifDb = null,
        private ?InvoiceBeforePaymentCoverageRepository $coverage = null,
        private ?InvoiceBeforePaymentIssueReadiness $issueReadiness = null
    ) {
    }

    public function preview(
        array $inscriptionIds,
        int $entityId,
        string $actorId,
        array $context = []
    ): array {
        $actorId = trim($actorId);
        if ($actorId === '') {
            throw SifException::forbidden('Invoice-before-payment actor is required');
        }

        $context['created_by'] = $actorId;

        $prepared = $this->preparation->prepare(
            $this->legacyWebDb,
            $this->legacyIntranetDb,
            $inscriptionIds,
            $entityId,
            $context,
            $this->sifDb
        );

        $this->assertPreviewCoverageAvailable($prepared['payload']['relations'] ?? []);
        $economicDraft=null;
        if (($prepared['payload']['uc004_context']['line_schema']??null)===Uc004MultilineModel::SCHEMA) {
            $targets=Uc004MultilineEconomicPlan::targets($prepared['payload']);
            $economicDraft=[
                'schema'=>Uc004MultilineEconomicPlan::SCHEMA,
                'targets'=>$targets,
                'balances'=>Uc004MultilineEconomicPlan::balances($targets),
            ];
        }
        $confirmationError = null;
        try {
            InvoiceBeforePaymentFiscalConfirmation::fromPreview(
                $prepared, $prepared['fingerprint'], $actorId, $context
            );
        } catch (SifException $error) {
            // A readable draft is not permission to issue it. Surface missing
            // fiscal data/classification without creating acceptance evidence.
            $confirmationError = ['code' => $error->getCode(), 'message' => $error->getMessage()];
        }

        $issueError = $confirmationError === null && $this->sifDb !== null
            ? $this->issueReadiness?->check($this->sifDb, $prepared, $context,$this->legacyWebDb) : null;

        // The economic boundary must remain visible even if a test/other
        // internal caller has not injected the optional readiness service.
        if (($prepared['payload']['uc004_context']['line_schema']??null)===Uc004MultilineModel::SCHEMA
            && $confirmationError===null && $issueError===null && ($this->sifDb===null||$this->issueReadiness===null)) {
            $issueError=['code'=>Uc004MultilineModel::ISSUE_BLOCK];
        }
        $mail = null;
        $mailDrafts = [];
        $mailUnavailable = false;
        if (array_key_exists('e_fact', $context)) {
            try {
                $mailDrafts=ManualWorkspaceInvoiceMail::directDrafts($prepared);
                $mail=isset($mailDrafts['CONTACT'])?$mailDrafts['CONTACT']+['preview_only'=>true]:null;
            } catch (\Throwable) {
                $mailUnavailable = true;
                $mailDrafts=['NONE'=>['fingerprint'=>hash('sha256','UC004_NO_MAIL|'.$prepared['fingerprint'])]];
            }
        }
        try { $previewIssuer = (new \Prisma\Sif\Aeat\FiscalSnapshotFactory())->previewIssuer(); }
        catch (\Throwable) { $previewIssuer = null; }
        return [
            'issuer_preview' => $previewIssuer,
            'mail_preview' => $mail,
            'mail_preview_unavailable' => $mailUnavailable,
            'mail_previews' => $mailDrafts,
            'mail_delivery_available' => ($context['mail_review']??null)===true && ManualWorkspaceInvoiceMail::directEnabled(),
            'fiscal_confirmation_ready' => $confirmationError === null,
            'fiscal_confirmation_error' => $confirmationError,
            'issuance_ready' => $confirmationError === null && $issueError === null,
            'economic_draft' => $economicDraft,
            'initial_issue_owner' => $economicDraft!==null&&$confirmationError===null&&$issueError===null?'QUALIFIED_V7':null,
            'issuance_error' => $issueError,
            // Correlate a browser-side contract rejection with the signed PAY
            // request without disclosing its identifier or fiscal data.
            'preview_reference' => substr(hash('sha256', (string) ($context['request_id'] ?? '')), 0, 16),
        ] + self::previewPayloadFields($prepared);
    }

    /** Serialize the exact prepared fiscal draft, independently of readiness.
     * Kept pure so browser/PAY wire compatibility can be tested without BD,
     * payment, issuance, mail or authorization side effects.
     */
    public static function previewPayloadFields(array $prepared): array
    {
        return [
            'ok' => true,
            'action' => 'preview',
            'emesa_abans_cobrament' => 1,
            'e_fact' => InvoiceBeforePaymentPayloadBuilder::electronicFlag($prepared['payload']),
            'fingerprint' => $prepared['fingerprint'],
            'selection' => $prepared['selection'],
            'billing' => $prepared['billing'],
            'totals' => $prepared['payload']['totals'],
            'lines' => $prepared['payload']['lines'],
            'display_lines' => Uc004InvoicePresentation::from($prepared['payload'])['lines']??$prepared['payload']['lines'],
            'context' => $prepared['payload']['uc004_context'] ?? [],
            'payload' => $prepared['payload'],
        ];
    }

    private function assertPreviewCoverageAvailable(array $relations): void
    {
        if ($this->sifDb === null || $this->coverage === null) {
            return;
        }

        $claims = $this->coverage->findClaims($this->sifDb, $relations);
        if ($claims === []) {
            return;
        }

        throw SifException::conflict(
            'One or more selected inscriptions are already claimed by an existing invoice-before-payment operation'
        );
    }

    public function confirm(
        array $inscriptionIds,
        int $entityId,
        string $actorId,
        string $expectedFingerprint,
        array $context = []
    ): array {
        $actorId = trim($actorId);
        if ($actorId === '') {
            throw SifException::forbidden('Invoice-before-payment actor is required');
        }

        $expectedFingerprint = strtolower(trim($expectedFingerprint));
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
            throw SifException::validation('Invalid invoice-before-payment expected fingerprint');
        }

        // Domain-level guard: other PHP callers must not bypass the HTTP
        // validator by providing only a known fingerprint.
        if (($context['confirmed_fiscal_snapshot'] ?? null) !== true) {
            throw SifException::validation('Internal UC069 confirm requires explicit fiscal acceptance');
        }

        $context['created_by'] = $actorId;
        // Consent authorizes this invocation; it must not alter the immutable
        // commercial/fiscal payload or the preview fingerprint.
        $preparationContext = $context;
        unset($preparationContext['confirmed_fiscal_snapshot'],$preparationContext['mail_review'],$preparationContext['delivery']);

        $prepared = $this->preparation->prepare(
            $this->legacyWebDb,
            $this->legacyIntranetDb,
            $inscriptionIds,
            $entityId,
            $preparationContext,
            $this->sifDb
        );

        if (!hash_equals($expectedFingerprint, $prepared['fingerprint'])) {
            throw SifException::conflict(
                'Invoice-before-payment preview changed before confirmation; create a new preview'
            );
        }

        if ($this->issuer === null) {
            throw SifException::unavailable('Invoice-before-payment issuer is not configured');
        }

        // UC-069: the SIF recomputes the same immutable preview and verifies
        // its explicit confirmation BEFORE issuing. Store fiscal acceptance
        // atomically with the real invoice, never in a detached best-effort log.
        $confirmation = InvoiceBeforePaymentFiscalConfirmation::fromPreview(
            $prepared, $expectedFingerprint, $actorId, $context
        );
        // Trace only: the idempotency validator excludes request/actor
        // metadata, so these authenticated fields cannot change the accepted
        // commercial/fiscal snapshot or create a second invoice on replay.
        $prepared['input']['actor_type'] = 'HUMAN';
        $prepared['input']['actor_role'] = $confirmation['actor_role'];
        $prepared['input']['request_id'] = $confirmation['request_id'];

        $deliveryChoice=($context['mail_review']??null)===true
            ? ManualWorkspaceInvoiceMail::directSelection($prepared,$context['delivery']??null) : null;
        $mailStatus=null;
        $recorder = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $issue=function(?Uc004MultilineInitialIssue $owner)use($prepared,$recorder,$confirmation,$deliveryChoice,&$mailStatus,$actorId):array{
            Uc004MultilineModel::assertIssueSupported($prepared['payload'],$owner);
            $result=$this->issuer->issueBeforePayment(
                $prepared['input'],
                static function (\PDO $db,array $invoice)use($recorder,$confirmation,$deliveryChoice,&$mailStatus):void{
                    $recorder->record($db,$confirmation,$invoice);
                    if($deliveryChoice!==null)$mailStatus=ManualWorkspaceInvoiceMail::reserveDirectUc004($db,$invoice,$confirmation,$deliveryChoice);
                },$owner
            );
            if($owner!==null){
                try{$owner->project($result,$prepared['payload']);$result['projection_status']='ACKNOWLEDGED';}
                catch(\Throwable $e){$result['projection_status']='REVIEW';error_log('UC004 multiline postcommit WEB review '.get_class($e));}
            }
            return $result;
        };
        if(($prepared['payload']['uc004_context']['line_schema']??null)===Uc004MultilineModel::SCHEMA&&$this->sifDb!==null){
            $result=Uc004MultilineInitialIssue::run($this->sifDb,$this->legacyWebDb,$prepared['payload'],
                function(Uc004MultilineInitialIssue $owner)use($issue,$inscriptionIds,$entityId,$preparationContext,$expectedFingerprint):array{
                    $fresh=$this->preparation->prepare($this->legacyWebDb,$this->legacyIntranetDb,$inscriptionIds,$entityId,$preparationContext,$this->sifDb);
                    if(!hash_equals($expectedFingerprint,$fresh['fingerprint']))
                        throw SifException::conflict('UC004 preview changed inside initial lease');
                    return $issue($owner);
                });
        }else $result=$issue(null);

        if($deliveryChoice!==null)$result['mail_delivery']=$mailStatus;
        $result['fiscal_confirmation_hash'] = $prepared['fingerprint'];
        $result['fiscal_confirmation_version'] = 1;
        $result['action'] = 'confirm';
        $result['emesa_abans_cobrament'] = 1;
        $result['e_fact'] = InvoiceBeforePaymentPayloadBuilder::electronicFlag($prepared['payload']);
        $result['fingerprint'] = $prepared['fingerprint'];
        $result['fingerprint_verified'] = true;
        $result['payment_registered'] = false;
        $result['selection'] = $prepared['selection'];
        $result['billing'] = $prepared['billing'];

        // Fiscal issuance is already committed. Publication is a separate,
        // recoverable postcommit operation; do not report the F1 as failed.
        $projectionReady=($result['projection_status']??null)!=='REVIEW';
        if($projectionReady&&$this->sifDb!==null&&InvoicePaymentLinkRuntime::enabled()){
            try{
                $service=new InvoicePaymentLinkService();
                $invoiceUuid=(string)$result['uuid_factura'];
                $result['invoice_payment_link']=$service->publishAfterIssue($this->sifDb,$this->legacyWebDb,$invoiceUuid,$actorId);
                if(($deliveryChoice['destination']??null)==='CONTACT'&&!in_array($mailStatus['template_version']??null,['v5','v7','v8'],true)&&InvoicePaymentLinkMail::enabled()&&($result['invoice_payment_link']['state']??null)==='ACTIVE'){
                    $mail=$service->manage($this->sifDb,$this->legacyWebDb,$invoiceUuid,'RESEND',$result['invoice_payment_link']['version'],$actorId,$invoiceUuid);
                    $result['invoice_payment_link']['mail']=$mail['mail'];
                }
            }
            catch(\Throwable $e){$result['invoice_payment_link']=['state'=>'REVIEW_REQUIRED'];InvoicePaymentLinkService::logFailure('ISSUE',$e);}
        }
        return $result;
    }

    /**
     * Resume the existing, idempotent postcommit owner only after the direct
     * route has recovered exact immutable fiscal acceptance. Recovery itself
     * remains read-only. WEB is loaded lazily so failure to read it cannot
     * hide a committed fiscal document or cause another issuance.
     */
    public static function resumeRecoveredLink(\PDO $sif, array $result, string $actorId, callable $loadWeb): array
    {
        if (($result['ok'] ?? null) !== true || ($result['action'] ?? null) !== 'confirm'
            || ($result['idempotency_reused'] ?? null) !== true
            || ($result['fingerprint_verified'] ?? null) !== true
            || ($result['payment_registered'] ?? null) !== false
            || ($result['emesa_abans_cobrament'] ?? null) !== 1
            || !is_string($result['fingerprint'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $result['fingerprint'])
            || ($result['fiscal_confirmation_hash'] ?? null) !== $result['fingerprint']
            || !is_string($result['uuid_factura'] ?? null)
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $result['uuid_factura'])
            || trim($actorId) === '' || $sif->inTransaction()) {
            return $result;
        }
        // Never create a new invitation for a subsequently paid, partially
        // paid or rectified invoice just because the original command replays.
        if (($result['invoice_status'] ?? null) !== 'ISSUED'
            || ($result['payment_status'] ?? null) !== 'PENDING'
            || getenv('SIF_UC004_TRANSITIONAL_DEV_ENABLED') !== '1') {
            return $result;
        }
        $web=null;
        if(($result['projection_required']??null)===true){
            try{
                if(!ManualLinkedRuntime::fenceEnabled())throw SifException::conflict('UC004 projection fence unavailable');
                if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($sif,$result['uuid_factura'])!==null){
                    $web=$loadWeb();
                    (new Uc004MultilineWebProjection())->sync($sif,$web,$result['uuid_factura']);
                    $result['projection_status']='ACKNOWLEDGED';
                }else throw SifException::conflict('UC004 projection origin missing');
            }catch(\Throwable $e){
                $result['projection_status']='REVIEW';
                error_log('UC004 recovered WEB projection review '.get_class($e));
                return $result;
            }
        }
        if(!InvoicePaymentLinkRuntime::enabled())return $result;
        try {
            // Existing publication is reused by its owner. New publication
            // revalidates the live scope, coverage, admission and locks.
            $link = (new InvoicePaymentLinkService())->publishAfterIssue(
                $sif, $web??$loadWeb(), $result['uuid_factura'], $actorId
            );
            $result['invoice_payment_link'] = ['state' => $link['state']];
            if (isset($link['version'])) $result['invoice_payment_link']['version'] = $link['version'];
        } catch (\Throwable $e) {
            $result['invoice_payment_link'] = ['state'=>'REVIEW_REQUIRED'];
            InvoicePaymentLinkService::logFailure('RECOVER',$e);
        }
        // Do not initiate a receipt, regenerate an invitation or enqueue an
        // extra email here. The original delivery decision is unchanged.
        return $result;
    }

}
