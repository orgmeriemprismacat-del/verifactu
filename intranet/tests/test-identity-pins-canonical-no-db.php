<?php
declare(strict_types=1);
/** Identity pins must bind to actual private implementation, not FTP wrappers. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root=dirname(__DIR__).'/app';
require $root.'/IntranetIdentityEnvironment.php';
$blob=static function(string $path): string {
    $data=file_get_contents($path);
    return sha1('blob '.strlen($data)."\0".$data);
};
foreach (['preproduction','production'] as $mode) {
    $pre=$mode==='preproduction';
    $pins=[
        'SIF_ENV'=>$mode,'SIF_INTRANET_PREPARED_IDENTITY_ENABLED'=>'1',
        'SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256'=>IntranetIdentityEnvironment::sourceDigest(),
        'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB'=>$blob($root.'/inc/comprovarSessio.php'),
        'SIF_UC001_APPROVED_READ_CONTEXT_BLOB'=>$blob($root.'/LegacyInvoiceReadContext.php'),
        'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'=>$blob($root.'/SifInvoiceReadContext.php'),
        'SIF_LEGACY_DB_DSN'=>'mysql:host=fixture.invalid;dbname='.($pre?'web_pre':'gestio'),
        'SIF_LEGACY_INTRANET_DB_DSN'=>'mysql:host=fixture.invalid;dbname='.($pre?'intra_pre':'intranet_prisma'),
        'SIF_LEGACY_DB_USER'=>'fixture_web','SIF_LEGACY_DB_PASSWORD'=>'fixture_web_key',
        'SIF_LEGACY_INTRANET_DB_USER'=>'fixture_intra','SIF_LEGACY_INTRANET_DB_PASSWORD'=>'fixture_intra_key',
    ];
    foreach ($pins as $key=>$value) putenv($key.'='.$value);
    IntranetIdentityEnvironment::assertPrepared();
    foreach (['SIF_UC001_APPROVED_READ_CONTEXT_BLOB','SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'] as $key) {
        putenv($key.'='.str_repeat('0',40));
        try {
            IntranetIdentityEnvironment::assertPrepared();
            throw new LogicException('Stale pin accepted');
        } catch (RuntimeException $error) {
            if ($error->getCode()!==503) throw $error;
        }
        putenv($key.'='.$pins[$key]);
    }
    putenv('SIF_INTRANET_PREPARED_IDENTITY_ENABLED=0');
    try {
        IntranetIdentityEnvironment::assertPrepared();
        throw new LogicException('Disabled gate accepted');
    } catch (RuntimeException $error) {
        if ($error->getCode()!==503) throw $error;
    }
}
echo "PASS canonical PRE/PROD identity pins: 8 checks (fixture only, no connections)\n";
