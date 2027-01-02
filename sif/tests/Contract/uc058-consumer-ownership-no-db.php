<?php

declare(strict_types=1);

/**
 * UC-058 — contracte de propietat exclusiva dels consumidors SMTP.
 *
 * Prova estructural sense connexions ni efectes externs: NO carrega el worker,
 * NO fa SQL, NO executa cap CLI productiu, NO invoca PHPMailer i NO envia res.
 * Una prova de font NO substitueix MySQL, concurrència, SMTP ni E2E.
 */
$root = dirname(__DIR__, 2);
$files = [
    'course' => $root . '/scripts/process-course-notification-outbox.php',
    'supplemental' => $root . '/src/Service/PrivatePaymentNotificationWorker.php',
    'runner' => $root . '/scripts/run-payment-notifications.php',
    'delivery' => $root . '/src/Service/NotificationOutboxDeliveryService.php',
    'manifest' => $root . '/config/pay-domain-deployment.json',
];
$source = [];
foreach ($files as $name => $file) {
    if (!is_file($file) || !is_readable($file)) {
        fwrite(STDERR, "FAIL source missing/unreadable: {$name}\n");
        exit(1);
    }
    $value = file_get_contents($file);
    if (!is_string($value)) {
        fwrite(STDERR, "FAIL cannot read source: {$name}\n");
        exit(1);
    }
    $source[$name] = $value;
}

$manifest = json_decode($source['manifest'], true);
if (!is_array($manifest) || !isset($manifest['sifFiles'])
    || !is_array($manifest['sifFiles'])) {
    fwrite(STDERR, "FAIL invalid PAY SIF release manifest\n");
    exit(1);
}

// Bounded method/CLI excerpts: a marker elsewhere in a file is not evidence
// of a per-UUID guard. Return '' so missing/renamed boundaries fail closed.
$section = static function (string $php, string $begin, string $end): string {
    $start = strpos($php, $begin);
    if ($start === false) {
        return '';
    }
    $finish = strpos($php, $end, $start + strlen($begin));
    return $finish === false ? '' : substr($php, $start, $finish - $start);
};
$batch = $section(
    $source['supplemental'], 'public function runBatch(', 'public function processOne('
);
$one = $section(
    $source['supplemental'], 'public function processOne(', 'private function nowMadrid('
);
// main uses nextCourseNotification(); #969 uses pendingCourseNotifications()
// with a bounded batch. Keep this contract valid before and after promotion.
$courseSelector = str_contains($source['course'], 'function pendingCourseNotifications(')
    ? 'function pendingCourseNotifications('
    : 'function nextCourseNotification(';
$courseBatch = $section(
    $source['course'], $courseSelector, 'function loadCourseNotification('
);
$courseLookup = $section(
    $source['course'], 'function loadCourseNotification(', 'function resolveRecipient('
);
$deliveryClaim = $section(
    $source['delivery'], 'public function claim(', 'public function cancelPending('
);

$extractCodes = static function (string $php): array {
    if (preg_match('/private const APPROVED_CODES\s*=\s*\[([^\]]*)\]/s', $php, $found) !== 1) {
        return [];
    }
    preg_match_all("/'([A-Z][A-Z0-9_]+)'/", $found[1], $matches);
    return $matches[1] ?? [];
};
$codes = $extractCodes($source['supplemental']);
$courseCode = 'COURSE_PAYMENT_CONFIRMED';
$exclusive = static fn (array $list): bool => $list !== []
    && !in_array($courseCode, $list, true)
    && count($list) === count(array_unique($list));

