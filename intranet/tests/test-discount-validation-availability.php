<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

/** Actual availability and runtime gate classes; synthetic process flags only. */
$source=dirname(__DIR__).'/app';
$fixture=sys_get_temp_dir().'/discount-availability-'.bin2hex(random_bytes(8));
$checks=0;
$check=static function(bool $condition,string $label)use(&$checks):void {
    if(!$condition)throw new RuntimeException('FAIL '.$label);
    ++$checks;
};
$keys=['SIF_ENV','SIF_NOVICE_SECRETARY_DECISION_ENABLED','SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED',
    'SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED','SIF_UC019_SECRETARIA_DEV_ENABLED',
    'SIF_UC116_SECRETARY_DEV_ENABLED','SIF_UC020B_SECRETARIA_DEV_ENABLED',
    'SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED'];
$saved=[];foreach($keys as $key)$saved[$key]=getenv($key);
$configure=static function(array $overrides=[]):void {
    foreach(array_replace([
        'SIF_ENV'=>'development','SIF_NOVICE_SECRETARY_DECISION_ENABLED'=>'1',
        'SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED'=>'1','SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED'=>'0',
        'SIF_UC019_SECRETARIA_DEV_ENABLED'=>'1','SIF_UC116_SECRETARY_DEV_ENABLED'=>'1',
        'SIF_UC020B_SECRETARIA_DEV_ENABLED'=>'1','SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED'=>'1',
    ],$overrides)as$key=>$value)putenv($key.'='.$value);
};
try {
    mkdir($fixture,0700);
    foreach(['DiscountValidationAvailability.php','NoviceSecretaryRuntimeGate.php',
        'UC019SecretaryAccess.php','UC116SecretaryAccess.php','UC020bSecretaryEvidenceGate.php']as$name) {
        if(!copy($source.'/'.$name,$fixture.'/'.$name))throw new RuntimeException('Missing production source '.$name);
    }
    // No real private file is opened by this pure matrix. The companion real
    // bootstrap suite exercises the actual loader and canonical apartats ACL.
    file_put_contents($fixture.'/IntranetRuntimeEnvironment.php',
        '<?php final class IntranetRuntimeEnvironment { public static function load():void {} }');
    require $fixture.'/DiscountValidationAvailability.php';

    foreach([false,true]as$write)foreach([false,true]as$lookup)
    foreach([false,true]as$review)foreach([false,true]as$projection) {
        $configure(['SIF_UC116_SECRETARY_DEV_ENABLED'=>$lookup?'1':'0',
            'SIF_UC020B_SECRETARIA_DEV_ENABLED'=>$review?'1':'0',
            'SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED'=>$projection?'1':'0']);
        $result=DiscountValidationAvailability::fromEnvironment($write);
        $canRead=$lookup&&$review;$canDecide=$write&&$canRead&&$projection;
        $reason=!$write?'READ_ONLY':(!$lookup?'DOCUMENTARY_LOOKUP_DISABLED'
            :(!$review?'DOCUMENTARY_REVIEW_DISABLED':(!$projection?'DOCUMENTARY_PROJECTION_DISABLED':null)));
        $label='WRITE/lookup/review/projection '.implode('/',array_map('intval',[$write,$lookup,$review,$projection]));
        $check($result['can_write']===$write && $result['documentary_read']===$canRead
            && $result['documentary_write']===$canDecide && $result['can_decide_documentary']===$canDecide,
            $label.' keeps document read independent of decision/projection');
        $check($result['decision_unavailable_reasons']['DOCUMENTARY']===$reason
            && $result['documentary_read_unavailable_reason']===(!$lookup?'DOCUMENTARY_LOOKUP_DISABLED'
                :(!$review?'DOCUMENTARY_REVIEW_DISABLED':null)),
            $label.' has exact public configuration/permission reasons');
        $capabilities=DiscountValidationAvailability::queueCapabilities($result);
        $check($capabilities['DOCUMENTARY']===$canDecide && $capabilities['CAN_WRITE']===$write
            && $capabilities['REASONS']['DOCUMENTARY']===$reason,
            $label.' uses the same capabilities for page and queue presenter');
    }

    foreach([
        ['development','1','1','0',true,null],
        ['development','0','1','0',false,'NOVICE_DECISION_DISABLED'],
        ['development','1','0','0',false,'NOVICE_CUTOVER_PENDING'],
        ['test','1','1','0',true,null],
        ['preproduction','1','1','0',true,null],
        ['production','1','1','0',false,'NOVICE_PRODUCTION_DISABLED'],
        ['production','1','1','1',true,null],
        ['','1','1','1',false,'ENVIRONMENT_UNAVAILABLE'],
        ['unexpected','1','1','1',false,'ENVIRONMENT_UNAVAILABLE'],
    ]as[$environment,$decision,$qualified,$production,$enabled,$reason])foreach([false,true]as$write) {
        $configure(['SIF_ENV'=>$environment,'SIF_NOVICE_SECRETARY_DECISION_ENABLED'=>$decision,
            'SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED'=>$qualified,
            'SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED'=>$production]);
        $result=DiscountValidationAvailability::fromEnvironment($write);
        $check($result['novice_read']===$enabled && $result['can_decide_novice']===($write&&$enabled)
            && $result['novice_read_unavailable_reason']===$reason
            && $result['decision_unavailable_reasons']['NOVICE']===($write?$reason:'READ_ONLY'),
            'qualification READ follows actual UC111 gate; WRITE separate in '.$environment);
        $check($environment==='development' || (!$result['documentary_read']&&!$result['can_decide_usoc']
            && $result['documentary_read_unavailable_reason']==='ENVIRONMENT_UNAVAILABLE'),
            'UC111 environment allowance does not activate DEV-only documentary/USOC routes');
    }

    $configure(['SIF_UC019_SECRETARIA_DEV_ENABLED'=>'0']);
    $result=DiscountValidationAvailability::fromEnvironment(true);
    $check(!$result['can_decide_usoc'] && $result['decision_unavailable_reasons']['USOC']==='USOC_DISABLED'
        && $result['can_decide_novice'] && $result['can_decide_documentary'],
        'USOC disabled does not disable independent documentary and novice circuits');

    // Refresh within the same request/test process cannot reuse stale HTML or
    // a memoized flag result. No helper writes/activates a configuration flag.
    $configure(['SIF_UC116_SECRETARY_DEV_ENABLED'=>'0']);
    $before=DiscountValidationAvailability::fromEnvironment(true);
    $check(getenv('SIF_UC116_SECRETARY_DEV_ENABLED')==='0','availability never activates a disabled gate');
    $configure();$enabled=DiscountValidationAvailability::fromEnvironment(true);
    $revoked=DiscountValidationAvailability::fromEnvironment(false);
    $check(!$before['documentary_read'] && $enabled['documentary_write']
        && $revoked['documentary_read'] && !$revoked['documentary_write'],
        'fresh snapshots reflect gate enablement and a subsequently revoked WRITE');
    foreach($keys as$key){
        $configure([$key=>'true']);$result=DiscountValidationAvailability::fromEnvironment(true);
        if($key==='SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED')continue;
        $field=match($key) {
            'SIF_UC019_SECRETARIA_DEV_ENABLED'=>'can_decide_usoc',
            'SIF_NOVICE_SECRETARY_DECISION_ENABLED','SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED'=>'can_decide_novice',
            default=>'can_decide_documentary',
        };
        $check($result[$field]===false,'ambiguous flag never becomes enabled: '.$key);
    }
    $configure();$result=DiscountValidationAvailability::fromEnvironment(true);
    $check(array_keys($result)===['can_write','novice_read','documentary_read','documentary_write',
        'can_decide_novice','can_decide_usoc','can_decide_documentary','decision_unavailable_reasons',
        'novice_read_unavailable_reason','documentary_read_unavailable_reason'],
        'public snapshot contains only bounded capabilities and reason codes');
    echo "Discount validation availability: {$checks} checks PASS; no DB or remote health assertion\n";
} finally {
    foreach($saved as$key=>$value)putenv($value===false?$key:$key.'='.$value);
    if(is_dir($fixture)){
        foreach(array_diff(scandir($fixture),['.','..'])as$name)unlink($fixture.'/'.$name);
        rmdir($fixture);
    }
}
