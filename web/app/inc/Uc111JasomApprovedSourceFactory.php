<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc111JasomStageTrustedContextSource.php');
require_once PrismaWebLayout::path('inc/Uc111JasomStageTrustedContext.php');
require_once PrismaWebLayout::path('inc/Uc111JasomEnrollmentPersonSource.php');
require_once PrismaWebLayout::path('inc/Uc111JasomEnrollmentPriceSource.php');

/** Compose the actual persisted person and original quote. No fallback prices. */
final class Uc111JasomApprovedSourceFactory
{
    /** Read-only preflight, before any database config or connection. */
    public static function isAvailable(): bool
    {
        try { return Uc111JasomFiscalPolicy::currentOrNull()!==null; }
        catch (Throwable $ignored) { return false; }
    }

    public static function create(mysqli $db): Uc111JasomStageTrustedContextSource
    {
        if (!self::isAvailable()) throw new RuntimeException('UC111_STAGE_FISCAL_POLICY_UNAVAILABLE',503);
        return new Uc111JasomPersistedContextSource($db);
    }
}

final class Uc111JasomPersistedContextSource implements Uc111JasomStageTrustedContextSource
{
    public function __construct(private mysqli $dedicatedDb) {}

    public function resolve(mysqli $webDb,int $enrollmentId,int $idpag,string $eventFingerprint): array
    {
        if ($webDb!==$this->dedicatedDb) throw new RuntimeException('UC111_STAGE_CONTEXT_CONNECTION_CHANGED',503);
        $person=(new Uc111JasomEnrollmentPersonSource())->resolve($webDb,$enrollmentId,$idpag,$eventFingerprint);
        $stored=(new Uc111JasomEnrollmentPriceSource())->resolve($webDb,$enrollmentId,$idpag,$eventFingerprint);
        $quote=$stored['quote'];$fiscal=$quote['fiscal_policy'];
        // Historical/partially qualified intents never gain an invented tax
        // rule from today's catalogue or from A_PAGAR. No automatic backfill.
        if (!is_array($fiscal)) throw new RuntimeException('UC111_STAGE_FISCAL_POLICY_UNAVAILABLE',503);
        $fiscal=Uc111JasomFiscalPolicy::validate($fiscal);
        $price=[
            'gross_amount'=>$quote['gross_amount'],'discount_amount'=>$quote['discount_amount'],
            'net_amount'=>$quote['net_amount'],'price_rule_version'=>'UC111_WEB_FROZEN_QUOTE_V1',
            'tax_snapshot'=>Uc111JasomFiscalPolicy::taxSnapshot($fiscal),
            'price_source_ref'=>$stored['source_ref'],
            'fiscal_verification_sha256'=>Uc111JasomFiscalPolicy::verificationHash($fiscal),
        ];
        $canonical=static function(mixed $value) use (&$canonical): mixed {
            if (!is_array($value)) return $value;
            if (!array_is_list($value)) ksort($value,SORT_STRING);
            foreach($value as $key=>$part)$value[$key]=$canonical($part);
            return $value;
        };
        $price['frozen_snapshot_sha256']=hash('sha256','uc111:approved-fiscal-snapshot:v1|'
            .json_encode($canonical($price),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        $context=['enrollment_id'=>$enrollmentId,'idpag'=>$idpag,'event_fingerprint'=>$eventFingerprint,
            'person'=>$person,'price'=>$price];
        // Do not depend on a later caller to detect a malformed composition.
        Uc111JasomStageTrustedContext::validate($context,$enrollmentId,$idpag,$eventFingerprint);
        return $context;
    }
}
