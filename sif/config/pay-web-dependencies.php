<?php

// Shared with the code-only Node package builder; no secrets or runtime code.
$dependencies = json_decode(file_get_contents(__DIR__ . '/pay-web-dependencies.json'), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($dependencies) || !array_is_list($dependencies)) {
    throw new RuntimeException('Invalid PAY dependency manifest');
}
foreach ($dependencies as $dependency) {
    if (!is_string($dependency)) {
        throw new RuntimeException('Invalid PAY dependency path');
    }
    // The PHP include inventory may name the audited PAY-only return scripts.
    // Reject unrelated JS rather than silently broadening the trusted surface.
    $isPhp = preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.php$~D', $dependency) === 1;
    $isPayReturnScript = in_array($dependency, [
        'js1619773569/pay-course-return.js',
        'js1619773569/pay-group-return.js',
        'js1619773569/pay-pack-return.js',
    ], true);
    if (!$isPhp && !$isPayReturnScript) {
        throw new RuntimeException('Invalid PAY dependency path');
    }
}
return $dependencies;
