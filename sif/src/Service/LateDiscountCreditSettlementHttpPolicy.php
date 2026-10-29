<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Exact, signed INTERNAL-STAFF command shape; never payer/bank facts from HTTP. */
final class LateDiscountCreditSettlementHttpPolicy
{
    public static function parse(string $body): array
    {
        if ($body === '' || strlen($body) > 4096) {
            throw new \InvalidArgumentException('UC090 credit request size invalid.');
        }
        $p = json_decode($body, true, 12, JSON_THROW_ON_ERROR);
        if (!is_array($p) || array_is_list($p)
            || !in_array($p['action'] ?? null, ['preview','confirm','status'], true)) {
            throw new \InvalidArgumentException('UC090 credit action unsupported.');
        }
        $keys = array_keys($p);
        $allowed = ['action','case_id','holder_name'];
        if ($p['action'] === 'confirm') {
            array_push($allowed, 'request_id','expected_fingerprint');
        } elseif ($p['action'] === 'status') {
            $allowed[] = 'request_id';
        }
        sort($keys, SORT_STRING);
        sort($allowed, SORT_STRING);
        if ($keys !== $allowed || !is_string($p['case_id'] ?? null)
            || !is_string($p['holder_name'] ?? null)) {
            throw new \InvalidArgumentException('UC090 credit input has unsupported fields.');
        }
        LateDiscountPayerContext::token($p['case_id'], 100);
        $name = $p['holder_name'];
        if ($name !== trim($name) || preg_match_all('/./us', $name) < 3 || strlen($name) > 180
            || preg_match('//u', $name) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw new \InvalidArgumentException('UC090 legal holder name invalid.');
        }
        if (in_array($p['action'], ['confirm','status'], true)) {
            LateDiscountPayerContext::uuid($p['request_id'] ?? null);
        }
        if ($p['action'] === 'confirm') {
            if (!LateDiscountPayerContext::sha($p['expected_fingerprint'] ?? null)) {
                throw new \InvalidArgumentException('UC090 staff confirmation lacks matched preview.');
            }
        }
        // In particular there is NO amount, NIF, payer key, source/owner or
        // financial choice in HTTP; these come only from locked SIF evidence.
        return $p;
    }
}
