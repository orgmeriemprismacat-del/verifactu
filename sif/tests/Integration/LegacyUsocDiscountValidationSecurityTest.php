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
            dirname(__DIR__, 3) . '/intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php'
        );
        if (!is_string($endpoint)) {
            Assert::fail('Could not read UC-020 validation endpoint');
        }

        $actor = strpos($endpoint, 'SifAuthenticatedActor::fromUser(');
        $binding = strpos($endpoint, 'DiscountValidationRequestMemo::assertBinding(');
        $begin = strpos($endpoint, 'beginValidationDecision(');
        $lookup = strpos($endpoint, '->enrollment($idInsc)');
        $replay = strpos($endpoint, 'DiscountValidationRequestMemo::replayMessage(');
        $committed = strpos($endpoint, 'DiscountValidationRequestMemo::assertCommitted(');
        $success = strpos($endpoint, "'ALREADY_APPLIED'");
        Assert::same(true, $actor !== false && $binding !== false && $actor < $binding);
        Assert::same(true, $begin !== false && $lookup !== false && $begin < $lookup);
        Assert::same(true, $replay !== false && $begin < $replay);
        Assert::same(true, $committed !== false && $success !== false && $committed < $success);
        Assert::stringContainsString("\$isUsoc = (\$beginDecision['tracked'] ?? false) === true;", $endpoint);

    }

    public function testLegacyDiscountValidationUsesPostCsrfAndEditPermission(): void
    {
        $root = dirname(__DIR__, 3);
        $endpoint = file_get_contents(
            $root . '/intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php'
        );
        $js = file_get_contents(
            $root . '/intranet/js/alumnes-validar-descomptes.js'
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
        // Pure helper enforces actor/request/enrollment/decision and durable SIF.
        Assert::stringContainsString('DiscountValidationRequestMemo::assertBinding', $endpoint);
        Assert::stringContainsString('DiscountValidationRequestMemo::replayMessage', $endpoint);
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
