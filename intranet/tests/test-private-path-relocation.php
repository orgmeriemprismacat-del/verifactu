<?php
declare(strict_types=1);
/** Check the original Git blobs survive the reviewed __DIR__ relocation. CLI/read-only. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$blobs = ['ClaimLegacyMutationGuard.php' => 'e7b1d4e74798fefca63845344ce981820c4a9a34','ConnexioGestio.php' => '4f579e4c4346541151c5ccfd5fd949116ba815ec','CreditCreationAccess.php' => 'da5981c6f0250230a3f9969592bc08a8fc5f664b','CreditCreationClient.php' => 'eb920a389455a0095ea10e40beb28f9eae83deab','EnrollmentCancellationEndpoint.php' => 'ba42fefcaa1695fccf5497259d110bb3faeeaeb0','EnrollmentCancellationRuntime.php' => 'a5a7dfd28746b0e9dd722721317531e8d739a8fa','IntranetErrorNotificationProducer.php' => 'b0e0b106bc421f4f275f54cd66dbaeacbded3b8c','InvoiceFiscalCaseAccess.php' => '210b3978748603cff261e05539969f6f006a35e6','InvoiceTreatmentReview.php' => 'b32f99fdb33e3a0e19572c8d09901b551a8a6c84','InvoiceTreatmentReviewRuntime.php' => '51deae526717fa233265a39c8a3dd305184a0c67','InvoiceTreatmentWorkflow.php' => 'd0aa1bb4221a54e880712fbdce45ca7ba7dcbed4' ];
foreach ($blobs as $name => $sha) {
    $source = $root . '/app/' . $name;
    $shim = $root . '/' . $name;
    if (!is_file($source) || !is_file($shim) || is_link($source) || is_link($shim)) {
        fwrite(STDERR, "PRIVATE_PATH_SOURCE_ABSENT:" . $name . "\n"); exit(2);
    }
    $body = file_get_contents($source);
    if (!is_string($body) || str_contains($body, '__FILE__')) {
        fwrite(STDERR, "PRIVATE_PATH_SOURCE_INVALID:" . $name . "\n"); exit(2);
    }
    $original = str_replace('dirname(__DIR__)', '__DIR__', $body);
    $blob = sha1('blob ' . strlen($original) . "\0" . $original);
    if (!hash_equals($sha, $blob)) {
        fwrite(STDERR, "PRIVATE_PATH_NOT_EQUIVALENT:" . $name . "\n"); exit(2);
    }
    $expected = "<?php\ndeclare(strict_types=1);\n// Transitional private compatibility shim; canonical implementation is outside DocumentRoot.\nrequire_once __DIR__ . '/app/" . $name . "';\n";
    if (file_get_contents($shim) !== $expected) {
        fwrite(STDERR, "PRIVATE_PATH_SHIM_INVALID:" . $name . "\n"); exit(2);
    }
}
echo json_encode(['test' => 'INTRANET_PRIVATE_PATH_RELOCATION_V1',
    'status' => 'PASS', 'checked' => count($blobs), 'safe_to_deploy' => false],
    JSON_THROW_ON_ERROR) . "\n";
