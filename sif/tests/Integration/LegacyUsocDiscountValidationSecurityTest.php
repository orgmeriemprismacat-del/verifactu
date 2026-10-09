<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class LegacyUsocDiscountValidationSecurityTest
{
    /**
     * Static boundary contract: a previously applied active USOC validation
     * must reconcile the durable SIF state before the UI receives success.
     * This does not replace a multi-connection MySQL/race integration test.
     */
    public function testAlreadyAppliedActiveUsocCannotSkipSifReconciliation(): void
    {
        $endpoint = file_get_contents(
            dirname(__DIR__, 3) . '/codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatCurosDescomptes.php'
        );
        if (!is_string($endpoint)) {
            Assert::fail('Could not read UC-020 validation endpoint');
        }

        $alreadyBranch = strpos($endpoint, 'if ($currentValidDesc === $desiredValidDesc)');
        $usocGuard = strpos($endpoint, 'if ($isUsoc)', $alreadyBranch === false ? 0 : $alreadyBranch);
        $begin = strpos($endpoint, 'beginValidationDecision(', $usocGuard === false ? 0 : $usocGuard);
        $committed = strpos($endpoint, "!== 'COMMITTED'", $begin === false ? 0 : $begin);
        $success = strpos($endpoint, "'ALREADY_APPLIED'", $alreadyBranch === false ? 0 : $alreadyBranch);

        Assert::same(true, $alreadyBranch !== false);
        Assert::same(true, $usocGuard !== false && $usocGuard > $alreadyBranch);
        Assert::same(true, $begin !== false && $begin > $usocGuard);
        Assert::same(true, $committed !== false && $committed > $begin);
        Assert::same(true, $success !== false && $success > $committed);
        Assert::stringContainsString('($alreadyDecision[\'tracked\'] ?? false) !== true', $endpoint);
        Assert::stringContainsString('($alreadyDecision[\'should_apply_legacy\'] ?? true) !== false', $endpoint);
    }

    public function testLegacyDiscountValidationUsesPostCsrfAndEditPermission(): void
    {
        $root = dirname(__DIR__, 3);
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatCurosDescomptes.php'
        );
        $js = file_get_contents(
            $root . '/codi-drive/intranet-actual/js/alumnes-validar-descomptes.js'
        );
        $page = file_get_contents(
            $root . '/codi-drive/intranet-actual/alumnes-validar-descomptes.php'
        );

        if ($endpoint === false || $js === false || $page === false) {
            Assert::fail('Could not read legacy USOC discount validation files');
        }

        Assert::stringContainsString("REQUEST_METHOD", $endpoint);
        Assert::stringContainsString("!== 'POST'", $endpoint);
        Assert::stringContainsString("hash_equals", $endpoint);
        Assert::stringContainsString("csrf_validar_descomptes", $endpoint);
        Assert::stringContainsString("consultaRolsEdiicio('/alumnes/validar-descomptes/')", $endpoint);
        Assert::stringContainsString("tePermisVisualitzacio", $endpoint);
        Assert::stringContainsString("FILTER_VALIDATE_INT", $endpoint);
        Assert::stringContainsString("validar_descomptes_requests", $endpoint);
        Assert::stringContainsString("LegacyDiscountValidationLookup", $endpoint);
        Assert::stringContainsString('->enrollment($idInsc)', $endpoint);
        Assert::stringContainsString("'ALREADY_APPLIED'", $endpoint);
        Assert::stringContainsString("'IDEMPOTENT_REPLAY'", $endpoint);
        // Session replay must be bound to the original enrollment and decision.
        Assert::stringContainsString("is_array(\$cached)", $endpoint);
        Assert::stringContainsString("(int) \$cached['idInsc'] !== \$idInsc", $endpoint);
        Assert::stringContainsString("(int) \$cached['verificat'] !== \$verificat", $endpoint);
        Assert::stringContainsString("http_response_code(409)", $endpoint);
        Assert::stringContainsString("rememberDiscountValidationRequest(", $endpoint);
        Assert::stringContainsString("responseFormat", $endpoint);
        Assert::stringContainsString("application/json", $endpoint);
        Assert::stringContainsString("beginValidationDecision", $endpoint);
        Assert::stringContainsString("completeValidationDecision", $endpoint);
        Assert::stringContainsString("should_apply_legacy", $endpoint);

        if (str_contains($endpoint, '$_GET[')) {
            Assert::fail('USOC discount validation endpoint must not mutate from GET parameters.');
        }

        Assert::stringContainsString('method: "POST"', $js);
        Assert::stringContainsString('csrfToken: obtenirCsrfValidarDescomptes()', $js);
        Assert::stringContainsString('requestId: requestId', $js);
        Assert::stringContainsString('responseFormat: "json"', $js);
        Assert::stringContainsString('dataType: "json"', $js);
        Assert::stringContainsString('response.ok === true', $js);
        Assert::stringContainsString("data('uc020-pending'", $js);

        Assert::stringContainsString('csrf_validar_descomptes', $page);
        Assert::stringContainsString('csrf-token-validar-descomptes', $page);
        Assert::stringContainsString('random_bytes(32)', $page);
    }
}