$directGuard = "if (!in_array((string) \$row['TEMPLATE_CODE'], \$this->allowedCodes, true))";
$directReturn = "return ['uuid_notification' => \$uuid, 'status' => 'UNSUPPORTED_TEMPLATE_REVIEW', 'sent' => false];";
$courseGuard = "(string) \$row['TEMPLATE_CODE'] !== 'COURSE_PAYMENT_CONFIRMED'";
$checkDirect = static function (string $method) use ($directGuard, $directReturn): bool {
    $guardAt = strpos($method, $directGuard);
    $claimAt = strpos($method, '$this->delivery->claim(');
    if ($guardAt === false || $claimAt === false || $guardAt >= $claimAt) {
        return false;
    }
    // The guard must return UNSUPPORTED immediately from its own branch.
    // A status string elsewhere in processOne() is not enough.
    $endAt = strpos($method, "\n        }", $guardAt);
    if ($endAt === false || $endAt > $claimAt) {
        return false;
    }
    $branch = substr($method, $guardAt, $endAt - $guardAt);
    return str_contains($branch, $directReturn);
};
$checkCourse = static function (string $method) use ($courseGuard): bool {
    return str_contains($method, $courseGuard)
        && str_contains($method, 'SifException::conflict(')
        && str_contains($method, 'return $row;');
};

$requiredPaths = [
    'scripts/process-course-notification-outbox.php',
    'scripts/run-payment-notifications.php',
    'src/Service/PrivatePaymentNotificationWorker.php',
    'src/Service/NotificationOutboxDeliveryService.php',
];
$uniquePaths = static function (array $paths) use ($requiredPaths): bool {
    foreach ($requiredPaths as $needed) {
        if (count(array_filter($paths, static fn (mixed $v): bool => $v === $needed)) !== 1) {
            return false;
        }
    }
    return true;
};

// The inspector #1020 is deliberately absent from main for now. Once its
// two private PHP files arrive, BOTH must be in the PAY release manifest.
// The transition must be atomic at the packaging boundary; never put the CLI
// under public/. All synthetic alternatives below are in memory only.
$inspectorPaths = [
    'scripts/inspect-notification-outbox.php',
    'src/Service/NotificationOutboxStatusInspector.php',
];
$inspectorPresent = array_map(
    static fn (string $path): bool => is_file($root . '/' . $path),
    $inspectorPaths
);
$inspectorPackageValid = static function (array $paths, array $present) use ($inspectorPaths): bool {
    if (count($present) !== count($inspectorPaths)) {
        return false;
    }
    $counts = array_map(
        static fn (string $path): int => count(array_filter(
            $paths, static fn (mixed $v): bool => $v === $path
        )),
        $inspectorPaths
    );
    $noneInstalled = !in_array(true, $present, true);
    $noneDeclared = $counts === [0, 0];
    if ($noneInstalled && $noneDeclared) {
        return true; // Before #1020 is integrated.
    }
    return $present === [true, true] && $counts === [1, 1];
};
$withoutInspector = array_values(array_filter(
    $manifest['sifFiles'],
    static fn (mixed $value): bool => !in_array($value, $inspectorPaths, true)
));

// Verify the four terminal outbox states are individually non-sendable.
// A reason string appearing elsewhere is not evidence that a terminal branch
// returns without creating another attempt.
$terminalNoSend = static function (string $claim, string $status, string $reason): bool {
    $needle = "if (\$status === '" . $status . "')";
    $start = strpos($claim, $needle);
    if ($start === false) {
        return false;
    }
    $end = strpos($claim, "\n            }", $start);
    $firstInsert = strpos($claim, "'INSERT INTO notification_delivery_attempt");
    if ($end === false || ($firstInsert !== false && $end >= $firstInsert)) {
        return false;
    }
    $branch = substr($claim, $start, $end - $start);
    return str_contains($branch, "'should_send' => false")
        && str_contains($branch, "'status' => '" . $status . "'")
        && str_contains($branch, "'reason' => '" . $reason . "'");
};
$terminalReasons = [
    'SENT' => 'ALREADY_SENT',
    'SENDING' => 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
    'FAILED' => 'FAILED_REQUIRES_REVIEW',
    'CANCELLED' => 'CANCELLED_OBSOLETE',
];
$terminalsProtected = true;
foreach ($terminalReasons as $state => $reason) {
    $terminalsProtected = $terminalsProtected && $terminalNoSend($deliveryClaim, $state, $reason);
}
$dueAt = strpos($deliveryClaim, "if (\$nextAttemptAt !== ''");
$dueBranch = $dueAt === false ? '' : substr(
    $deliveryClaim, $dueAt,
    (strpos($deliveryClaim, "\n            }", $dueAt) ?: $dueAt) - $dueAt
);
$firstAttemptInsert = strpos($deliveryClaim, "'INSERT INTO notification_delivery_attempt");
$futurePendingProtected = $dueAt !== false
    && $firstAttemptInsert !== false && $dueAt < $firstAttemptInsert
    && str_contains($dueBranch, "'should_send' => false")
    && str_contains($dueBranch, "'reason' => 'NOT_DUE_YET'")
    && str_contains($deliveryClaim, "new \\DateTimeZone('Europe/Madrid')");

