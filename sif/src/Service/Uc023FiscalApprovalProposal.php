<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository;
use Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;

/**
 * A fiscal proposal assembled ONLY by server-side SIF+WEB+INTRANET readers.
 *
 * A browser JSON object cannot instantiate this class (private constructor).
 * Even this proposal is NOT APPROVED; a signed operator must explicitly
 * confirm the exact digest before the separate SIF approval writer runs.
 */
final class Uc023FiscalApprovalProposal
{
    private function __construct(
        private readonly array $snapshot,
        private readonly string $actorRole
    ) {}

    public function snapshot(): array { return $this->snapshot; }
    public function actorRole(): string { return $this->actorRole; }
    public function fingerprint(): string
    {
        return Uc023FrozenFiscalApprovalRepository::digest($this->snapshot);
    }

    public static function fromServerSources(
        PDO $sif, PDO $web, PDO $intranet, array $request, array $actor,
        ?Uc023ManualCommercialSnapshotProducer $producer = null
    ): self {
        $actorId = $actor['actor_id'] ?? null;
        $roles = $actor['roles'] ?? null;
        $allowed = array_values(array_filter(array_map(
            static fn(string $role): string => strtoupper(trim($role)),
            explode(',', (string) (getenv('SIF_UC023_FISCAL_APPROVAL_ROLES') ?: ''))
        )));
        if (!is_string($actorId) || trim($actorId) !== $actorId
            || $actorId === '' || strlen($actorId) > 120
            || !is_array($roles) || !array_is_list($roles) || $allowed === []
            || !array_intersect($allowed, $roles)) {
            throw SifException::forbidden('UC023 fiscal proposal requires signed fiscal operator');
        }
        $role = (string) array_values(array_intersect($allowed, $roles))[0];

        // An enrollment ID supplied through Intranet is a lookup hint.
        // The SIF commercial source is read independently and must match.
        $idInsc = self::positive($request['id_insc'] ?? null);
        $idpag = self::positive($request['idpag'] ?? null);
        $amount = self::money($request['amount'] ?? null);
        if ($producer !== null) {
            // The typed producer alone may supply a not-yet-persisted
            // operation to compare the PREVIEW. Confirm always resolves the
            // immutable DB row via the standard path below.
            $op=$producer->operation();
            $resolved=(new CourseCommercialReceiptScope())->resolve($op,$idInsc,$idpag,$amount);
            if(($resolved['source_id']??null)!==(string)$idInsc)
                throw SifException::conflict('UC023 virtual commercial preview scope mismatch');
            $scope=['uuid_operation'=>$op['UUID_OPERATION']];
        } else {
            $scope = (new Uc023CommercialScopeReadModel())->resolveEnrollment(
                $sif, $idInsc, $idpag, $amount
            );
            if (($scope['invoice_already_issued'] ?? null) !== false
                || ($scope['payment_authorized'] ?? null) !== false
                || ($scope['billing_snapshot_confirmed'] ?? null) !== false) {
                throw SifException::conflict('UC023 fiscal approval is only for a first uncovered F1');
            }
            $op = (new CommercialOperationRepository())->findByUuid(
                $sif, $scope['uuid_operation'], $sif->inTransaction()
            );
        }
        if (!is_array($op) || ($op['SOURCE_TYPE'] ?? null) !== 'CURS_PAYMENT'
            || ($op['CURRENCY'] ?? null) !== 'EUR') {
            throw SifException::conflict('UC023 frozen course operation missing');
        }
        $price = json_decode((string) ($op['PRICE_SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($price) || ($price['source'] ?? null) !== 'legacy_pending_balance'
            || ($price['paid_before'] ?? null) !== '0.00') {
            throw SifException::conflict('UC023 first-F1 commercial price is not initial/authoritative');
        }
        // Fiscal exemption must have been explicitly classified in the
        // SIF-owned TAX_SNAPSHOT_JSON. Never infer E1 from a course title.
        $tax = json_decode((string) ($op['TAX_SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($tax)
            || ($tax['iva_regim'] ?? null) !== 'EXEMPT'
            || ($tax['exemption_reason'] ?? null) !== 'E1'
            || ($tax['legal_basis'] ?? null) !== 'LIVA_20_UNO_9') {
            throw SifException::conflict('UC023 commercial event has no confirmed E1 tax classification');
        }
        $frozenTax = [
            'iva_regim'=>'EXEMPT', 'exemption_reason'=>'E1',
            'iva_pct'=>'0.00', 'iva_import'=>'0.00',
            'legal_basis'=>'LIVA_20_UNO_9'
        ];

        $webSnapshot = (new LegacyCourseSnapshotRepository())->loadByIdpag(
            $web, $idpag, $amount
        );
        $enrollment = $webSnapshot['inscription'] ?? null;
        $course = $webSnapshot['course'] ?? null;
        if (!is_array($enrollment) || !is_array($course)
            || (string) ($enrollment['ID'] ?? '') !== (string) $idInsc
            || (string) ($enrollment['IDPAG'] ?? '') !== (string) $idpag
            || !is_string($course['NOM_CURS'] ?? null)
            || trim($course['NOM_CURS']) === '') {
            throw SifException::conflict('UC023 current WEB course/enrollment no longer matches SIF');
        }
        $name = trim($course['NOM_CURS']);
        if (strlen($name) > 160 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw SifException::validation('Invalid frozen course description');
        }

        $billing = self::resolveBilling($intranet, $enrollment, $request, ($request['workspace_verified_contact']??false)===true);
        $detail='Formació docent: '.$name.". Operació exempta d'IVA segons l'article 20.Uno.9 de la Llei 37/1992.";
        if(($request['workspace_verified_contact']??false)===true){
            // Dates from the existing frozen commercial tax snapshot take
            // precedence over mutable WEB edition dates.
            $detail=ManualWorkspaceInvoiceMail::withCoursePeriod($detail,$tax['course_start_date']??null,$tax['course_end_date']??null);
        }
        $snapshot = [
            'origin'=>'SIF_FROZEN_APPROVED',
            'approval_source'=>'SIF_VERIFIED_INTRANET_FISCAL',
            'uuid_operation'=>strtolower($scope['uuid_operation']),
            'inscription_id'=>$idInsc, 'idpag'=>$idpag,
            'receipt_amount'=>$amount,
            'created_by'=>$actorId,
            'billing'=>$billing,
            'product'=>[
                'concept'=>'Curs ' . $name,
                'detail'=>$detail
            ],
            'tax'=>$frozenTax
        ];
        Uc023FrozenFiscalApprovalRepository::validateFiscalPayload($snapshot);
        // Do not allow an operator to approve a recipient for a fiscal event
        // which the unique canonical first-F1 writer must inevitably reject.
        // The original SIF operation must carry contract gross/discount,
        // discount provenance and approved ADVANCE/POST_SERVICE timing.
        // Never synthesize fiscal classification from the UI or course title.
        $frozen = Uc023FirstManualSettlementDispatcher::scopeFromFrozenOperation(
            $op, $snapshot, $idInsc, $idpag, $amount
        );
        if (($frozen['uuid_operation'] ?? null) !== $snapshot['uuid_operation']
            || ($frozen['billing_nif'] ?? null) !== $snapshot['billing']['nif']
            || ($frozen['paid_before'] ?? null) !== '0.00') {
            throw SifException::conflict('UC023 commercial contract cannot be fiscally approved');
        }
        return new self($snapshot, $role);
    }

    /** Shared server-side receiver resolution for the linked workspace.
     * This resolves data only, not fiscal consent or receipt authorization. */
    public static function resolveBilling(PDO $intranet, array $enrollment, array $request,bool $includeContact=false): array
    {
        $contact=null;
        $billingMode = $request['billing_mode'] ?? null;
        if ($billingMode === 'SAVED_ENTITY') {
            $entityId = self::positive($request['billing_entity_id'] ?? null);
            $billing = (new InvoiceBeforePaymentBillingPartyRepository())
                ->loadByEntityId($intranet, $entityId);
            $contact=$billing['email']??null;
            unset($billing['email'], $billing['responsible'], $billing['entity_id']);
            $billing['province'] = self::text($request['billing_province'] ?? null, 100);
            $billing['country'] = 'ES';
        } elseif ($billingMode === 'ORIGINAL') {
            $contact=$enrollment['CORREU']??null;
            $billing = [
                'name'=>self::text(trim((string) ($enrollment['NOM'] ?? '')
                    . ' ' . (string) ($enrollment['COGNOMS'] ?? '')), 160),
                'nif'=>self::text($enrollment['DNI'] ?? null, 32),
                'address'=>self::text($enrollment['ADRECA'] ?? null, 200),
                'city'=>self::text($enrollment['Poblacio'] ?? null, 100),
                'cp'=>self::text($enrollment['Codi_Postal'] ?? null, 20),
                'province'=>self::text($request['billing_province'] ?? null, 100),
                'country'=>'ES'
            ];
        } elseif ($billingMode === 'CUSTOM') {
            $proposal = $request['billing_custom'] ?? null;
            $expectedFields = ['name','nif','address','city','cp','province','country'];
            if (!is_array($proposal)
                || array_diff(array_keys($proposal), $expectedFields) !== []
                || array_diff($expectedFields, array_keys($proposal)) !== []) {
                throw SifException::validation('UC023 alternative fiscal party must be complete');
            }
            $billing = [];
            foreach (['name'=>160,'nif'=>32,'address'=>200,'city'=>100,
                      'cp'=>20,'province'=>100,'country'=>2] as $field=>$max) {
                $billing[$field] = self::text($proposal[$field] ?? null, $max);
            }
            if ($billing['country'] !== 'ES') {
                // A non-ES recipient needs the UC-087 classifier and explicit
                // fiscal legal review; the current MANUAL E1 path is not open.
                throw SifException::conflict('UC023 foreign fiscal receiver needs UC087 review');
            }
        } else {
            throw SifException::validation('Unknown UC023 fiscal receiver mode');
        }
        foreach (['name','nif','address','city','cp','province','country'] as $field) {
            $billing[$field] = self::text($billing[$field] ?? null,
                $field === 'address' ? 200 : 160);
        }
        if ($billing['country'] !== 'ES'
            || preg_match('/^[A-Z0-9]{9}$/D', $billing['nif']) !== 1) {
            throw SifException::conflict('UC023 ES fiscal receiver requires canonical NIF');
        }
        // Reuse the same recipient-identification boundary as the canonical
        // F1 validator, not a second permissive NIF/IDOtro policy.
        FiscalRecipientIdentificationBoundary::assertReadyToIssue($billing);
        // Freeze a verified delivery address separately from the fiscal
        // NIF/name/address. Custom fiscal data do not establish a contact.
        if($includeContact&&($email=self::verifiedContact($contact))!==null)$billing['email']=$email;
        return $billing;
    }

    public static function verifiedContact(mixed $value):?string
    {
        if(!is_string($value)||strpbrk($value,"\r\n\0")!==false)return null;
        $mail=strtolower(trim($value));
        if(strlen($mail)>180||filter_var($mail,FILTER_VALIDATE_EMAIL)===false
            ||in_array($mail,['gestio@prisma.cat','resguard.gestio@formacio.prisma.cat'],true))return null;
        return $mail;
    }

    private static function positive(mixed $raw): int
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw SifException::validation('Invalid enrollment/payment ID');
        }
        $value = (string) $raw;
        $max = (string) PHP_INT_MAX;
        if (preg_match('/^[1-9][0-9]*$/D', $value) !== 1
            || strlen($value) > strlen($max)
            || (strlen($value) === strlen($max) && strcmp($value, $max) > 0)) {
            throw SifException::validation('Invalid enrollment/payment ID');
        }
        return (int) $value;
    }

    private static function money(mixed $raw): string
    {
        if (!is_string($raw)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid UC023 exact receipt amount');
        }
        [$whole,$part] = array_pad(explode('.', $raw, 2), 2, '');
        $value = ((int) $whole * 100) + (int) str_pad($part,2,'0',STR_PAD_RIGHT);
        if ($value < 1) throw SifException::validation('UC023 zero receipt amount');
        return intdiv($value,100) . '.' . str_pad((string) ($value % 100),2,'0',STR_PAD_LEFT);
    }

    private static function text(mixed $value, int $max): string
    {
        if (!is_string($value) || trim($value) !== $value || $value === ''
            || strlen($value) > $max || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
            throw SifException::validation('UC023 fiscal declaration is incomplete/unsafe');
        }
        return $value;
    }
}
