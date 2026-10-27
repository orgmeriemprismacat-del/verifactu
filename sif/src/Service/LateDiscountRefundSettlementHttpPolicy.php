<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** No monetary amount, receipt reference or payer identity from HTTP. */
final class LateDiscountRefundSettlementHttpPolicy
{
    public static function parse(string $raw): array
    {
        if ($raw==='' || strlen($raw)>2048) {
            throw new \InvalidArgumentException('UC090 refund request size invalid.');
        }
        $input=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
        if (!is_array($input) || array_is_list($input)
            || !in_array($input['action']??null,['preview','confirm','status'],true)) {
            throw new \InvalidArgumentException('UC090 external refund action is unsupported.');
        }
        $allowed=['action','case_id'];
        if ($input['action']==='confirm') {
            array_push($allowed,'request_id','expected_fingerprint');
        } elseif ($input['action']==='status') {
            $allowed[]='request_id';
        }
        $actual=array_keys($input);
        sort($allowed,SORT_STRING);
        sort($actual,SORT_STRING);
        if ($allowed!==$actual || !is_string($input['case_id']??null)) {
            throw new \InvalidArgumentException('UC090 unexpected external refund fields.');
        }
        LateDiscountPayerContext::token($input['case_id'],100);
        if ($input['action']!=='preview') {
            LateDiscountPayerContext::uuid($input['request_id']??null);
        }
        if ($input['action']==='confirm'
            && !LateDiscountPayerContext::sha($input['expected_fingerprint']??null)) {
            throw new \InvalidArgumentException('UC090 refund confirm fingerprint invalid.');
        }
        return $input;
    }
}