$checks = [
    'supplemental template set parses as a unique nonempty list' => $codes !== []
        && count($codes) === count(array_unique($codes)),
    'supplemental worker never owns COURSE' => $exclusive($codes),
    'supplemental batch uses only its approved template list' => $batch !== ''
        && str_contains($batch, '$eligible = $this->manualInvoiceScope ? self::manualInvoiceEligibleCodes() : $this->allowedCodes;')
        && str_contains($source['supplemental'], '$scopedCodes === self::MANUAL_INVOICE_CODES')
        && str_contains($source['supplemental'], '$codes=self::MANUAL_INVOICE_CODES;')
        && str_contains($source['supplemental'], '$this->allowedCodes = $scopedCodes ?? self::APPROVED_CODES;')
        && str_contains($batch, 'TEMPLATE_CODE IN ('),
    'legacy CURS mail requires separate scope, environment authorization and cutoff' =>
        str_contains($source['supplemental'], '$scopedCodes === CourseLegacyNoticePolicy::acceptedCodes()')
        && str_contains($source['supplemental'], 'private bool $legacyCourseScope = false;')
        && str_contains($source['supplemental'], 'assertLegacyCourseSmtpEnabled($sendReal)')
        && str_contains($source['supplemental'], "TransitionalCronEnvironment::mailReady('LEGACY_COURSE')")
        && str_contains($source['supplemental'], "getenv('SIF_ENV') !== 'production' && getenv('SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED') !== '1'")
        && str_contains($source['supplemental'], 'CourseLegacyNoticePolicy::validCutoff(')
        && str_contains($source['supplemental'], 'CourseLegacyNoticePolicy::webRuntimeQaCompatible(')
        && !in_array('COURSE_TPV_GESTIO', $codes, true),
    'supplemental per-UUID guard precedes claim' => $checkDirect($one),
    'CURS batch SQL restricts template to COURSE' => $courseBatch !== ''
        && str_contains($courseBatch, "TEMPLATE_CODE = 'COURSE_PAYMENT_CONFIRMED'"),
    'CURS per-UUID loader rejects non-COURSE templates' => $checkCourse($courseLookup),
    'two CLI entrypoints reject HTTP invocation' =>
        str_contains($source['course'], "PHP_SAPI !== 'cli'")
        && str_contains($source['runner'], "PHP_SAPI !== 'cli'"),
    'supplemental CLI delegates only to its dedicated worker' =>
        str_contains($source['runner'], 'new PrivatePaymentNotificationWorker(')
        && !str_contains($source['runner'], 'process-course-notification-outbox.php'),
    'delivery claim uses transaction and row lock' => $deliveryClaim !== ''
        && str_contains($deliveryClaim, 'self::beginConfirmed($db);')
        && str_contains($source['delivery'], 'if (!$db->beginTransaction())')
        && str_contains($deliveryClaim, 'self::commitConfirmed($db);')
        && str_contains($source['delivery'], 'if (!$db->commit())')
        && str_contains($deliveryClaim, 'FOR UPDATE'),
    'every terminal state is a no-send path with its own reason' => $terminalsProtected,
    'future PENDING is not claimed before NEXT_ATTEMPT_AT' => $futurePendingProtected,
    'negative fixture: terminal reason changes are detected' =>
        $terminalNoSend($deliveryClaim, 'SENT', 'ALREADY_SENT')
        && !$terminalNoSend(str_replace(
            "'reason' => 'ALREADY_SENT'", "'reason' => 'WRONG_REASON'", $deliveryClaim
        ), 'SENT', 'ALREADY_SENT'),
    'PAY manifest declares both private CLIs and their dependencies once' =>
        $uniquePaths($manifest['sifFiles']),
    'PAY manifest does not publish sending CLIs under public/' =>
        count(array_filter($manifest['sifFiles'], static fn (mixed $path): bool =>
            is_string($path) && preg_match(
                '~(?:^|/)public/.*(?:process-course-notification-outbox|run-payment-notifications)\.php$~',
                $path
            ) === 1
        )) === 0,

    'inspector packaging is complete or intentionally absent' =>
        $inspectorPackageValid($manifest['sifFiles'], $inspectorPresent),
    'inspector CLI is never in PAY public/' =>
        count(array_filter($manifest['sifFiles'], static fn (mixed $p): bool =>
            is_string($p) && str_starts_with($p, 'public/')
            && str_contains($p, 'inspect-notification-outbox.php')
        )) === 0,
    'synthetic inspector absence is supported' =>
        $inspectorPackageValid($withoutInspector, [false, false]),
    'synthetic inspector complete integration is supported' =>
        $inspectorPackageValid([...$withoutInspector, ...$inspectorPaths], [true, true]),
    'negative fixture: a single inspector manifest entry fails closed' =>
        !$inspectorPackageValid([...$withoutInspector, $inspectorPaths[0]], [false, false])
        && !$inspectorPackageValid([...$withoutInspector, $inspectorPaths[0]], [true, false]),
    'negative fixture: partial inspector files or duplicate manifest entry fail' =>
        !$inspectorPackageValid([...$withoutInspector, ...$inspectorPaths], [true, false])
        && !$inspectorPackageValid(
            [...$withoutInspector, ...$inspectorPaths, $inspectorPaths[0]],
            [true, true]
        ),

    // Mutations are strictly IN MEMORY, never written or executed.
    // These negative fixtures use exactly the production-check predicates,
    // so an accidental regression of a predicate cannot silently PASS.
    'negative fixture: adding COURSE to supplemental list is rejected' =>
        $exclusive($codes) && !$exclusive([...$codes, $courseCode]),
    'negative fixture: dropping per-UUID supplemental guard is rejected' =>
        $checkDirect($one)
        && !$checkDirect(str_replace($directGuard, 'if (false)', $one)),
    'negative fixture: guard without early UNSUPPORTED return is rejected' =>
        $checkDirect($one)
        && !$checkDirect(str_replace(
            $directReturn, "return ['status' => 'PENDING'];", $one
        )),
    'negative fixture: replacing per-UUID CURS template guard is rejected' =>
        $checkCourse($courseLookup)
        && !$checkCourse(str_replace(
            $courseGuard,
            "(string) \$row['TEMPLATE_CODE'] !== 'PACK_PAYMENT_CONFIRMED'",
            $courseLookup
        )),
    'negative fixture: duplicate release path is rejected' =>
        $uniquePaths($manifest['sifFiles'])
        && !$uniquePaths([...$manifest['sifFiles'], $requiredPaths[0]]),
];

$failed = 0;
foreach ($checks as $name => $valid) {
    echo ($valid ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$valid) {
        $failed++;
    }
}
echo sprintf(
    "UC-058 consumer ownership: %d PASS / %d FAIL (offline source contract)\n",
    count($checks) - $failed,
    $failed
);
exit($failed === 0 ? 0 : 1);
