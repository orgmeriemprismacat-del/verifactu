<?php

declare(strict_types=1);

/**
 * Real UC-111 HTTP controller + real gate/guards/memo/actor;
 * fake only IO/auth services, in a temporary isolated file tree.
 * No MySQL, SIF network calls, SMTP or real user sessions.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$fixture = sys_get_temp_dir() . '/uc111-secretary-offline-' . bin2hex(random_bytes(8));
$app = $fixture . '/app';
$ajax = $app . '/ajax/alumnes';
$inc = $app . '/inc';
if (!mkdir($ajax, 0700, true) || !mkdir($inc, 0700, true)) {
    throw new RuntimeException('No temporary fixture directory');
}
$stubs = [
    'IntranetDiscountSectionAccess.php' => <<<'STUB'
<?php
final class IntranetDiscountSectionAccess {
    public static function actor(bool $sessionRechecked,string $permission='READ'): array {
        ++$GLOBALS['uc111_bootstraps'];
        if (!$sessionRechecked || !is_string($_SESSION['usuari'] ?? null)) {
            throw new RuntimeException('Rechecked intranet session required', 401);
        }
        if ($permission !== 'WRITE' || !($GLOBALS['uc111_can_edit'] ?? true)) {
            throw new RuntimeException('apartats.ROLS_EDITAR required', 403);
        }
        return ['secretary-test', ['2']];
    }
}
STUB,
    'LegacyInvoiceMutationAuthorization.php' => <<<'STUB'
<?php
final class LegacyInvoiceMutationAuthorization {
    public static function assertSameOrigin(): void { ++$GLOBALS['uc111_origin_checks']; }
}
STUB,
    'LegacyConnexioWeb.php' => <<<'STUB'
<?php
class mysqli {
    public function set_charset(string $charset): bool { return $charset === 'utf8mb4'; }
}
class LegacyConnexioWeb {
    public ?mysqli $connexio = null;
    public function connectarBD(): void { $this->connexio = new mysqli(); }
    public function desconectarBD(): void { ++$GLOBALS['uc111_web_close']; }
}
STUB,
    'LegacyNoviceDecisionWriter.php' => <<<'STUB'
<?php
class LegacyNoviceDecisionWriter {
    public function apply(mysqli $db, int $id, int $decision): array {
        ++$GLOBALS['uc111_writes'];
        $GLOBALS['uc111_state'] = $decision === 1 ? 1 : 2;
        return ['status' => 'UPDATED', 'legacy_status' => $GLOBALS['uc111_state']];
    }
}
STUB,
    'LegacyNoviceValidationLookup.php' => <<<'STUB'
<?php
class LegacyNoviceValidationLookup {
    public function status(int $id): int { ++$GLOBALS['uc111_reads']; return $GLOBALS['uc111_state']; }
}
STUB,
    'SifInternalNovicePromotionClient.php' => <<<'STUB'
<?php
class SifInternalNovicePromotionClient {
    public function beginDecision(string $actor, array $roles, string $requestId, int $id, int $desired): array {
        ++$GLOBALS['uc111_preclaims'];
        return ['_http_status' => 200, 'ok' => true, 'journal' => [
            'request_id' => $requestId, 'state' => 'REQUESTED',
            'idempotency_reused' => $GLOBALS['uc111_state'] !== 0,
        ]];
    }
    public function projectDecision(string $actor, array $roles, string $requestId, int $id): array {
        ++$GLOBALS['uc111_projections'];
        if ($GLOBALS['uc111_uncertain_projection'] ?? false) throw new RuntimeException('uncertain SIF outcome', 503);
        return ['_http_status'=>200, 'ok'=>true,
            'journal'=>['request_id'=>$requestId,'state'=>'OUTBOX_QUEUED'],
            'decision'=>['decision'=>$GLOBALS['uc111_state'] === 1 ? 'VALIDATED' : 'REJECTED'],
            'notification_outbox_queued'=>true];
    }
}
STUB,
];
$original = [];
foreach (['SIF_ENV','SIF_NOVICE_SECRETARY_DECISION_ENABLED',
    'SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED', 'SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED'] as $name) {
    $original[$name] = getenv($name);
}
$passed = 0;
$check = static function(bool $good, string $label) use (&$passed): void {
    if (!$good) throw new RuntimeException('UC111 fixture failed: ' . $label);
    ++$passed;
};
try {
    if (!copy($root.'/app/ajax/alumnes/sendMsgValidatProfessorNovell.php', $ajax.'/sendMsgValidatProfessorNovell.php')) {
        throw new RuntimeException('Missing real secretary handler');
    }
    foreach (['NoviceSecretaryRuntimeGate.php', 'NoviceSecretaryCutoverGuard.php',
        'NoviceValidationRequestMemo.php', 'SifAuthenticatedActor.php'] as $file) {
        if (!copy($root.'/app/'.$file, $app.'/'.$file)) throw new RuntimeException('Missing real '.$file);
    }
    foreach ($stubs as $name => $code) file_put_contents($app.'/'.$name, $code);
    file_put_contents($inc.'/comprovarSessio.php', "<?php \$configOk = true;\n");
    putenv('SIF_ENV=development');
    putenv('SIF_NOVICE_SECRETARY_DECISION_ENABLED=1');
    putenv('SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED=1');
    putenv('SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED=0');
    $target = $ajax.'/sendMsgValidatProfessorNovell.php';
    $request = static function (string $reqId, mixed $decision = '1', string $csrf = 'valid') use ($target): array {
        $_SERVER['REQUEST_METHOD']='POST';
        $_SESSION = ['usuari'=>'serialized-user',
            'csrf_validar_descomptes'=>'valid', 'validar_docent_novell_requests'=>[]];
        $_POST=['idInsc'=>'77','verificat'=>$decision,'csrfToken'=>$csrf,'requestId'=>$reqId];
        http_response_code(200);
        ob_start();
        include $target;
        return [http_response_code(), (string) ob_get_clean(), $_SESSION];
    };
    $GLOBALS['uc111_state']=0;
    foreach (['uc111_bootstraps','uc111_origin_checks','uc111_web_close','uc111_writes','uc111_reads','uc111_preclaims','uc111_projections'] as $key) $GLOBALS[$key]=0;
    $GLOBALS['uc111_can_edit']=true;
    $GLOBALS['uc111_uncertain_projection']=false;
    [$status,$body,$session] = $request('req-valid');
    $check($status===200 && str_contains($body,'registrat correctament'), 'approved outcome after both phases');
    $check($GLOBALS['uc111_writes']===1 && $GLOBALS['uc111_web_close']===1 && $GLOBALS['uc111_preclaims']===1
        && $GLOBALS['uc111_projections']===1, 'one WEB write before durable outbox');
    $check(isset($session['validar_docent_novell_requests']['req-valid']), 'memo saved only on success');
    $check(is_string($session['usuari']) && !isset($session['intranet']),
        'does not rely on legacy serialized intranet session');

    // Real user/role object returned by the bootstrap is required, not a serialized session string.
    $GLOBALS['uc111_can_edit']=false;
    [$status,$body,$session]=$request('req-denied');
    $check($status===403 && str_contains($body,'Error:'), 'unauthorized secretary denied');
    $check($GLOBALS['uc111_writes']===1 && $GLOBALS['uc111_preclaims']===1, 'no write or SIF request after denied auth');
    $GLOBALS['uc111_can_edit']=true;
    [$status,$body,$session]=$request('req-csrf','1','wrong');
    $check($status===403 && $GLOBALS['uc111_preclaims']===1, 'CSRF before SIF journal');

    // Simulate an uncertain SIF reply after WEB commit; retry with same ID must
    // not write WEB again or manufacture success without a fresh SIF checkpoint.
    $GLOBALS['uc111_state']=0;
    $GLOBALS['uc111_uncertain_projection']=true;
    [$status,$body,$session]=$request('req-uncertain');
    $check($status===503 && str_contains($body,'Error:'), 'uncertain SIF outcome not reported as success');
    $check(!isset($session['validar_docent_novell_requests']['req-uncertain']), 'no memo on uncertain outcome');
    $firstWrites=$GLOBALS['uc111_writes'];
    $GLOBALS['uc111_uncertain_projection']=false;
    [$status,$body,$session]=$request('req-uncertain');
    $check($status===200 && str_contains($body,'ja constava aplicada'), 'same request recovers by rechecking SIF');
    $check($GLOBALS['uc111_writes']===$firstWrites, 'recovery does not repeat WEB decision write');
    $check(isset($session['validar_docent_novell_requests']['req-uncertain']), 'memo stored after recovered completion');

    // The rejection branch uses WEB VALIDAT=2 and must not be reinterpreted
    // as approval; a contrary next request is refused before SIF preclaim.
    $GLOBALS['uc111_state']=0;
    [$status,$body,$session]=$request('req-reject','0');
    $check($status===200 && $GLOBALS['uc111_state']===2, 'valid rejection committed with legacy status 2');
    $check(isset($session['validar_docent_novell_requests']['req-reject']), 'rejection memo only after SIF checkpoint');
    $writesAfterRejection=$GLOBALS['uc111_writes'];
    $preclaimsAfterRejection=$GLOBALS['uc111_preclaims'];
    [$status,$body,$session]=$request('req-opposite','1');
    $check($status===409 && str_contains($body,'Error:'), 'opposite decision refused');
    $check($GLOBALS['uc111_writes']===$writesAfterRejection
        && $GLOBALS['uc111_preclaims']===$preclaimsAfterRejection,
        'opposite request never rewrites WEB or makes PAY preclaim');

    // Reject malformed browser values instead of coercing arrays to strings
    // or allowing control characters to reuse a valid durable request ID.
    [$status,$body,$session]=$request('req-malformed',['1']);
    $check($status===422 && $GLOBALS['uc111_preclaims']===$preclaimsAfterRejection,
        'array validation decision rejected before SIF');
    [$status,$body,$session]=$request("req-control\n",'1');
    $check($status===422 && $GLOBALS['uc111_preclaims']===$preclaimsAfterRejection,
        'noncanonical request ID rejected before SIF');
} finally {
    foreach ($original as $name=>$value) {
        if ($value===false) putenv($name); else putenv($name.'='.$value);
    }
    foreach (array_keys($stubs) as $name) @unlink($app.'/'.$name);
    foreach (['NoviceSecretaryRuntimeGate.php','NoviceSecretaryCutoverGuard.php',
        'NoviceValidationRequestMemo.php','SifAuthenticatedActor.php'] as $name) @unlink($app.'/'.$name);
    @unlink($inc.'/comprovarSessio.php');
    @unlink($ajax.'/sendMsgValidatProfessorNovell.php');
    @rmdir($ajax); @rmdir(dirname($ajax)); @rmdir($inc); @rmdir($app); @rmdir($fixture);
}
echo "UC111 secretary HTTP two-phase fake integrations: {$passed} PASS / 0 FAIL; no DB/SMTP.\n";
