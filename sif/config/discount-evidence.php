<?php
declare(strict_types=1);

// A require shares its caller's scope. Keep policy iteration local so it cannot
// overwrite the requested HTTP action or authenticated roles in manage.php.
// The optional independently verified Intranet ACL is the only caller input.
return (static function (mixed $intranetDiscountAuthorization): array {
    // Trusted private host configuration. No implicit roles or case grants.
    $roles=isset($intranetDiscountAuthorization)
        && $intranetDiscountAuthorization instanceof \Prisma\Sif\Service\DiscountSectionIntranetAcl
        ? $intranetDiscountAuthorization->evidenceRolesByAction()
        : json_decode(getenv('SIF_UC116_ROLES_BY_ACTION_JSON')?:'{}',true,16,JSON_THROW_ON_ERROR);
    if(!is_array($roles))throw new RuntimeException('UC116 role configuration is invalid.');
    foreach($roles as $action=>$list) {
        if(!in_array($action,['READ_EVIDENCE','DECIDE_DISCOUNT','SUBMIT_EVIDENCE','PURGE_EVIDENCE'],true)||!is_array($list))
            throw new RuntimeException('UC116 role configuration is invalid.');
        foreach($list as $role)if(!is_string($role)||!preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role))
            throw new RuntimeException('UC116 role configuration is invalid.');
    }
    return [
        'private_root'=>(string)(getenv('SIF_UC116_PRIVATE_ROOT')?:''),
        'document_root'=>(string)(getenv('SIF_HTTP_DOCUMENT_ROOT')?:($_SERVER['DOCUMENT_ROOT']??'')),
        'max_bytes'=>2097152,
        'mime_types'=>['application/pdf','image/jpeg','image/png'],
        'discount_types'=>['5','6','7','8'],
        'retention_code'=>'UC116_3M_FROM_MANUAL_RESOLUTION_V1',
        'roles_by_action'=>$roles,
        'purge_actor'=>(string)(getenv('SIF_UC116_PURGE_ACTOR')?:''),
        'purge_roles'=>array_values(array_filter(explode(',',getenv('SIF_UC116_PURGE_ROLES')?:''))),
    ];
})($intranetDiscountAuthorization ?? null);
