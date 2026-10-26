<?php

declare(strict_types=1);

// Example SHAPE ONLY. This intentionally rejects EVERY action.
// Never copy into the private runtime path and enable the flag as a working
// commercial configuration. An approved project owner must implement each
// callback using independently trusted SIF/WEB sources and documented
// category, retention, role and tax policies before any DEV activation.
// Optional additional key `notification`:
// ['template_code'=>'COURSE_PRICE_UPDATED_ALUMNE', 'template_version'=>APPROVED_VERSION,
//  'approve_template'=>Closure(string $code,string $version,array $case):bool].
// Omit until approved. Used ONLY by the separately granted reconcile-notification
// action; complete/reconcile never implicitly enqueue. No default version/approval.
// bind-approved-amount uses resolve_quote inside the existing binder transaction;
// it requires its own explicitly configured role and UC020B_* case grant.
return [
    // actor, locked case, locked operation, optional server-generated proposal
    'authorize_case' => static fn(
        string $actor, array $case, array $operation, array $context
    ): bool => false,

    // PDO SIF, case, operation. Check actual receipts/payment/intent ledgers,
    // not merely NULL fields on the commercial_operation row.
    'no_economic_effects' => static fn(
        \PDO $sif, array $case, array $operation
    ): bool => false,

    // PDO SIF, case, operation, WEB row from trusted database. Compute an
    // authoritative price and AP/ordinary fallback, NEVER accept a POST quote.
    // Contract: exactly confirmed, discount, gross, net, offer_type,
    // outcome, revision, rule_version. Return strings with exact money.
    'resolve_quote' => static function(
        \PDO $sif, array $case, array $operation, array $enrollment
    ): array {
        throw new RuntimeException('UC020b approved pricing source unavailable.',503);
    },

    // PDO SIF, locked case/operation, server-derived proposal. Must recheck
    // the SAME revision, quote and eligibility inside the writer transaction.
    'verify_fresh_quote' => static fn(
        \PDO $sif, array $case, array $operation, array $proposal
    ): bool => false,

    // actor, STABLE business request id, server quote, opaque signed consent.
    // Check current identity, case, exact request, amount, revision, expiry,
    // issuer, audience and nonce. NEVER treat a browser checkbox as consent.
    'verify_consent' => static fn(
        string $actor, string $requestId, array $proposal, string $opaqueProof
    ): bool => false,

    // PDO SIF and WEB, locked case, locked operation. Strict true ONLY when
    // all checkout channels physically honor the documentary pending fence.
    'payment_fence' => static fn(
        \PDO $sif, \PDO $web, array $case, array $operation
    ): bool => false,

    // PDO SIF, locked case, operation after WEB CAS. Must recompute the quote
    // without assuming WEB is still PENDING, then match the durable receipt.
    'resolve_fresh_proposal' => static function(
        \PDO $sif, array $case, array $operation
    ): array {
        throw new RuntimeException('UC020b post-WEB trusted quote unavailable.',503);
    },
];
