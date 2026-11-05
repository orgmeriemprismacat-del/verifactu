<?php
declare(strict_types=1);

/**
 * Contracte visual offline del shell INTRANET-DEV.
 * Sense BD, sessió ni HTTP. Un PASS no acredita el desplegament a Comvive.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$read = static function (string $path) use ($root): string {
    $full = $root . '/' . $path;
    if (!is_file($full) || is_link($full)) {
        throw new RuntimeException('SOURCE_MISSING: ' . $path);
    }
    $contents = file_get_contents($full);
    if (!is_string($contents)) throw new RuntimeException('SOURCE_UNREADABLE: ' . $path);
    return $contents;
};

$checks = 0;
$errors = [];
$check = static function (bool $condition, string $name) use (&$checks, &$errors): void {
    ++$checks;
    if (!$condition) $errors[] = $name;
};

try {
    $access = $read('app/IntranetDevAccess.php');
    $home = $read('app/IntranetDevHome.php');
    $topicCss = $read('public/assets/css/home-topics.css');

    $font = $root . '/public/assets/fonts/MaterialIcons-Regular.woff2';
    $check(is_file($font) && !is_link($font) && filesize($font) > 1000, 'LOCAL_MATERIAL_FONT_MISSING');
    $check(str_contains($access, "font-src 'self'"), 'CSP_SAME_ORIGIN_FONT_REQUIRED');
    foreach (['public/assets/css/general.min.css', 'public/css/general.min.css'] as $path) {
        $css = $read($path);
        $check(str_contains($css, "src:url('/assets/fonts/MaterialIcons-Regular.woff2')"),
            'CSS_FONT_PATH_NOT_LOCAL:' . $path);
        $check(!str_contains($css, 'fonts.gstatic.com'), 'CSS_EXTERNAL_FONT:' . $path);
        $check(str_contains($css, '.material-icons{'), 'ICON_LIGATURE_CLASS_MISSING:' . $path);
    }

    $generalLink = strpos($access, '/assets/css/general.min.css?v=');
    $check($generalLink !== false, 'GENERAL_ICON_CSS_NOT_VERSIONED');
    $check(str_contains($access, "hash_file('sha256', dirname(__DIR__) . '/public/assets/css/general.min.css')"),
        'GENERAL_ICON_CSS_CACHE_BUST_MISSING');
    $topicLink = strpos($access, '/assets/css/home-topics.css?v=');
    $shellLink = strpos($access, '/css/intra-dev-access.css?v=');
    $check($topicLink !== false && $shellLink !== false && $topicLink > $shellLink,
        'TOPIC_CSS_NOT_LOADED_AFTER_SHELL');
    $check(str_contains($access, "hash_file('sha256', dirname(__DIR__) . '/public/assets/css/home-topics.css')"),
        'TOPIC_CSS_CACHE_BUST_MISSING');
    $check(str_contains($home, "require_once __DIR__ . '/IntranetHomeTopic.php'"),
        'TOPIC_CLASS_NOT_INCLUDED');
    $check(str_contains($home, "IntranetHomeTopic::forFunctionId((int) \$f['ID_FUNCIO'])"),
        'TOPIC_NOT_DERIVED_FROM_FUNCTION_ID');
    $check(str_contains($home, 'data-home-topic="'),
        'CARD_TOPIC_ATTRIBUTE_MISSING');
    $check(!str_contains($topicCss, '.card-blau[id]'), 'TOPIC_REQUIRES_LEGACY_HTML_ID');
    $check(str_contains($topicCss, 'background:var(--home-topic-solid)'),
        'HEADER_AND_BUTTON_NOT_SEMANTIC_COLOR');

    $colors = [
        'developer' => '#754b9e', 'marketing' => '#207b75',
        'academic' => '#277c60', 'enrollment' => '#1c7c8b',
        'campus' => '#35699d', 'reports' => '#5363a4',
        'payments' => '#a66927', 'withdrawals' => '#a95540',
        'discounts' => '#687e30', 'images' => '#994c7d',
        'data' => '#526579', 'sif' => '#285777', 'errors' => '#a63138',
    ];
    foreach ($colors as $topic => $hex) {
        $selector = '[data-home-topic="' . $topic . '"]';
        $start = strpos($topicCss, $selector);
        $end = $start === false ? false : strpos($topicCss, '}', $start);
        $segment = $start !== false && $end !== false ? substr($topicCss, $start, $end - $start) : '';
        $check(str_contains($segment, '--home-topic-solid:' . $hex),
            'TOPIC_PALETTE_MISMATCH:' . $topic);
    }

    require_once $root . '/app/IntranetHomeTopic.php';
    foreach ([23 => 'developer', 24 => 'marketing', 25 => 'marketing', 26 => 'marketing'] as $id => $topic) {
        $check(IntranetHomeTopic::forFunctionId($id) === $topic, 'CALENDAR_TOPIC_MISMATCH:' . $id);
    }
} catch (Throwable $e) {
    $errors[] = 'EXCEPTION:' . $e->getMessage();
}
$ok = $errors === [];
echo json_encode([
    'audit' => 'INTRA_DEV_HOME_VISUAL_CONTRACT',
    'status' => $ok ? 'OFFLINE_VISUAL_CONTRACT_PASS_HTTP_PENDING' : 'OFFLINE_VISUAL_CONTRACT_FAIL',
    'assertions' => $checks,
    'errors' => $errors,
    'http_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($ok ? 0 : 2);
