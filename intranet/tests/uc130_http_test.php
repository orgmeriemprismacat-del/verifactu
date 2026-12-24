<?php
declare(strict_types=1);

// Actual HTTP bootstrap/controller, with synthetic sessions and DB role rows.
// No operational runtime, network, MySQL, payment or hosting is accessed.
ob_start();
$root = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/uc130-http-' . bin2hex(random_bytes(6));
mkdir($temporary . '/uc130', 0700, true);
mkdir($temporary . '/inc', 0700, true);
foreach (['HttpBootstrap.php','HttpController.php','Domain.php'] as $file) copy($root . '/uc130/' . $file, $temporary . '/uc130/' . $file);
copy($root . '/IntranetMutationCsrf.php', $temporary . '/IntranetMutationCsrf.php');
file_put_contents($temporary . '/inc/comprovarSessio.php', <<<'PHP'
<?php
if (!class_exists('Text')) {
    final class Text { public function __construct(private string $value) {} public function get(): string { return $this->value; } }
    final class Usuari {
        public function __construct(private array $roles) {}
        public function getUsuari(): Text { return new Text('authenticated-staff'); }
        public function getRols(): array { return $this->roles; }
    }
    final class ConnexioIntranet {
        public function connectarBD(): void { ++$GLOBALS['uc130_db_reads']; }
        public function desconectarBD(): void {}
        public function prepare(string $sql): object {
            $assignment=$sql==='SELECT ROLS FROM usuaris WHERE USUARI = ? LIMIT 2';
            if (!$assignment&&!str_starts_with($sql, 'SELECT ID, ROL FROM rols WHERE ID IN (')) throw new RuntimeException('Unexpected authorization SQL');
            return new class($assignment) {
                private array $rows;
                private array $bound=[];
                public function __construct(bool $assignment) { $this->rows = $assignment
                    ? [['ROLS'=>$GLOBALS['uc130_live_assignment']??implode('|',$GLOBALS['uc130_session_role_ids'])]]
                    : $GLOBALS['uc130_live_role_rows']; }
                public function bind_param(string $types, &...$ids): bool { return true; }
                public function execute(): bool { return true; }
                public function bind_result(&...$values): bool { foreach($values as &$value)$this->bound[]=&$value; return true; }
                public function fetch(): ?bool {
                    if (!$this->rows) return null;
                    $row = array_values(array_shift($this->rows)); foreach($row as $i=>$value)$this->bound[$i]=$value; return true;
                }
            };
        }
    }
}
$configOk = $GLOBALS['uc130_session_valid'];
$_SESSION['usuari'] = serialize(new Usuari($GLOBALS['uc130_session_role_ids']));
PHP);

$passed = 0;
$assert = static function (bool $condition, string $name) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $name);
    ++$passed;
};
$deny = static function (callable $action, int $status, string $name) use ($assert): void {
    try { $action(); }
    catch (Throwable $error) { $assert($error->getCode() === $status, $name . ': ' . $error->getMessage()); return; }
    throw new RuntimeException('FAIL (accepted): ' . $name);
};

