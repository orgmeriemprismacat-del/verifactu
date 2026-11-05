<?php

declare(strict_types=1);

/** Explicit C44/C45 pure requalification. No configuration, connection or import service. */
function c44Need(bool $condition): void
{
    if (!$condition) {
        throw new RuntimeException('REVIEWED_SUPPLEMENT_PURE_CONTRACT_REJECTED');
    }
}

function c44SameJson(mixed $actual, mixed $expected): bool
{
    if (get_debug_type($actual) !== get_debug_type($expected)) {
        return false;
    }
    if ($actual instanceof stdClass) {
        $left = get_object_vars($actual);
        $right = get_object_vars($expected);
        ksort($left, SORT_STRING);
        ksort($right, SORT_STRING);
        if (array_keys($left) !== array_keys($right)) {
            return false;
        }
        foreach ($left as $key => $value) {
            if (!c44SameJson($value, $right[$key])) {
                return false;
            }
        }
        return true;
    }
    if (is_array($actual)) {
        if (count($actual) !== count($expected)) {
            return false;
        }
        foreach ($actual as $key => $value) {
            if (!array_key_exists($key, $expected) || !c44SameJson($value, $expected[$key])) {
                return false;
            }
        }
        return true;
    }
    return $actual === $expected;
}

function c44AsJson(mixed $value): mixed
{
    return json_decode(json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), false, 512, JSON_THROW_ON_ERROR);
}

function c44Array(stdClass $value): array
{
    return json_decode(json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), true, 512, JSON_THROW_ON_ERROR);
}

