<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Strict signed-HTTP payload boundary for UC-020b.
 * Parsing alone is NOT an authorization or an authoritative quote.
 * Request ownership, per-case grant, pricing, consent and payment fence
 * must be independently checked by the injected services.
 */
final class SensitiveDiscountProjectionRequestBoundary
{
    /** @return array{action:string,request_id:string,uuid_validation:string,args:array<string,mixed>} */
    public static function parse(string $raw): array
    {
        if ($raw === '' || strlen($raw) > 4096) {
            throw SifException::validation('UC020b projection request size invalid.');
        }
        try {
            $body = json_decode($raw, true, 12, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw SifException::validation('UC020b projection JSON invalid.');
        }
        if (!is_array($body) || array_is_list($body)) {
            throw SifException::validation('UC020b projection request must be an object.');
        }
        $keys = array_keys($body); sort($keys);
        if ($keys !== ['action','request_id','uuid_validation']
            && $keys !== ['action','proof','request_id','uuid_validation']) {
            throw SifException::validation('UC020b projection request contains untrusted fields.');
        }
        $action = $body['action'] ?? null;
        $id = $body['request_id'] ?? null;
        $case = $body['uuid_validation'] ?? null;
        if (!is_string($action)
            || !in_array($action, ['inspect','reconcile','reconcile-notification'], true)
            || !is_string($id) || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $id) !== 1
            || !is_string($case)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $case) !== 1
            || array_key_exists('proof', $body)) {
            // No POST-supplied prices, decision, actor, grants, proof or timestamps:
            // those require a separate approved authenticated reconfirmation flow.
            throw SifException::validation('UC020b projection request identity invalid.');
        }
        return ['action'=>$action,'request_id'=>$id,'uuid_validation'=>$case,'args'=>[]];
    }
}
