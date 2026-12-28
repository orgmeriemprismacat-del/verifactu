<?php
declare(strict_types=1);

// Optional custom deployment contract. The versioned native DEV file is now
// private/config/fac044-projection-owner.php; use this example only if the
// independent custodian supplies a different, fully accredited provider.
// Target: sif/private/config/fac044-projection-owner.php (read-only to PAY).
// The shared #1986 owner must provision the independently verified coverage
// implementation in the SAME private directory. No default/true callback.
// This native configuration also exposes the CUR010 committed zero-payment
// handoff. For native reuse of a positive ordinary UC006 reservation, the
// private owner may additionally supply BOTH closures below in its return
// array (no default or permissive callback):
// course_cancellation_protection(PDO $sif, PDO $web, array $source, string $event, string $actor): array
// course_cancellation_receipt_approval(PDO $sif, PDO $web, array $proof, string $event, string $actor): bool
// They must independently re-read current protection and receipt authority
// for the exact cancelled enrollment, event and actor under the same lease.
// This template does not manufacture those approvals or specialist rights.
// To enable the existing guarded retain/split capability, the private return
// array may also include BOTH independently maintained proof readers:
// retention_protection(PDO $sif, PDO $web, array $source, array $scope): array
// retention_receipt_approval(PDO $sif, PDO $web, array $receiptScope): bool
// They are NOT supplied by this example. The exact durable agreement,
// protection and receipt authority must already be approved and current.
// No application-generated approval, default true callback or new flag.
$path=__DIR__.'/transitional-writer-coverage.php';
if (!is_file($path) || is_link($path) || (fileperms($path)&0022)!==0
    || is_writable(__DIR__) || is_writable($path)) {
    throw new RuntimeException('All-channel projection coverage not provisioned');
}
$coverage=(static fn(string $path)=>require $path)($path);
if (!$coverage instanceof Closure) throw new RuntimeException('Shared writer coverage contract missing');

return [
    // DEV FAC044 obtains the existing WEB bundle from the central PAY runtime.
    // The independently qualified coverage/evidence closures remain mandatory.
    // Must verify actual participation of all writer channels and continuous
    // exclusion for the exact passed PDOs and scope. No transaction changes.
    'all_channel_coverage'=>$coverage,
];