try {
    c44Need(PHP_SAPI === 'cli' && $argc === 1 && PHP_VERSION_ID >= 80100);
    c44Need(extension_loaded('mbstring') && ini_get('auto_prepend_file') === '' && ini_get('auto_append_file') === '');
    $raw = file_get_contents('php://stdin', false, null, 0, 8 * 1024 * 1024 + 1);
    c44Need(is_string($raw) && strlen($raw) <= 8 * 1024 * 1024);
    $request = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
    c44Need($request instanceof stdClass);
    $sourceBackedR10 = ($request->format ?? null) === 'PRISMA_C45_SOURCE_BACKED_R10_CURRENT_CORE_REQUEST_V1';
    c44Need($sourceBackedR10
        ? ($request->profile ?? null) === 'c45-source-backed-r10'
        : (($request->format ?? null) === 'PRISMA_C44_REVIEWED_SUPPLEMENT_CURRENT_CORE_REQUEST_V1'
            && ($request->profile ?? null) !== 'c45-source-backed-r10'));
    $expectedCases = $sourceBackedR10 ? 10 : 8;
    $root = $request->canonical_checkout ?? null;
    c44Need(is_string($root) && $root !== '' && realpath($root) === $root && !is_link($root));
    $paths = [
        'sif/src/autoload.php',
        'sif/src/Service/HistoricalRectificationEvidence.php',
        'sif/src/Service/HistoricalInvoicePayloadBuilder.php',
        'sif/src/Service/HistoricalInvoiceDecimal.php',
        'sif/src/Repository/HistoricalInvoiceMigrationRepository.php',
        'sif/src/Domain/UuidGenerator.php',
        'sif/src/Service/PayloadIdempotencyValidator.php',
        'sif/src/Contract/PayloadIdempotencyValidatorInterface.php',
        'sif/src/Exception/SifException.php',
    ];
    c44Need(($request->core_profile_sha256 ?? null) instanceof stdClass);
    $pins = get_object_vars($request->core_profile_sha256);
    $keys = array_keys($pins);
    sort($keys, SORT_STRING);
    $sortedPaths = $paths;
    sort($sortedPaths, SORT_STRING);
    c44Need($keys === $sortedPaths);
    foreach ($paths as $path) {
        c44Need(is_string($pins[$path]) && preg_match('/^[a-f0-9]{64}$/D', $pins[$path]) === 1
            && !is_link($root . '/' . $path)
            && hash_file('sha256', $root . '/' . $path) === $pins[$path]);
    }
    c44Need(is_array($request->cases ?? null) && count($request->cases) === $expectedCases);
    require $root . '/sif/src/autoload.php';
    $builder = new Prisma\Sif\Service\HistoricalInvoicePayloadBuilder();
    $repository = new Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository(new Prisma\Sif\Domain\UuidGenerator());
    if ($sourceBackedR10) {
        c44Need(method_exists($repository, 'historicalMaterial')
            && is_callable([$repository, 'historicalMaterial']));
    }
    $method = $sourceBackedR10 ? null : new ReflectionMethod($repository, 'idempotencyPayload');
    $validator = new Prisma\Sif\Service\PayloadIdempotencyValidator();
    $known = $seven = $sourceBacked = 0;
    $sourceIds = [];
    foreach ($request->cases as $case) {
        c44Need($case instanceof stdClass && in_array($case->component ?? null,
            $sourceBackedR10 ? ['source_backed_r10'] : ['known_r', 'separate_seven_r'], true));
        if ($sourceBackedR10) {
            $sourceBacked++;
        } else {
            $case->component === 'known_r' ? $known++ : $seven++;
        }
        c44Need(($case->normalizer_input ?? null) instanceof stdClass && ($case->canonical_input ?? null) instanceof stdClass);
        $evidence = c44Array($case->normalizer_input);
        c44Need(is_int($evidence['legacy_rectification_id'] ?? null)
            && !isset($sourceIds[$evidence['legacy_rectification_id']]));
        $sourceIds[$evidence['legacy_rectification_id']] = true;
        $normal = Prisma\Sif\Service\HistoricalRectificationEvidence::prepare(
            $evidence['evidence'], $evidence['legacy_rectification_id']
        );
        c44Need(c44SameJson(c44AsJson($normal), $case->expected_normalized ?? null));
        $input = c44Array($case->canonical_input);
        $input['rectification'] = $normal;
        c44Need(c44SameJson(c44AsJson($input), $case->expected_flat ?? null));
        $payload = $builder->build($input);
        c44Need(c44SameJson(c44AsJson($payload), $case->expected_payload ?? null));
        c44Need($payload['legacy_id'] === $evidence['legacy_rectification_id']
            && $payload['type'] === 'R1' && $payload['series'] === 'R'
            && $payload['actor_type'] === 'PROCESS' && $payload['payment_status'] === 'UNKNOWN'
            && $payload['invoice_status'] === 'HISTORICAL' && $payload['aeat_status'] === 'NO_VERIFACTU');
        $hash = $case->expected_material_sha256 ?? null;
        c44Need(is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash) === 1
            && $validator->calculateHash($sourceBackedR10
                ? $repository->historicalMaterial($payload)
                : $method->invoke($repository, $payload)) === $hash);
    }
    c44Need($sourceBackedR10 ? $sourceBacked === 10 : ($known === 1 && $seven === 7));
    foreach ($paths as $path) {
        c44Need(hash_file('sha256', $root . '/' . $path) === $pins[$path]);
    }
    $result = $sourceBackedR10 ? [
        'format' => 'PRISMA_C45_CURRENT_CORE_TEN_R_PURE_REQUALIFICATION_V1',
        'status' => 'PASS_CURRENT_CORE_TEN_R_REQUALIFICATION_NOT_IMPORT_AUTHORITY',
        'cases' => 10, 'source_backed_r10' => 10,
    ] : [
        'format' => 'PRISMA_C44_CURRENT_CORE_EIGHT_R_PURE_REQUALIFICATION_V1',
        'status' => 'PASS_CURRENT_CORE_EIGHT_R_REQUALIFICATION_NOT_IMPORT_AUTHORITY',
        'cases' => 8, 'known_r' => 1, 'separate_seven_r' => 7,
    ];
    echo json_encode($result + [
        'strict_normalizer_input_and_payload_matches' => $expectedCases,
        'normalized_material_hash_matches' => $expectedCases,
        'php' => PHP_VERSION, 'PDO_extension_loaded' => extension_loaded('PDO'),
        'original_126b_execution_relabelled_as_current' => false,
        'configuration_or_service_loaded' => false, 'database_connections' => 0,
        'SQL_executed' => false, 'owner_writer_invoked' => false,
        'application_allowed' => false, 'ready_for_import' => false,
    ], JSON_THROW_ON_ERROR), "\n";
} catch (Throwable $error) {
    fwrite(STDERR, "REVIEWED_SUPPLEMENT_PURE_VERIFICATION_FAILED\n");
    exit(2);
}
