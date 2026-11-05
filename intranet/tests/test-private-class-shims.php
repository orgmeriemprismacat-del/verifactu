<?php
declare(strict_types=1);
/** Structural and smoke regression for pure private class migration. CLI only. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$names = ['CourseChangeReasonProjector.php', 'DiscountValidationRequestMemo.php', 'EnrollmentCancellationAcademicService.php', 'EnrollmentCancellationWorkflow.php', 'IntranetMutationCsrf.php', 'InvoiceFiscalCaseClient.php', 'InvoiceFiscalCaseRequest.php', 'SifPaymentCommandResult.php', 'SifAuthenticatedActor.php', 'SifPanelLaunchToken.php', 'Uc002PaymentActionPolicy.php', 'Uc002PaymentFailureOutcome.php', 'Uc002PaymentInputFields.php', 'Uc002PaymentPageView.php', 'Uc007InvoiceEntryPageTag.php', 'Uc130CommercialEditPolicy.php', 'Uc130FiscalCoverageScope.php', 'Uc130GroupProposalPreview.php', 'UC116DiscountSummary.php', 'UC116SecretaryResolutionResult.php', 'Uc001InvoicePageView.php', 'Uc002LegacyNoteHeldIntentPolicy.php', 'Uc002LegacyNoteHttpActionPolicy.php', 'Uc002PaymentSearch.php', 'Uc023BankReviewSessionJournal.php', 'Uc023FiscalApprovalSessionJournal.php', 'SifInternalAeatClient.php', 'SifInternalDiscountEvidenceClient.php', 'SifInternalDiscountEvidenceQueueClient.php', 'SifInternalIncidentClient.php', 'SifInternalLateDiscountApprovalClient.php', 'SifInternalLateDiscountCreditClient.php', 'SifInternalLateDiscountFamilyClient.php', 'SifInternalLateDiscountFiscalClient.php', 'SifInternalLateDiscountNotificationClient.php', 'SifInternalLateDiscountPayerAdminClient.php', 'SifInternalLateDiscountPriceClient.php', 'SifInternalLateDiscountProofClient.php', 'SifInternalLateDiscountRefundClient.php', 'SifInternalLateDiscountRequestClient.php', 'SifInternalSensitiveDiscountIntakeClient.php', 'SifInternalUC020bProjectionClient.php', 'SifInternalUc020bGrantAdminClient.php', 'SifInternalUsocClient.php', 'SifAeatMenuDiscovery.php', 'SifFactRelationAccess.php', 'SifFiscalAuditGrantSession.php', 'SifFiscalAuditRuntimeGate.php', 'SifIncidentNotificationProjection.php', 'SifIncidentPanelRuntimeGate.php', 'SifInvoiceBeforePaymentAccess.php', 'SifRectificationAccess.php', 'SifUc004DocumentClient.php', 'SifUc004DocumentResponseGuard.php', 'SifUc004InscriptionSearchHtml.php', 'SifUc004InscriptionSearchInput.php', 'SifUc004IssueCommand.php', 'SifUc004IssueRequestValidator.php', 'SifUc004SessionContext.php', 'UC020bSecretaryProjectionGate.php', 'Uc001HistoricalDocumentReader.php', 'Uc001InvoicePageActorMode.php', 'Uc001InvoicePageCutoverGate.php', 'Uc001LegacyRelationProfile.php', 'Uc002LegacyNoteHeldOutboxInspector.php'];
$checked = 0;
foreach ($names as $filename) {
    $bridge = $root . '/' . $filename;
    $canonical = $root . '/app/' . $filename;
    $expected = "<?php\ndeclare(strict_types=1);\n// Transitional private compatibility shim; canonical implementation is outside DocumentRoot.\nrequire_once __DIR__ . '/app/" . $filename . "';\n";
    if (!is_file($bridge) || !is_file($canonical) || is_link($bridge) || is_link($canonical) ||
        file_get_contents($bridge) !== $expected) {
        fwrite(STDERR, "PRIVATE_CLASS_SHIM_INVALID:" . $filename . "\n");
        exit(2);
    }
    $source = file_get_contents($canonical);
    if (!is_string($source) || str_contains($source, '__DIR__') || str_contains($source, '__FILE__')) {
        fwrite(STDERR, "PRIVATE_CLASS_SOURCE_UNSAFE:" . $filename . "\n");
        exit(2);
    }
    require_once $bridge;
    $name = substr($filename, 0, -4);
    if (!class_exists($name, false)) {
        fwrite(STDERR, "PRIVATE_CLASS_NOT_LOADABLE:" . $filename . "\n");
        exit(2);
    }
    ++$checked;
}
require_once $root . '/inc/missatgesError.php';
if (!function_exists('missatgeError') ||
    !is_file($root . '/app/inc/missatgesError.php')) {
    fwrite(STDERR, "PRIVATE_ERROR_HELPER_UNAVAILABLE\n");
    exit(2);
}
echo json_encode(['test' => 'INTRANET_PRIVATE_CLASS_SHIMS_V1',
    'status' => 'PASS', 'checked' => $checked, 'safe_to_deploy' => false],
    JSON_THROW_ON_ERROR) . "\n";
