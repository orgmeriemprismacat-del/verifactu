<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Authenticated internal HTTP action composition: request -> case -> action.
 * The HTTP endpoint must verify HMAC before calling this router.
 * No credential, quote, right or amount can be provided by the browser.
 * The trusted case binding callback is required on EVERY invocation/replay.
 */
final class SensitiveDiscountProjectionSignedActionRouter
{
    /**
     * @param \Closure(\PDO,string,string,string,string):bool $caseBound
     *        SIF connection, authenticated actor, request ID, validation UUID,
     *        action; checks owner, per-case grant and journal request binding.
     * @param \Closure(\PDO,\PDO,string,string):array<string,mixed> $inspect
     *        Server-constructed authoritative read-only proposal only.
     */
    public function __construct(
        private SensitiveDiscountAuthorizedProjectionAdapter $adapter,
        private \Closure $caseBound,
        private \Closure $inspect
    ) {}

    /** @return array<string,mixed> */
    public function execute(\PDO $sif, \PDO $web, string $actor, string $rawBody): array
    {
        if ($sif->inTransaction() || $web->inTransaction()) {
            throw SifException::conflict('UC020b signed router requires independent sessions.');
        }
        if ($actor === '' || strlen($actor)>100
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)!==1) {
            throw SifException::unauthorized('UC020b signed actor absent.');
        }
        $request=SensitiveDiscountProjectionRequestBoundary::parse($rawBody);
        $action=$request['action'];
        $id=$request['request_id'];
        $validation=$request['uuid_validation'];
        if (($this->caseBound)($sif,$actor,$id,$validation,$action)!==true) {
            throw SifException::forbidden('UC020b signed action case binding denied.');
        }
        if ($action==='inspect') {
            $proposal=($this->inspect)($sif,$web,$actor,$validation);
            if (!is_array($proposal)
                || ($proposal['uuid_validation']??null)!==$validation
                || ($proposal['payment_enabled']??null)!==false
                || ($proposal['price_applied']??null)!==false
                || !is_string($proposal['proposal_fingerprint']??null)
                || preg_match('/^[a-f0-9]{64}$/D',$proposal['proposal_fingerprint'])!==1) {
                throw SifException::conflict('UC020b authoritative preflight result not verified.');
            }
            // Explicit allowlist: never return a document, category, personal
            // cause, free-form comment, actor, proof or payment reference.
            return [
                'status'=>'RECONFIRMATION_REQUIRED',
                'request_id'=>$id,
                'uuid_validation'=>$validation,
                'proposal_fingerprint'=>$proposal['proposal_fingerprint'],
                'payment_enabled'=>false,
                'price_applied'=>false,
            ];
        }
        $result=$this->adapter->dispatch($sif,$web,$actor,$id,$action);
        if (($result['payment_enabled']??null)!==false) {
            throw SifException::conflict('UC020b signed action must not authorize a payment.');
        }
        return $result;
    }
}
