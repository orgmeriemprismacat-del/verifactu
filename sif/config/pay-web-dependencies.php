<?php

// Shared with the code-only Node package builder; no secrets or runtime code.
$dependencies = json_decode(file_get_contents(__DIR__ . '/pay-web-dependencies.json'), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($dependencies) || !array_is_list($dependencies)) {
    throw new RuntimeException('Invalid PAY dependency manifest');
}
foreach ($dependencies as $dependency) {
    if (!is_string($dependency) || preg_match('~^[A-Za-z0-9_/-]+\.php$~D', $dependency) !== 1) {
        throw new RuntimeException('Invalid PAY dependency path');
    }
}
return $dependencies;
