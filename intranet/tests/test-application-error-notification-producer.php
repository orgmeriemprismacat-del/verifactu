<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/IntranetErrorNotificationProducer.php';
require_once dirname(__DIR__) . '/NotificationAudienceResolver.php';

$assertions = 0;
$expect = static function (bool $condition, string $description) use (&$assertions): void {
    if (!$condition) throw new RuntimeException($description);
    $assertions++;
};
$reject = static function (callable $code) use (&$assertions): void {
    try {
        $code();
        throw new RuntimeException('Expected rejection');
    } catch (DomainException) {
        $assertions++;
    }
};

$make = static fn(string $origin, string $eventId, string $errorCode, string $severity, string $date)
    => IntranetErrorNotificationProducer::normalizeError($origin, $eventId, $errorCode, $severity, $date);
$web = $make('WEB', 'request:2620:20261011', '2620', 'HIGH', '2026-10-11 07:00:00');
$expect($web['origin'] === 'WEB', 'WEB origin must be retained');
$expect($web['event_id'] === 'request:2620:20261011', 'Deduplication key must be stable');
$expect($web['category'] === 'ERROR_WEB', 'WEB category must be specific');
$expect($web['code'] === '2620', 'Error code must be retained');
$expect($web['action_required'] === 1, 'Review-required events must be actionable');
$expect(!str_contains($web['message'], 'http://'), 'Raw URLs must not be included');
$expect($web['sif_incident_uuid'] === null, 'Application errors must not impersonate SIF incidents');
$intranet = $make('intranet', 'user_action:ef4d4b35', 'E099', 'CRITICAL', '2026-10-11 07:00:00');
$expect($intranet['category'] === 'ERROR_INTRANET', 'Intranet category must be specific');

$reject(fn () => $make('SIF', 'abc', '2620', 'HIGH', '2026-10-11 07:00:00'));
$reject(fn () => $make('WEB', '', '2620', 'HIGH', '2026-10-11 07:00:00'));
$reject(fn () => $make('WEB', 'id with spaces', '2620', 'HIGH', '2026-10-11 07:00:00'));
$reject(fn () => $make('WEB', 'id', str_repeat('X', 81), 'HIGH', '2026-10-11 07:00:00'));
$reject(fn () => $make('WEB', 'id', '2620', 'URGENT', '2026-10-11 07:00:00'));
$reject(fn () => $make('WEB', 'id', '2620', 'HIGH', '2026-02-31 07:00:00'));

$expect(NotificationAudienceResolver::parseRoleNames('ADMIN,ADMIN, AUDITOR') === ['ADMIN','AUDITOR'],
    'Audience role parser must deduplicate');
$expect(NotificationAudienceResolver::parseRoleNames('') === [], 'Audience must stay unconfigured by default');
$reject(fn () => NotificationAudienceResolver::parseRoleNames('ADMIN;EVERYONE'));
$reject(fn () => NotificationAudienceResolver::parseRoleNames('ADMIN, USER EMAIL'));
echo "PASS: {$assertions} non-DB application error notification assertions\n";
