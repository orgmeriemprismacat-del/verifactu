<?php
declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\DiscountEvidenceCaseAccess;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED'], 405);
    return;
}
try {
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) {
        throw SifException::validation('UC116 case lookup body is too large.');
    }
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $policy = require dirname(__DIR__, 3) . '/config/discount-evidence.php';
    $db = ConnectionFactory::make($config);
    $auth = $config['internal_api'] ?? [];
    $identity = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($auth['key_id'] ?? ''), (string) ($auth['secret'] ?? ''),
        (int) ($auth['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', '/api/discount-evidence/case.php');
    $actor = (string) ($identity['actor_id'] ?? '');
    $roles = (array) ($identity['roles'] ?? []);
    $access = new DiscountEvidenceCaseAccess($db, $policy['roles_by_action']);
    $body = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($body) || !in_array($body['action'] ?? null, ['lookup','list'], true)) {
        throw SifException::validation('UC116 case lookup action is invalid.');
    }
    if ($body['action'] === 'lookup') {
        if (array_keys($body) !== ['action','id_insc']
            || !is_int($body['id_insc']) || $body['id_insc'] < 1) {
            throw SifException::validation('UC116 case lookup identifier is invalid.');
        }
        $id = $body['id_insc'];
        $stmt = $db->prepare("SELECT v.UUID_VALIDATION, v.STATUS, v.SUBJECT_PARTY_KEY, "
            . "o.UUID_OPERATION, o.SOURCE_ID FROM commercial_operation o "
            . "JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION "
            . "WHERE o.SOURCE_TYPE='UC116_DOC' AND o.SOURCE_ID=? "
            . "AND v.DISCOUNT_TYPE IN ('5','6','7','8') LIMIT 2");
        $stmt->execute([(string) $id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) throw SifException::conflict('UC116 case requires one documentary validation.');
        $case = $rows[0];
        $access->assertAllowed($actor, (string) $case['UUID_VALIDATION'],
            (string) $case['UUID_OPERATION'], (string) $case['SUBJECT_PARTY_KEY'],
            'READ_EVIDENCE', $roles);
        JsonResponse::send(['ok'=>true,'result'=>[
            'id_insc'=>$id, 'uuid_validation'=>(string) $case['UUID_VALIDATION'],
            'status'=>(string) $case['STATUS'],
        ]]);
        return;
    }
    if (array_keys($body) !== ['action','after_id']
        || !is_int($body['after_id']) || $body['after_id'] < 0) {
        throw SifException::validation('UC116 case pagination is invalid.');
    }
    $stmt = $db->prepare("SELECT v.UUID_VALIDATION,v.SUBJECT_PARTY_KEY,v.STATUS,"
        . "o.UUID_OPERATION,o.SOURCE_ID FROM discount_evidence_access_grant g "
        . "JOIN discount_validation v ON v.UUID_VALIDATION=g.UUID_VALIDATION "
        . "JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION "
        . "WHERE g.ACTOR_ID=? AND g.ACTION_CODE='READ_EVIDENCE' "
        . "AND g.REVOKED_AT IS NULL AND g.EXPIRES_AT>UTC_TIMESTAMP() "
        . "AND o.SOURCE_TYPE='UC116_DOC' AND v.STATUS='PENDING' "
        . "AND v.DISCOUNT_TYPE IN ('5','6','7','8') "
        . "AND o.SOURCE_ID REGEXP '^[1-9][0-9]*$' "
        . "AND CAST(o.SOURCE_ID AS UNSIGNED)>? "
        . "ORDER BY CAST(o.SOURCE_ID AS UNSIGNED) ASC LIMIT 26");
    $stmt->execute([$actor, $body['after_id']]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $hasMore = count($rows) > 25;
    $rows = array_slice($rows, 0, 25);
    $cases = [];
    foreach ($rows as $row) {
        $access->assertAllowed($actor, (string) $row['UUID_VALIDATION'],
            (string) $row['UUID_OPERATION'], (string) $row['SUBJECT_PARTY_KEY'],
            'READ_EVIDENCE', $roles);
        $cases[] = ['id_insc'=>(int) $row['SOURCE_ID'],
            'uuid_validation'=>(string) $row['UUID_VALIDATION'], 'status'=>'PENDING'];
    }
    JsonResponse::send(['ok'=>true,'result'=>[
        'cases'=>$cases, 'has_more'=>$hasMore,
        'next_after_id'=>$cases === [] ? $body['after_id'] : $cases[count($cases)-1]['id_insc'],
    ]]);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    JsonResponse::send(['ok'=>false,'error'=>'UC116_CASE_LOOKUP_REJECTED'],
        in_array($code,[401,403,409,422,503],true) ? $code : 503);
}