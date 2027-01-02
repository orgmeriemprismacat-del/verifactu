<?php
namespace Prisma\Sif\Tests\Integration;
use Prisma\Sif\Tests\Support\{Assert,UsocCanonicalSource as Source};

final class LegacyUsocDiscountValidationSecurityTest
{
    public function testAlreadyAppliedActiveUsocCannotSkipSifReconciliation(): void
    {
        $endpoint=Source::contains('intranet/app/ajax/alumnes/sendMsgValidatCurosDescomptes.php',[
            'UC019SecretaryAccess::actor(', 'secretaryValidationApply(', "['state'] ?? null) !== 'COMMITTED'",
            "'notificationSent' => false", "'paymentLinkCreated' => false",
        ]);
        Source::ordered($endpoint,['UC019SecretaryAccess::actor(', 'secretaryValidationApply(', "['state'] ?? null) !== 'COMMITTED'", 'http_response_code(200)']);
        $service=Source::contains('sif/src/Service/UsocSecretaryValidationService.php',[
            '$this->decisions->begin(', '$this->decisions->complete(', "'idempotency_reused' => \$state === 'COMMITTED'",
            'USOC secretary decision requires journal reconciliation',
        ]);
        Source::ordered($service,['$this->decisions->begin(', '$this->decisions->complete(', 'USOC secretary decision requires journal reconciliation']);
        Assert::same(false,str_contains($endpoint,'->validarDescompte('));
    }
    public function testLegacyDiscountValidationUsesPostCsrfAndEditPermission(): void
    {
        $endpoint=Source::contains('intranet/app/ajax/alumnes/sendMsgValidatCurosDescomptes.php',[
            "REQUEST_METHOD", "!== 'POST'", 'comprovarSessio.php', 'hash_equals', 'csrf_validar_descomptes',
            'UC019SecretaryAccess::actor(', 'UC019SecretaryAccess::assertEnabled()',
        ]);
        Source::ordered($endpoint,["REQUEST_METHOD", 'UC019SecretaryAccess::actor(', 'hash_equals', 'new SifInternalUsocClient()']);
        Source::contains('intranet/app/UC019SecretaryAccess.php',[
            "getenv('SIF_ENV')==='development'", "getenv('SIF_UC019_SECRETARIA_DEV_ENABLED')==='1'",
            "TransitionalBusinessRuntime::enabled('USOC')", 'IntranetDiscountSectionAccess::actor($configOk, $permission)',
        ]);
        Assert::stringContainsString("['list', 'preview'], true) ? 'READ' : 'WRITE'", $endpoint);
        Source::contains('intranet/app/IntranetDiscountSectionAccess.php',[
            'SifAuthenticatedActor::fromUser(', 'self::authorize($user, $permission)',
            "\$permission === 'WRITE' && !\$allowed(\$writeAcl)",
        ]);
        Source::contains('intranet/app/IntranetDevAccess.php', ["'csrf-token-validar-descomptes' => 'csrf_usoc'", "'usoc' => 'uc019-secretaria.js'"]);
        Assert::same(false,str_contains($endpoint,'$_GET['));
        Source::contains('intranet/public/js/uc019-secretaria.js', ["method: 'POST'",'csrfToken: csrf', "action: 'decide'",'verificat: decision, requestId',"!['APPLIED', 'ALREADY_APPLIED'].includes(response.status)"]);
        Source::contains('intranet/app/pages/alumnes-validar-descomptes.php',['csrf_validar_descomptes','IntranetDevAccess::renderDiscountPortal']);
    }
}
