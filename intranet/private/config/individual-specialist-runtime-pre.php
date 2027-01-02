<?php
declare(strict_types=1);

// Native co-located UC006 PRE adapter. Explicitly pinned by the existing
// INTRA_INDIVIDUAL_SPECIALIST_FACTORY_SHA256 contract. No public route, new
// database account, credentials in code, flag changes or synthetic proof.
// PAY's private runtime must ALREADY be accessible to this authorized owner.
// Do not broaden hosting file permissions to make this adapter work.
return static function(Usuari $user,PDO $web):IndividualSpecialistCancellationExecutor {
    if (getenv('SIF_ENV')!=='preproduction'||!EnrollmentCancellationRuntime::transitionalEnabled()
        ||getenv('SIF_AEAT_ENABLED')!=='0'||getenv('SIF_FISCAL_QR_ENABLED')!=='0')
        throw new RuntimeException('Individual specialist PRE gate unavailable',503);
    $root=rtrim((string)getenv('INTRA_COURSE_STATUS_SIF_ROOT'),'/');
    $documentRoot=realpath($_SERVER['DOCUMENT_ROOT']??'');
    if ($root===''||realpath($root)!==$root||$documentRoot===false||$documentRoot===''
        ||$root===$documentRoot||str_starts_with($root,rtrim($documentRoot,'/').'/'))
        throw new RuntimeException('Individual specialist PAY runtime unavailable',503);
    $autoload=$root.'/src/autoload.php';
    $boundary=$root.'/config/SifDatabaseCredentialBoundary.php';
    $secrets=$root.'/private/config/runtime-secrets.ini';
    foreach ([$autoload,$boundary,$secrets] as $path) {
        if (realpath($path)!==$path||!is_file($path)||is_link($path)||!is_readable($path)
            ||(fileperms($path)&0022)!==0)
            throw new RuntimeException('Individual specialist PAY private dependency unavailable',503);
    }
    // Read only the existing private bundle, never load PAY's INI into the
    // INTRA process environment or copy its secrets into another file.
    $values=parse_ini_file($secrets,false,INI_SCANNER_RAW);
    if (!is_array($values)) throw new RuntimeException('Individual specialist PAY bundle unavailable',503);
    foreach (['SIF_ENV'=>'preproduction','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
        'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PRE_ENABLED'=>'1',
        'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED'=>'1',
        'SIF_PENDING_REFUNDS_DEV'=>'1','SIF_PENDING_REFUNDS_WRITE_DEV'=>'1',
        'SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV'=>'1'] as $name=>$value) {
        if (($values[$name]??null)!==$value||getenv($name)!==$value)
            throw new RuntimeException('Individual specialist PAY/INTRA gates differ',503);
    }
    $bundle=['dsn'=>$values['SIF_DB_DSN']??null,'user'=>$values['SIF_DB_USER']??null,
        'password'=>$values['SIF_DB_PASSWORD']??null];
    unset($values);
    require_once $autoload;
    require_once $boundary;
    $config=['env'=>'preproduction','db'=>$bundle];
    if (SifDatabaseCredentialBoundary::configuredDatabase($config,'db')!=='sif_pre'
        || !is_string($bundle['user']) || trim($bundle['user'])===''
        || !is_string($bundle['password']) || $bundle['password']===''
        || $bundle['user']===getenv('SIF_ENROLLMENT_CANCELLATION_WEB_USER')
        || $bundle['password']===getenv('SIF_ENROLLMENT_CANCELLATION_WEB_PASSWORD'))
        throw new RuntimeException('Invalid PRE specialist connection',503);
    $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
    unset($bundle,$config);
    \Prisma\Sif\Service\Cur010ProjectionScope::pair($sif,$web,true);
    // The executor rechecks FAC044's real, current independent writer
    // qualification and each receipt owner under all native family locks.
    return new IndividualSpecialistCancellationExecutor($sif,$web,$user);
};
