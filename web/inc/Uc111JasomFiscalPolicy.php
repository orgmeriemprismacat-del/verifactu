<?php

declare(strict_types=1);

/**
 * Versioned, explicitly approved JASOM fiscal rules. An empty registry means
 * unavailable, never an implicit E1/0% rule. Populate only with a recorded
 * approval of the actual course tax treatment; no runtime/browser override.
 */
final class Uc111JasomFiscalPolicy
{
    private const APPROVED_POLICIES = [[
        'course'=>'JASOM','regime'=>'EXEMPT','rate'=>'0.00','exemption_reason'=>'E1',
        'decision_ref'=>'DEC-UC111-IVA-FORMACIO-2026-10-26-03',
        'rule_version'=>'UC111_JASOM_TRAINING_EXEMPT_E1_V1',
    ]];

    public static function currentOrNull(): ?array
    {
        if (self::APPROVED_POLICIES===[]) return null;
        return self::validate(self::APPROVED_POLICIES[count(self::APPROVED_POLICIES)-1]);
    }

    public static function validate(array $record): array
    {
        foreach (self::APPROVED_POLICIES as $approved) {
            if (self::canonical($approved)===self::canonical($record)) {
                if (($record['course']??null)!=='JASOM' || ($record['regime']??null)!=='EXEMPT'
                    || ($record['rate']??null)!=='0.00'
                    || !in_array($record['exemption_reason']??null,['E1','E2','E3','E4','E5','E6','E7','E8'],true)
                    || !is_string($record['decision_ref']??null) || $record['decision_ref']===''
                    || !is_string($record['rule_version']??null) || $record['rule_version']==='') break;
                return $record;
            }
        }
        throw new RuntimeException('UC111_STAGE_FISCAL_POLICY_UNAVAILABLE',503);
    }

    public static function taxSnapshot(array $record): array
    {
        $record=self::validate($record);
        return ['regime'=>$record['regime'],'rate'=>$record['rate'],
            'tax_amount'=>'0.00','exemption_reason'=>$record['exemption_reason']];
    }

    public static function verificationHash(array $record): string
    {
        return hash('sha256','uc111:approved-tax-policy:v1|'.self::canonical(self::validate($record)));
    }

    private static function canonical(array $record): string
    {
        ksort($record,SORT_STRING);
        return json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    }
}
