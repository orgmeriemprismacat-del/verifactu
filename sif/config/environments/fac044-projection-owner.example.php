<?php
declare(strict_types=1);

// EXAMPLE ONLY. Deploying/activating this file is not part of code integration.
// Target: sif/private/config/fac044-projection-owner.php (read-only to PAY).
// The shared #1986 owner must provision the independently verified coverage
// implementation in the SAME private directory. No default/true callback.
// This native configuration also exposes the CUR010 committed zero-payment
// handoff. Positive/shared commercial approvals and retention are NOT
// supplied by this template; a verified specialist owner remains required.
$path=__DIR__.'/transitional-writer-coverage.php';
if (!is_file($path) || is_link($path) || (fileperms($path)&0022)!==0
    || is_writable(__DIR__) || is_writable($path)) {
    throw new RuntimeException('All-channel projection coverage not provisioned');
}
$coverage=(static fn(string $path)=>require $path)($path);
if (!$coverage instanceof Closure) throw new RuntimeException('Shared writer coverage contract missing');

return [
    'web_writer'=>[
        'dsn'=>(string)getenv('SIF_TRANSITIONAL_WEB_WRITER_DSN'),
        'user'=>(string)getenv('SIF_TRANSITIONAL_WEB_WRITER_USER'),
        'password'=>(string)getenv('SIF_TRANSITIONAL_WEB_WRITER_PASSWORD'),
    ],
    // Must verify actual participation of all writer channels and continuous
    // exclusion for the exact passed PDOs and scope. No transaction changes.
    'all_channel_coverage'=>$coverage,
];
