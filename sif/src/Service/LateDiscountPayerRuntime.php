<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;

/** Payer-only fiscal source and consent coordinator, no staff powers. */
final class LateDiscountPayerRuntime
{
    public static function storage():DiscountEvidencePrivateStorage
    {
        $p=require dirname(__DIR__,2).'/config/discount-evidence.php';
        return new DiscountEvidencePrivateStorage((string)($p['private_root']??''),
            (string)($p['document_root']??''),(int)($p['max_bytes']??0),
            (array)($p['mime_types']??[]));
    }
    public static function identityForCase(\PDO $db,string $case,array $claims):LateDiscountPayerIdentity
    {
        LateDiscountPayerContext::token($case,100);
        if (array_keys($claims)!==['provider','origin','provider_subject_id']
            || ($claims['provider']??null)!=='MOODLE'
            || !is_string($claims['origin']??null)
            || !is_string($claims['provider_subject_id']??null)) {
            throw new \DomainException('UC090 signed campus claims unavailable.');
        }
        $row=LateDiscountPayerContext::one($db,
            'SELECT m.IDENTITY_BINDING_ID FROM uc090_payer_mandate m '
            .'JOIN fiscal_document_identity_binding i ON i.IDENTITY_BINDING_ID=m.IDENTITY_BINDING_ID '
            .'WHERE m.CASE_ID=? AND i.PROVIDER=? AND i.PROVIDER_ORIGIN=? AND i.PROVIDER_SUBJECT_ID=? '
            ."AND m.STATUS='ACTIVE' AND m.REVOKED_AT IS NULL AND m.EXPIRES_AT>UTC_TIMESTAMP(6) "
            ."AND i.STATUS='VERIFIED' AND i.REVOKED_AT IS NULL AND i.VALID_UNTIL>UTC_TIMESTAMP(6) LIMIT 2",
            [$case,$claims['provider'],$claims['origin'],$claims['provider_subject_id']]);
        if ($row===null) throw new \DomainException('UC090 case is not accessible by this payer.');
        return LateDiscountPayerIdentity::fromCampus($db,
            ['identity_binding_id'=>$row['IDENTITY_BINDING_ID']]+$claims);
    }
    public static function make(\PDO $db,array $config,string $case,
        LateDiscountPayerIdentity $identity,DiscountEvidencePrivateStorage $storage):LateDiscountPayerChoiceApplication
    {
        if (!in_array(($config['env']??null), ['development', 'preproduction'], true)) {
            throw new \LogicException('UC090 payer channel enabled only in DEV.');
        }
        $context=(new LateDiscountPayerContext())->locate($db,$case);
        $authority=new LateDiscountPayerAuthority($identity,$storage);
        $resolver=new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(),new FiscalCorrectionDecisionGuard(),
            null,(string)($config['fiscal_correction']['policy_version']??''),
            (string)$config['env'],true);
        $source=new LateDiscountRecordedFiscalSource($db,
            ['actor_id'=>$identity->actorId(),'roles'=>[]],[],
            $context['intake_request_id'],$context['classification_event_uuid'],
            $context['correction'],$resolver,$config['env'],$authority);
        // Null handoff prohibits any fiscal preview/confirm on the customer path.
        $fiscal=new LateDiscountFiscalWorkflow($db,$source,null);
        return new LateDiscountPayerChoiceApplication($db,$authority,
            new LateDiscountPostFiscalReconciliation($db,$fiscal),
            new LateDiscountPayerConsentStore($storage));
    }
}
