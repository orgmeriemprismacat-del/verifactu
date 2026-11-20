<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Narrow server-owned admission for an independent F1 for a service already
 * performed, with no initial CHARGE and no academic origin. UC004 remains
 * exclusively responsible for enrollment-backed invoice-before-payment.
 *
 * This is NOT an HTTP-input flag. It may only be invoked after SIF verified
 * the signed internal actor, saved billing entity and canonical fiscal draft.
 * The generic InternalInvoiceIssuePayloadPolicy remains unchanged.
 */
final class ManualIndependentPendingInvoiceIssuePolicy
{
    public const VERSION = 'MANUAL_INDEPENDENT_PENDING_V1';

    public function prepare(array $payload,array $actor,array $operation): array
    {
        $commandKey=$payload['idempotency_key']??null;
        $role=$actor['invoice_issue_role']??null;
        $allowed=($actor['invoice_issue_scope']['issue']??false)===true
            && ($actor['invoice_issue_scope_source']??null)==='INTERNAL_ROLE'
            && is_string($role) && $role!==''
            && in_array($role,(array)($actor['roles']??[]),true);
        if (getenv('SIF_ENV')!=='development'
            || !$allowed
            || !is_string($commandKey)
            || preg_match(
                '/^INTRANET\|INDEPENDENT\|[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                $commandKey
            )!==1
            || ($payload['source_channel']??null)!=='INTRANET'
            || ($payload['source_type']??null)!=='MANUAL'
            || ($payload['series']??null)!=='A'
            || ($payload['type']??null)!=='F1'
            || array_key_exists('payment',$payload)
            || ($payload['relations']??null)!==[]
            || array_key_exists('uc004_invoice_before_payment',$payload)
            || array_key_exists('emesa_abans_cobrament',$payload)
            || !is_array($payload['lines']??null)
            || count($payload['lines'])<1
            || count($payload['lines'])>30
            || !is_array($operation)
            || array_keys($operation)!==['kind','reference','date','completed']
            || ($operation['kind']??null)!=='INDEPENDENT'
            || ($operation['completed']??null)!==true
            || !is_string($operation['reference']??null)
            || ($operation['reference']??'')===''
            || strlen($operation['reference'])>80
            || preg_match('//u',$operation['reference'])!==1
            || ($payload['operation_description']??null)!==$operation['reference']
            || !is_string($operation['date']??null)
            || ($payload['operation_date']??null)!==$operation['date']) {
            throw SifException::forbidden('Independent prior-F1 server authorization missing');
        }
        foreach($payload['lines'] as $line){
            if (!is_array($line)
                || !empty($line['source_type'])
                || !empty($line['source_id'])) {
                throw SifException::conflict('Prior independent F1 cannot have enrollment links');
            }
        }
        // Checks YYYY-MM-DD, a real calendar date and no future issue date.
        $today=new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid'));
        InvoiceOperationDate::normalize($payload['operation_date'],$today);

        // The established internal issuer still owns actor and fiscal
        // restrictions. Only THIS class, on an authenticated, typed branch,
        // sets the server-owned pending bit after all the explicit checks.
        $prepared=(new InternalInvoiceIssuePayloadPolicy())->prepare($payload,$actor);
        $prepared['emesa_abans_cobrament']=1;
        return $prepared;
    }
}
