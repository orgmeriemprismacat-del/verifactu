<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentAccessOtpService;
use Prisma\Sif\Service\CoursePayerV2;
use Prisma\Sif\Service\CoursePayerEvents;
use Prisma\Sif\Service\CoursePayerWithdrawal;

require dirname(__DIR__, 3) . '/src/autoload.php';
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    JsonResponse::send(['ok'=>false, 'error'=>'Method not allowed'], 405);
    return;
}
// The fixed SIF endpoint may be the first PHP entry point of the request.
// Resolve the canonical private INI before evaluating the existing OTP gate.
$stage='RUNTIME';
try {
    require_once dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    if (!defined('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED')) {
        throw new RuntimeException('Payer runtime configuration unavailable',503);
    }
    $stage='OTP_GATE';
    PaymentAccessOtpService::assertEnabled();
    $stage='INPUT';
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || strlen($raw) < 2 || strlen($raw) > 16384) {
        throw SifException::validation('Invalid contact command');
    }
    $stage='CONFIG';
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $stage='SIF_DB';
    $db = ConnectionFactory::make($config);
    $internal = (array) ($config['internal_api'] ?? []);
    $stage='AUTH';
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''), (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', '/api/payment-access/contact.php');
    $roles = array_map('strtoupper', (array) ($actor['roles'] ?? []));
    if (!in_array('INTRANET_PAYMENT_LINK_REVOCATION_GRANTED', $roles, true)
        || in_array('PAYMENT_CHANNEL', $roles, true)) {
        throw SifException::forbidden('Secretary finance write permission required');
    }

    $stage='COMMAND';
    $command = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($command)
        || !in_array($command['action'] ?? null, ['READ', 'SET', 'REVOKE', 'READ_RECEIPT', 'WITHDRAW_ACCESS'], true)
        || !is_int($command['id_insc'] ?? null) || $command['id_insc'] <= 0) {
        throw SifException::validation('Invalid payer contact scope');
    }
    $id = $command['id_insc'];
    $action = $command['action'];
    $stage='RECEIPT';
    if ($action==='READ_RECEIPT') {
        $original=$command['command']??null;
        if (count($command)!==3 || !CoursePayerV2::enabled() || !is_array($original)
            || ($original['id_insc']??null)!==$id
            || !in_array($original['action']??null,['SET','WITHDRAW_ACCESS'],true)
            || ($original['action']==='SET' && !is_array($original['profile']??null))) throw SifException::validation('Invalid receipt scope');
        $found=$original['action']==='WITHDRAW_ACCESS'
            ? CoursePayerWithdrawal::hasReceipt($db,$original,(string)$actor['actor_id'])
            : CoursePayerV2::hasReceipt($db,$original,(string)$actor['actor_id']);
        JsonResponse::send(['ok'=>true,'result'=>['found'=>$found,'payer_receipt'=>$found?$original['request']:null]]);
        return;
    }
    $managed=array_key_exists('profile',$command);
    $withdraw=$action==='WITHDRAW_ACCESS';
    if ($withdraw) {
        if (!CoursePayerV2::enabled()) throw SifException::unavailable('Payer V2 unavailable');
        if (CoursePayerWithdrawal::hasReceipt($db,$command,(string)$actor['actor_id'])) {
            JsonResponse::send(['ok'=>true,'result'=>['payer_receipt'=>$command['request']]]);
            return;
        }
        if (!CoursePayerWithdrawal::enabled()) throw SifException::unavailable('Payer withdrawal disabled');
    }
    // Exact replay is read-only and actor-bound. In particular a subsequent
    // payment, contact change or disabled write provider cannot undo a receipt.
    if ($managed && $action==='SET' && CoursePayerV2::enabled()
        && CoursePayerV2::hasReceipt($db,$command,(string)$actor['actor_id'])) {
        JsonResponse::send(['ok'=>true,'result'=>['payer_receipt'=>$command['request']]]);
        return;
    }
    $stage='WEB_DB';
    $legacy = ConnectionFactory::makeLegacy($config);
    $stage='WEB_SCOPE';
    $stmt = $legacy->prepare(
        "SELECT IDPAG, TIPUS_INSC, `INSC CURS`, FACTURA_RELACIONADA
         FROM inscripcions WHERE ID = ? LIMIT 2"
    );
    $stmt->execute([$id]);
    $enrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($enrollments) !== 1
        || (($enrollments[0]['TIPUS_INSC'] ?? null) === 'T')
        || !in_array((string) $enrollments[0]['INSC CURS'], ['0','1','M'], true)
        || (int) $enrollments[0]['IDPAG'] <= 0) {
        throw SifException::conflict('Not a unique payable course enrollment');
    }
    $idpag = (int) $enrollments[0]['IDPAG'];
    $siblings = $legacy->prepare('SELECT COUNT(*) FROM inscripcions WHERE IDPAG = ?');
    $siblings->execute([$idpag]);
    if ((int) $siblings->fetchColumn() !== 1) {
        throw SifException::conflict('Payment order is shared by more than one enrollment');
    }
    $stage='CONTACT_HISTORY';
    $statement = $db->prepare(
        "SELECT UUID_AUTHORIZATION, PAYER_NAME, PAYER_EMAIL, STATUS, AUTHORIZED_BY,
                CHANGE_REASON, CREATED_AT, REVOKED_AT, REVOKED_BY, IDPAG
         FROM payment_access_contact WHERE SOURCE_TYPE='CURS' AND ID_INSC=?
         ORDER BY CREATED_AT DESC, UUID_AUTHORIZATION DESC LIMIT 30"
    );

    if ($managed && ($action!=='SET' || !CoursePayerV2::ready())) throw SifException::unavailable('Payer V2 unavailable');
    if (!$managed && strlen($raw)>4096) throw SifException::validation('Invalid contact command');
    if ($action !== 'READ') {
        $stage='CONTACT_WRITE';
        $reason = trim((string) ($command['reason'] ?? ''));
        if ($reason === '' || strlen($reason) > 255) {
            throw SifException::validation('Reason for contact change is required');
        }
        $payerName = null;
        $email = null;
        if ($action === 'SET') {
            if (!is_string($command['payer_name'] ?? null)
                || !is_string($command['payer_email'] ?? null)) {
                throw SifException::validation('Name and email are required');
            }
            $payerName = trim($command['payer_name']);
            $email = strtolower(trim($command['payer_email']));
            if (preg_match_all('/./us', $payerName) < 2 || strlen($payerName) > 150
                || preg_match('/[\x00-\x1F\x7F<>]/', $payerName)
                || filter_var($email, FILTER_VALIDATE_EMAIL) === false
                || strlen($email) > 254) {
                throw SifException::validation('Invalid payer name or address');
            }
        }
        // Serialize all contact changes within one enrollment, not the fiscal ledger.
        $lockName = 'prisma:payment-otp:' . $id;
        $lock = $db->prepare('SELECT GET_LOCK(?, 3)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw SifException::conflict('Contact update is busy');
        }
        $courseLock='sif:uc014:course:'.$id;
        $owned=false;
        try {
            if ($managed || $withdraw) {
                $lock->execute([$courseLock]);
                $owned=(int)$lock->fetchColumn()===1;
                if (!$owned) throw SifException::conflict('Payment in progress');
                if (!$legacy->beginTransaction()) throw SifException::unavailable('WEB lock unavailable');
            }
            if (!$db->beginTransaction()) throw SifException::unavailable('Contact transaction failed');
            if (($managed && !CoursePayerV2::prepare($db,$legacy,$command,(string)$actor['actor_id'],$idpag))
                || ($withdraw && !CoursePayerWithdrawal::prepare($db,$legacy,$command,(string)$actor['actor_id']))) {
                $db->rollBack();
                JsonResponse::send(['ok'=>true,'result'=>['payer_receipt'=>$command['request']]]);
                return;
            }
            // The managed writer uses the same transaction for the contact,
            // OTP challenges, debt/link events and idempotent receipt.
            $revoked=$db->prepare(
                "UPDATE payment_access_contact SET STATUS='REVOKED',
                   REVOKED_AT=UTC_TIMESTAMP(6), REVOKED_BY=?
                 WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND STATUS='ACTIVE'".
                ($withdraw?' AND IDPAG=? AND UUID_AUTHORIZATION=?':'')
            );
            $revocationArgs=[(string)$actor['actor_id'],$id];
            if ($withdraw) array_push($revocationArgs,$command['order'],$command['expected']);
            if (!$revoked||!$revoked->execute($revocationArgs)||($withdraw&&$revoked->rowCount()!==1))
                throw SifException::unavailable('Contact revocation failed');
            $invalidated=$db->prepare(
                "UPDATE payment_access_challenge
                 SET STATUS='INVALIDATED', INVALIDATED_AT=UTC_TIMESTAMP(6)
                 WHERE SOURCE_TYPE='CURS' AND ID_INSC=?
                   AND STATUS IN ('PREPARING','SENDING','SENT')"
            );
            if (!$invalidated||!$invalidated->execute([$id])) throw SifException::unavailable('Challenge invalidation failed');
            $uuid = $withdraw ? $command['expected'] : null;
            if ($action === 'SET') {
                $uuid = (new UuidGenerator())->generate();
                $insert=$db->prepare(
                    "INSERT INTO payment_access_contact
                     (UUID_AUTHORIZATION,SOURCE_TYPE,ID_INSC,IDPAG,PAYER_NAME,PAYER_EMAIL,
                      EMAIL_SHA256,AUTHORIZED_BY,CHANGE_REASON,STATUS)
                     VALUES (?, 'CURS', ?, ?, ?, ?, ?, ?, ?, 'ACTIVE')"
                );
                if (!$insert||!$insert->execute([$uuid, $id, $idpag, $payerName, $email,
                    hash('sha256', $email), (string) $actor['actor_id'], $reason])||$insert->rowCount()!==1)
                    throw SifException::unavailable('Contact insertion failed');
            }
            $audit=$db->prepare(
                'INSERT INTO payment_access_audit
                 (EVENT_CODE,SOURCE_TYPE,ID_INSC,IDPAG,UUID_AUTHORIZATION,ACTOR_TYPE,ACTOR_ID,RECIPIENT_SHA256)
                 VALUES (?, \'CURS\', ?, ?, ?, \'SECRETARIA\', ?, ?)'
            );
            if (!$audit||!$audit->execute([$action === 'SET' ? 'CONTACT_CHANGED' : 'CONTACT_REVOKED',
                $id, $idpag, $uuid, (string) $actor['actor_id'],
                $email === null ? null : hash('sha256', $email)])||$audit->rowCount()!==1)
                throw SifException::unavailable('Contact audit failed');
            if ($managed) CoursePayerV2::record($db,$command,(string)$actor['actor_id'],$uuid);
            if ($withdraw) CoursePayerWithdrawal::record($db,$command,(string)$actor['actor_id']);
            if (!$managed && !$withdraw && CoursePayerEvents::enabled()) {
                CoursePayerEvents::revoke($db,$id,$idpag,(string)$actor['actor_id'],$reason);
            }
            if (!$db->commit()) throw SifException::unavailable('Unknown payer outcome');
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        } finally {
            try {
                if (($managed || $withdraw) && $legacy->inTransaction()) $legacy->rollBack();
            } finally {
                try { if ($owned) $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$courseLock]); }
                finally { $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]); }
            }
        }
    }
    if ($managed || $withdraw) {
        JsonResponse::send(['ok'=>true,'result'=>['payer_receipt'=>$command['request']]]);
        return;
    }
    $stage='CONTACT_HISTORY';
    $v2read=$action==='READ' && ($command['payer_v2']??null)===true && CoursePayerV2::enabled();
    $readLock='prisma:payment-otp:'.$id;
    $readOwned=false;
    try {
        if ($v2read) {
            $lock=$db->prepare('SELECT GET_LOCK(?, 3)');
            if (!$lock||!$lock->execute([$readLock])||(int)$lock->fetchColumn()!==1)
                throw SifException::conflict('Contact update is busy');
            $readOwned=true;
        }
        if (!$statement->execute([$id])) throw SifException::unavailable('Contact history unavailable');
        $contactHistory = $statement->fetchAll(PDO::FETCH_ASSOC);
        $extra=[];
        if ($v2read) {
            $extra=['events'=>CoursePayerEvents::summary($db,$id,$idpag),'receipts'=>CoursePayerV2::receiptHistory($db,$id,$idpag),
                'payer_v2_ready'=>CoursePayerV2::ready(),'capabilities'=>CoursePayerV2::capabilities()];
            // The payer ACL grants a coverage status, not fiscal document
            // visibility. Details are read independently through the economics owner.
            try {
                $extra['fiscal_coverage']=CoursePayerV2::fiscalCoverage($db,$id,(int)$enrollments[0]['FACTURA_RELACIONADA']);
            } catch (Throwable $e) {
                $extra['fiscal_coverage']='UNKNOWN';
                error_log('INTRA_PAYER_FISCAL_COVERAGE_UNAVAILABLE '.get_class($e));
            }
            $withdrawalStorage=CoursePayerWithdrawal::available($db);
            $extra['withdrawal_ready']=$withdrawalStorage && CoursePayerWithdrawal::enabled();
            if ($withdrawalStorage) $extra['withdrawals']=CoursePayerWithdrawal::history($db,$id,$idpag);
            foreach ($contactHistory as $contact) {
                if ($contact['STATUS']==='ACTIVE') {
                    if ((int)$contact['IDPAG']!==$idpag || isset($extra['delivery']))
                        throw SifException::conflict('Payer scope changed');
                    $extra['delivery']=CoursePayerV2::deliveryState($db,$id,$idpag,$contact['UUID_AUTHORIZATION']);
                    $extra['payer_profile']=CoursePayerV2::profile($db,$id,$idpag,$contact['UUID_AUTHORIZATION']);
                }
            }
        }
    } finally {
        if ($readOwned) $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$readLock]);
    }
    if (!$v2read) foreach ($contactHistory as &$contact) { unset($contact['IDPAG']); }
    unset($contact);
    // Each code request freezes the *actual planned recipient*; later contact
    // changes never rewrite old snapshots. SMTP_ACCEPTED is not inbox delivery.
    $stage='OTP_HISTORY';
    $deliveries = $db->prepare(
        "SELECT UUID_CHALLENGE, RECIPIENT_EMAIL_SNAPSHOT, STATUS,
                CREATED_AT, SMTP_ATTEMPTED_AT, SMTP_DESTINATION_EMAIL,
                SMTP_ACCEPTED_AT, VERIFIED_AT
         FROM payment_access_challenge
         WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND IDPAG=?
         ORDER BY CREATED_AT DESC, UUID_CHALLENGE DESC LIMIT 50"
    );
    $deliveries->execute([$id, $idpag]);
    JsonResponse::send(['ok'=>true,'result'=>$extra+[
        'id_insc'=>$id,'idpag'=>$idpag,
        'history'=>$contactHistory, 'deliveries'=>$deliveries->fetchAll(PDO::FETCH_ASSOC),
        'changed'=>$action !== 'READ'
    ]]);
} catch (Throwable $error) {
    // Private log only: fixed stage and HTTP status, never SQL, credentials,
    // recipient, request body or exception text.
    if (!($error instanceof JsonException)
        && (!($error instanceof SifException) || (int)$error->getCode()>=500)) {
        $status=$error instanceof SifException ? (int)$error->getCode() : 503;
        error_log('SIF_PAYER_CONTACT_FAIL stage='.$stage.' http='.$status);
    }
    if ($error instanceof JsonException) {
        JsonResponse::send(['ok'=>false, 'error'=>'Invalid JSON'], 422);
    } elseif ($error instanceof SifException) {
        JsonResponse::fromThrowable($error);
    } else {
        JsonResponse::send(['ok'=>false, 'error'=>'Contact administration unavailable'], 503);
    }
}
