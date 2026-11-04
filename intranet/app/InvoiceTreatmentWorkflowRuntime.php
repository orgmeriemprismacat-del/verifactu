<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/InvoiceTreatmentReviewRuntime.php';
require_once dirname(__DIR__) . '/InvoiceTreatmentWorkflow.php';

final class InvoiceTreatmentWorkflowRuntime
{
    public static function authorize(): array
    {
        if (getenv('SIF_UC074_TREATMENT_UI_ENABLED') !== '1') throw new RuntimeException('Treatment UI disabled', 503);
        // The reused transport must use cURL's explicit no-redirect path.
        if (!function_exists('curl_init')) throw new RuntimeException('Fiscal transport requires cURL',503);
        [$readActor] = InvoiceTreatmentReviewRuntime::authorize(true);
        $approved = getenv('SIF_UC001_APPROVED_READ_CONTEXT_BLOB');
        $bytes = file_get_contents(dirname(__DIR__).'/LegacyInvoiceReadContext.php');
        if (!is_string($approved) || preg_match('/^[a-f0-9]{40}$/D',$approved)!==1 || !is_string($bytes)
            || !hash_equals($approved,sha1('blob '.strlen($bytes)."\0".$bytes))) {
            throw new RuntimeException('Legacy write context not approved',503);
        }

        foreach (['LegacyInvoiceReadContext.php','SifRectificationAccess.php','SifInternalUsocClient.php'] as $file) require_once dirname(__DIR__).'/'.$file;
        [$user,$intranet] = LegacyInvoiceReadContext::open();
        $actor = SifRectificationAccess::resolve($user,$intranet);
        LegacyInvoiceReadContext::persist($user,$intranet);
        if ($actor['actor_id'] !== $readActor) throw new RuntimeException('Actor changed', 401);
        return $actor;
    }
    public static function gateway(string $actor, array $roles, array $request): array
    {
        // Reuse the existing public HMAC transport, with a fixed fiscal target.
        $url = (string) getenv('SIF_RECTIFICATION_API_URL');
        $target = parse_url($url); $query = parse_url((string) getenv('SIF_INTERNAL_API_URL'));
        if (!is_array($target) || !is_array($query)
            || isset($target['user']) || isset($target['pass']) || isset($target['query']) || isset($target['fragment'])
            || ($target['path'] ?? '') !== '/api/factures/rectify.php'
            || ($target['scheme'] ?? '') !== ($query['scheme'] ?? '')
            || ($target['host'] ?? '') !== ($query['host'] ?? '')
            || ($target['port'] ?? null) !== ($query['port'] ?? null)
            || ((getenv('SIF_INTERNAL_RECTIFICATION_SIGNED_PATH') ?: '/api/factures/rectify.php') !== '/api/factures/rectify.php')) {
            throw new RuntimeException('Fiscal target mismatch',503);
        }
        return (new SifInternalUsocClient($url,'/api/factures/rectify.php'))->request($actor,$roles,$request);
    }
}
