<?php
declare(strict_types=1);
// CLI, read-only; no SIF flags are changed. Credentials via private process env.
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__).'/config/TransitionalDedicatedWebWriter.php';
use Prisma\Sif\Database\TransitionalWebGrantBoundary;
try {
    $env=getenv('SIF_ENV');
    $schema=match($env){
        'development'=>['web'=>'web_dev','intranet'=>'intra_dev'],
        'preproduction'=>['web'=>'web_pre','intranet'=>'intra_pre'],
        'production'=>['web'=>'runtime','intranet'=>'intranet_prisma'],
        default=>throw new RuntimeException('Invalid environment')
    };
    if($argc!==3||!isset($schema[$argv[1]]))throw new RuntimeException('Usage: kind profile');
    $kind=$argv[1];$profile=$argv[2];
    $schema[$kind]=\Prisma\Sif\Service\TransitionalBusinessRuntime::schema($kind);
    if(!in_array($profile,array_merge(['reader','shared_projection','payment_projection','redsys_projection','claim_projection','invoice_summary','usoc_secretary','legacy_guarded'],TransitionalDedicatedWebWriter::profiles()),true)
        ||($kind!=='web'&&$profile!=='reader'))throw new RuntimeException('Invalid profile');
    $dsn=(string)getenv('AUDIT_DB_DSN');$user=(string)getenv('AUDIT_DB_USER');$password=(string)getenv('AUDIT_DB_PASSWORD');
    if($user===''||$password===''||!str_starts_with($dsn,'mysql:')
        ||preg_match_all('/(?:^|;)\s*dbname\s*=\s*([^;]+)(?=;|$)/i',substr($dsn,6),$matches)!==1
        ||trim($matches[1][0])!==$schema[$kind])throw new RuntimeException('Wrong audit target');
    $db=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false]);
    if($db->query('SELECT DATABASE()')->fetchColumn()!==$schema[$kind])throw new RuntimeException('Wrong database');
    $literal=in_array($db->query('SELECT @@GLOBAL.partial_revokes')->fetchColumn(),[1,'1'],true);
    $boundary=in_array($profile,TransitionalDedicatedWebWriter::profiles(),true)?TransitionalDedicatedWebWriter::class:TransitionalWebGrantBoundary::class;
    $boundary::assertGrants($db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN),$schema[$kind],$profile,$literal);
    echo "PASS: direct grants match selected profile (not functional or all-writer qualification)\n";
}catch(Throwable){
    fwrite(STDERR,"NO-GO: grant profile not verified; inspect separately without publishing account or credentials\n");
    exit(1);
}