try {
    require_once $temporary . '/uc130/HttpBootstrap.php';
    require_once $temporary . '/uc130/HttpController.php';
    session_start();
    $GLOBALS['uc130_db_reads'] = 0;
    $GLOBALS['uc130_session_valid'] = true;
    $GLOBALS['uc130_session_role_ids'] = ['73'];
    $GLOBALS['uc130_live_role_rows'] = [['ID'=>'73','ROL'=>'Secretaria']];
    $resetIdentity = static function (): void { (new ReflectionProperty(Uc130HttpBootstrap::class, 'identity'))->setValue(null, null); };
    $id = Uc130HttpBootstrap::authenticate();
    $assert($id['actor'] === 'authenticated-staff' && $id['authorized'] === true, 'identity comes from revalidated session');
    $assert($GLOBALS['uc130_db_reads'] === 1, 'role names resolved through real bootstrap query');
    $resetIdentity();$GLOBALS['uc130_live_assignment']='918';
    $deny(static fn()=>Uc130HttpBootstrap::authenticate(),403,'revoked current assignment overrides stale Secretaria session roles');
    unset($GLOBALS['uc130_live_assignment']);
    $resetIdentity(); $GLOBALS['uc130_session_valid'] = false;
    $deny(static fn() => Uc130HttpBootstrap::authenticate(),401,'invalid session denied');
    $resetIdentity(); $GLOBALS['uc130_session_valid'] = true;
    $GLOBALS['uc130_live_role_rows'] = [['ID'=>'73','ROL'=>'Facturació']];
    $deny(static fn() => Uc130HttpBootstrap::authenticate(),403,'live role change revokes cached role identity');
    $resetIdentity(); $GLOBALS['uc130_session_role_ids'] = ['918'];
    $GLOBALS['uc130_live_role_rows'] = [['ID'=>'918','ROL'=>'Gestió']];
    $assert(Uc130HttpBootstrap::authenticate()['authorized'] === true,'Gestió resolved without fixed numeric ID');
    $deny(static fn() => Uc130HttpBootstrap::authorizeResolvedRoles([['ID'=>'73','ROL'=>'Secretaria']], ['918']),403,'unassigned role row cannot grant authorization');
    $deny(static fn() => Uc130HttpBootstrap::authorizeResolvedRoles([['ID'=>'918','ROL'=>'Administrator']], ['918']),403,'unapproved role cannot grant commercial editing');
    $deny(static fn() => Uc130HttpBootstrap::authorizeResolvedRoles([], ['918']),403,'missing role lookup fails closed');

    putenv('INTRANET_ALLOWED_ORIGINS=https://intranet-dev.prisma.cat');
    $token = IntranetMutationCsrf::token('uc130commercial');
    $server = ['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://intranet-dev.prisma.cat','HTTP_SEC_FETCH_SITE'=>'same-origin','HTTP_X_CSRF_TOKEN'=>$token];
    Uc130HttpBootstrap::assertPostRequest($server); $assert(true,'same-origin scoped CSRF accepted');
    $deny(static fn() => Uc130HttpBootstrap::assertPostRequest(array_replace($server,['REQUEST_METHOD'=>'GET'])),405,'mutating GET denied before CSRF');
    $deny(static fn() => Uc130HttpBootstrap::assertPostRequest(array_replace($server,['HTTP_ORIGIN'=>'https://evil.invalid'])),403,'foreign origin denied with valid token');
    $deny(static fn() => Uc130HttpBootstrap::assertPostRequest(array_replace($server,['HTTP_ORIGIN'=>'','HTTP_HOST'=>'intranet-dev.prisma.cat'])),403,'Host is not an origin proof');
    $deny(static fn() => Uc130HttpBootstrap::assertPostRequest(array_replace($server,['HTTP_SEC_FETCH_SITE'=>'cross-site'])),403,'cross-site fetch denied');
    $deny(static fn() => Uc130HttpBootstrap::assertPostRequest(array_replace($server,['HTTP_X_CSRF_TOKEN'=>str_repeat('0',64)])),403,'forged token denied');
    $otherToken = IntranetMutationCsrf::token('othercommand');
    $deny(static fn() => Uc130HttpBootstrap::assertPostRequest(array_replace($server,['HTTP_X_CSRF_TOKEN'=>$otherToken])),403,'different purpose token denied');
    $_SESSION['_sif_intranet_mutation_csrf']['uc130commercial']['created_at'] = time()-7201;
    $deny(static fn() => Uc130HttpBootstrap::assertPostRequest($server),403,'expired CSRF denied');
    putenv('PRISMA_UC130_ENABLED=0');
    $deny(static fn() => Uc130HttpBootstrap::runtime($id),503,'production runtime remains disabled without activation');
    foreach (['https://evil.invalid/path','//evil.invalid/path','/\\evil.invalid','/path#fragment',"/path\nheader"] as $url) {
        $assert(Uc130HttpBootstrap::localNavigation($url) === null, 'unsafe UC107 navigation rejected');
    }
    $assert(Uc130HttpBootstrap::localNavigation('/alumnes/inscripcio/?company=9') === '/alumnes/inscripcio/?company=9','owner local navigation preserved');

    $service = new class {
        public array $calls=[];
        public function search(string $actor,string $query,?string $cursor): array { $this->calls[]=['search',$actor,$query,$cursor]; return ['groups'=>[],'next_cursor'=>null]; }
        public function detail(string $actor,string $id): array { $this->calls[]=['detail',$actor,$id]; return ['group'=>['company_reference'=>'9','commercial_version'=>1,'members'=>[['id_insc'=>18],['id_insc'=>19]]]]; }
        public function stage(string $actor,array $body): array { $this->calls[]=['stage',$actor,$body]; return ['staged'=>true]; }
    };
    $sources = new class {
        public array $calls=[];
        public function companies(string $actor,string $query): array { $this->calls[]=['companies',$actor,$query]; return []; }
        public function enrollments(string $actor,string $company,string $query): array { $this->calls[]=['enrollments',$actor,$company,$query]; return []; }
        public function paymentContext(string $actor,string $company,array $ids,array $snapshot=[]): array { $this->calls[]=['payment',$actor,$company,$ids,$snapshot]; return ['links'=>[]]; }
    };
    $controller = new Uc130HttpController($service,$sources);
    $identity = ['actor'=>'authenticated-staff','authorized'=>true];
    $deny(static fn() => $controller->dispatch('DELETE',[],null,[]),405,'unsupported HTTP method rejected');
    $deny(static fn() => $controller->dispatch('GET',[],null,[]),401,'controller requires server authenticated identity');
    $controller->dispatch('GET',['action'=>'search','query'=>'company','cursor'=>'next'],null,$identity);
    $assert($service->calls[0] === ['search','authenticated-staff','company','next'],'read dispatch actor from server identity');
    $controller->dispatch('GET',['action'=>'enrollments','group_id'=>'group-1','company_reference'=>'forged-company'],null,$identity);
    $assert(end($sources->calls) === ['enrollments','authenticated-staff','9',''],'group enrollment search uses authorized detail company');
    $controller->dispatch('GET',['action'=>'payment','group_id'=>'group-1'],null,$identity);
    $paymentCall = end($sources->calls);
    $assert(array_slice($paymentCall,0,4) === ['payment','authenticated-staff','9',[18,19]],'payment scope resolved from effective members');
    $assert($paymentCall[4]['commercial_version'] === 1 && count($paymentCall[4]['lines']) === 2,'payment owner receives confirmed commercial snapshot only');
    $aux=new class { public function __call(string $method,array $args):array { return ['method'=>$method,'arguments'=>$args]; } };
    $continued=new Uc130HttpController($service,$sources,$aux,$aux);
    $registered=$continued->dispatch('POST',[],['action'=>'association_register','group_id'=>'group-1','enrollment_id'=>18,'request_id'=>'new-academic'],$identity);
    $assert($registered['method']==='register'&&$registered['arguments'][0]==='authenticated-staff','UC107 registration uses server actor');
    $listed=$continued->dispatch('GET',['action'=>'associations','group_id'=>'group-1'],null,$identity);
    $assert($listed['method']==='pending'&&$listed['arguments']===['authenticated-staff','group-1'],'association list stays group scoped');
    $prepared=$continued->dispatch('POST',[],['action'=>'payment_prepare','group_id'=>'group-1','group_version'=>1,'enrollment_ids'=>[18],'request_id'=>'prepare-1'],$identity);
    $assert($prepared['method']==='prepare'&&$prepared['arguments']===['authenticated-staff','group-1',[18],[],'prepare-1',1],
        'handoff passes exact expected version and requires server-resolved receiver');
    $deny(static fn()=>$continued->dispatch('POST',[],['action'=>'payment_prepare','group_id'=>'group-1','group_version'=>'1','enrollment_ids'=>[18],'request_id'=>'prepare-1'],$identity),422,'handoff version cannot be coerced');
    $deny(static fn()=>$continued->dispatch('POST',[],['action'=>'payment_prepare','recipient_bindings'=>['forged']],$identity),422,'browser fiscal recipient proof rejected');
    $recover=$continued->dispatch('GET',['action'=>'continuation_journal','group_id'=>'group-1','request_id'=>'prepare-1','original_action'=>'payment_prepare'],null,$identity);
    $assert($recover['method']==='requestStatus'&&$recover['arguments']===['authenticated-staff','group-1','prepare-1','payment_prepare'],'handoff recovery uses its operation-bound durable journal');
    $recover=$continued->dispatch('GET',['action'=>'continuation_journal','group_id'=>'group-1','request_id'=>'resume-1','original_action'=>'association_resume'],null,$identity);
    $assert($recover['method']==='journal'&&$recover['arguments'][3]==='association_resume','UC107 recovery preserves original operation');
    $deny(static fn()=>$continued->dispatch('GET',['action'=>'continuation_journal','group_id'=>'group-1','request_id'=>'x','original_action'=>'confirm'],null,$identity),422,'auxiliary journal cannot masquerade as commercial confirmation');
    $deny(static fn()=>$controller->dispatch('GET',['action'=>'associations','group_id'=>'group-1'],null,$identity),503,'missing auxiliary service fails closed');
    $economic=new Uc130HttpController($service,$sources,$aux,$aux,$aux);
    $consentBody=['action'=>'payment_consent','group_id'=>'group-1','group_version'=>1,'request_id'=>'consent-1',
        'enrollment_ids'=>[18],'billing'=>['name'=>'Fiscal declaration'],'payer'=>['name'=>'Declared payer'],'consent_confirmed'=>true];
    $consent=$economic->dispatch('POST',[],$consentBody,$identity);
    $assert($consent['method']==='confirmConsent'&&$consent['arguments']===['authenticated-staff',$consentBody],
        'explicit fiscal declaration reaches owner bridge with authenticated principal');
    $consumeBody=['action'=>'payment_consume','group_id'=>'group-1','group_version'=>1,'request_id'=>'checkout-1','handoff_id'=>'handoff-1','requested_cents'=>[18=>101]];
    $consumed=$economic->dispatch('POST',[],$consumeBody,$identity);
    $assert($consumed['method']==='consume'&&$consumed['arguments']===['authenticated-staff',$consumeBody],
        'fraction proposal uses the economic owner bridge, never commercial confirmation');
    $state=$economic->dispatch('GET',['action'=>'payment_checkout','group_id'=>'group-1'],null,$identity);
    $assert($state['method']==='status'&&$state['arguments']===['authenticated-staff','group-1'],'economic status remains group scoped');
    $assert($controller->dispatch('GET',['action'=>'payment_checkout','group_id'=>'group-1'],null,$identity)===['enabled'=>false,'handoffs'=>[]],
        'unconfigured owner presents no payment launch capability');
    foreach(['payment_consent','payment_consume'] as $action) {
        $recover=$economic->dispatch('GET',['action'=>'continuation_journal','group_id'=>'group-1','request_id'=>'checkout-1','original_action'=>$action],null,$identity);
        $assert($recover['method']==='requestStatus'&&$recover['arguments']===['authenticated-staff','group-1','checkout-1',$action],
            'economic journal is bound to authenticated actor and operation '.$action);
        $deny(static fn()=>$controller->dispatch('POST',[],['action'=>$action,'group_id'=>'group-1'],$identity),503,'missing owner cannot accept '.$action);
        $deny(static fn()=>$economic->dispatch('GET',['action'=>$action,'group_id'=>'group-1'],null,$identity),422,'GET cannot dispatch '.$action);
    }
    $before = count($service->calls);
    foreach (['actor','authorized','roles','editor','source_hash','lines','current_cents','can_edit'] as $key) {
        $deny(static fn() => $controller->dispatch('POST',[],['action'=>'stage',$key=>'forged'],$identity),422,'browser server-owned field rejected: '.$key);
    }
    $assert(count($service->calls) === $before,'forged authoritative fields never reach service');
    $deny(static fn() => $controller->dispatch('GET',['action'=>['detail']],null,$identity),422,'array action rejected');
    $deny(static fn() => $controller->dispatch('GET',['action'=>'detail','group_id'=>['private-id']],null,$identity),422,'array group identifier rejected');
    $deny(static fn() => $controller->dispatch('GET',['action'=>'search','query'=>str_repeat('x',201)],null,$identity),422,'unbounded search rejected');
    $deny(static fn() => $controller->dispatch('GET',['action'=>'confirm'],null,$identity),422,'GET cannot route confirmation');
    $controller->dispatch('POST',[],['action'=>'stage','enrollment_ids'=>[18]],$identity);
    $assert(end($service->calls)[1] === 'authenticated-staff','mutation principal cannot be supplied by browser');

    $endpoint = $root . '/app/ajax/uc130/groups.php';
    $program = '$_SERVER["REQUEST_METHOD"]="DELETE"; include ' . var_export($endpoint,true) . '; echo "\\nHTTP=".http_response_code();';
    $output = shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($program));
    $assert(is_string($output) && str_contains($output,'UC130_METHOD') && str_contains($output,'HTTP=405'),'actual endpoint rejects method before session/runtime');
    echo "UC130 HTTP/auth: {$passed} PASS, 0 FAIL (actual classes; session/DB fixtures, no operational runtime)\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    foreach (['uc130/HttpBootstrap.php','uc130/HttpController.php','uc130/Domain.php','IntranetMutationCsrf.php','inc/comprovarSessio.php'] as $file) unlink($temporary . '/' . $file);
    rmdir($temporary . '/uc130'); rmdir($temporary . '/inc'); rmdir($temporary);
    ob_end_flush();
}
