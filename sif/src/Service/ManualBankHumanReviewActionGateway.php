<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\ManualBankHumanReviewRepository;

/**
 * Private signed-server consumer of the existing Passar pagaments declaration.
 *
 * It creates ONLY an immutable human-review record, NEVER a F1 or CHARGE.
 * If authorized, a separate first-F1 action must subsequently reload the
 * review and SIF-frozen fiscal data through ManualFirstFractionApprovedSettlement.
 * This is deliberately independent of the inactive legacy GET writer.
 */
final class ManualBankHumanReviewActionGateway
{
    public static function accountCode(string $bank):string
    {
        if(!in_array($bank,['BBVA','CAIXA'],true))throw SifException::validation('Unsupported UC023 bank');
        $account=getenv('SIF_UC023_'.$bank.'_ACCOUNT_CODE');
        if(!is_string($account)||preg_match('/^[A-Za-z0-9_-]{1,40}$/D',$account)!==1)
            throw SifException::unavailable('UC023 selected bank account is not provisioned');
        return $account;
    }

    public static function accountReady(string $bank):bool
    {
        try { self::accountCode($bank);return true; }
        catch(SifException) { return false; }
    }

    public function record(PDO $db, array $authenticatedActor, array $request): array
    {
        return $this->recordInternal($db,$authenticatedActor,$request,false);
    }

    public function recordLaterInTransaction(PDO $db,array $authenticatedActor,array $request,ManualWorkspaceLaterInstallmentGuard $guard):array
    {
        $guard->assertStaged($db,$request['uuid_operation']??null);
        return $this->recordInternal($db,$authenticatedActor,$request,true);
    }

    private function recordInternal(PDO $db,array $authenticatedActor,array $request,bool $owned):array
    {
        $actorId = $authenticatedActor['actor_id'] ?? null;
        $roles = $authenticatedActor['roles'] ?? null;
        $allowed=ManualWorkspaceUc023Command::roles($authenticatedActor,['SIF_UC023_HUMAN_BANK_REVIEW_WRITE_ROLES']);
        if (getenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED') !== '1'
            || (!in_array(getenv('SIF_ENV'), ['development','test','preproduction'], true)&&!($owned&&ManualLinkedRuntime::active('UC023',true)))) {
            throw SifException::unavailable('UC023 human-bank review remains disabled');
        }
        if (!is_string($actorId) || trim($actorId) !== $actorId || $actorId === ''
            || !is_array($roles) || !array_is_list($roles) || $allowed === []
            || !array_intersect($roles, $allowed)) {
            throw SifException::forbidden('UC023 bank review requires authenticated payment-review role');
        }
        $actorRole = (string) array_values(array_intersect($roles, $allowed))[0];

        $expectedKeys = [
            'action', 'payment_origin', 'payment_reference', 'amount',
            'movement_date', 'bank_review_confirmed', 'uuid_operation',
            'inscription_id', 'idpag', 'command_id',
        ];
        if (array_keys($request) !== $expectedKeys
            || $request['action'] !== 'record_human_bank_review'
            || !in_array($request['payment_origin'], ['BBVA', 'CAIXA'], true)
            || $request['bank_review_confirmed'] !== true
            || !is_string($request['payment_reference'])
            || !is_string($request['amount'])
            || !is_string($request['movement_date'])) {
            throw SifException::validation('UC023 bank review requires exact signed operator declaration');
        }
        // Select accounts from server config; no client IBAN, bank ownership,
        // verified_at or proof certificate is accepted.
        $account = self::accountCode($request['payment_origin']);
        $op = $request['uuid_operation'];
        $insc = $this->positive($request['inscription_id'] ?? null);
        $idpag = $this->positive($request['idpag'] ?? null);
        $cmd = $request['command_id'];
        if (!self::uuid($op) || !self::uuid($cmd) || !$insc || !$idpag) {
            throw SifException::validation('UC023 source operation or receipt identity is invalid');
        }

        $work=function (PDO $tx) use (
            $request, $actorId, $actorRole, $account, $op, $insc, $idpag, $cmd
        ): array {
            $operation = (new CommercialOperationRepository())->findByUuid($tx, $op, true);
            if (!is_array($operation)) {
                throw SifException::conflict('UC023 commercial operation is missing');
            }
            // CURS_PAYMENT freezes the IDPAG in the source identity. A generic
            // CURS event does not: it needs a different server-side source
            // resolver before human verification can be bound to an IDPAG.
            $source = 'ID_INSC:' . $insc . '|IDPAG:' . $idpag . '|PAID_BEFORE:';
            if (($operation['SOURCE_TYPE'] ?? null) !== 'CURS_PAYMENT'
                || !str_starts_with((string) ($operation['SOURCE_ID'] ?? ''), $source)) {
                throw SifException::conflict('UC023 bank review requires SIF-frozen CURS_PAYMENT and IDPAG');
            }
            (new CourseCommercialReceiptScope())->resolve(
                $operation, $insc, $idpag, $request['amount']
            );
            // Do not turn a previously settled TPV/manual receipt into a
            // new review that a downstream issuer could mistake for new money.
            $existingPayment = (new \Prisma\Sif\Repository\PaymentRepository(
                new UuidGenerator(),
                new \Prisma\Sif\Domain\PaymentStatusCalculator()
            ))->findByExternalReceipt(
                $tx, ['reference' => $request['payment_reference']], true
            );
            if ($existingPayment !== null) {
                throw SifException::conflict('UC023 receipt already posted; reconcile its original CHARGE');
            }
            $form = [
                'route' => 'RECORD_HUMAN_BANK_REVIEW',
                'creates_payment' => false,
                'creates_invoice' => false,
                'receipt' => [
                    'origin' => $request['payment_origin'],
                    'bank' => $request['payment_origin'],
                    'method' => 'TRANSFERENCIA',
                    'ds_order' => null,
                    'reference' => $request['payment_reference'],
                    'bank_reference' => $request['payment_reference'],
                    'amount' => $request['amount'],
                    'movement_date' => $request['movement_date'],
                ],
                'review' => [
                    'kind' => 'HUMAN_BANK_CHECK_ASSERTED_NOT_PROVIDER_ATTESTED',
                    'requires_durable_server_record' => true,
                    'actor_id' => $actorId,
                    'actor_role' => $actorRole,
                ],
            ];
            $scope = [
                'authenticated_internal' => true,
                'can_verify_bank_payment' => true,
                'actor_id' => $actorId,
                'actor_role' => $actorRole,
                'inscription_id' => $insc,
                'idpag' => $idpag,
                'uuid_operation' => $op,
                'command_id' => $cmd,
                'bank_account_code' => $account,
                // No document hash until a separately authorized private
                // file-custody service supplies its server-computed SHA.
                'document_sha256' => null,
            ];
            $review = (new ManualHumanBankReceiptReviewPolicy())->prepare($form, $scope);
            $result = (new ManualBankHumanReviewRepository())->insertOrReuse($tx, $review);
            return $result + ['review_source' => 'OPERATOR_BANK_VIEWED', 'may_issue_invoice' => false];
        };
        return $owned?$work($db):(new TransactionRunner($db))->run($work);
    }

    private function positive(mixed $v): ?int
    {
        if (!is_int($v) && !is_string($v)) return null;
        $raw = (string) $v;
        $max = (string) PHP_INT_MAX;
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1
            || strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)) return null;
        return (int) $raw;
    }

    private static function uuid(mixed $v): bool
    {
        return is_string($v) && preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $v
        ) === 1;
    }
}

