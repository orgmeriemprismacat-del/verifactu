<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalPaymentLinkEvidence as Evidence;
use Prisma\Sif\Http\HistoricalPaymentAccessController as Controller;

$matches = new ReflectionMethod(Evidence::class, 'matches');
$lookup = new ReflectionMethod(Evidence::class, 'lookup');
$response = new ReflectionMethod(Controller::class, 'requestResponse');
$count = 0;
function checkLegacy(bool $ok): void {
    global $count;
    if (!$ok) throw new RuntimeException('Legacy evidence assertion #' . ($count + 1));
    ++$count;
}
$root = sys_get_temp_dir() . '/synthetic-legacy-evidence-' . bin2hex(random_bytes(5));
mkdir($root);
try {
    mkdir($root . '/production');
    mkdir($root . '/preproduction');
    $scope = ['source'=>'CURS', 'idpag'=>12345, 'id_insc'=>777];
    // Synthetic tokens only. Altering any byte, even in the unauthenticated
    // legacy IV, must prevent disclosure of the current recipient mask.
    $raw = str_repeat('A', 64);
    $token = base64_encode($raw);
    $digest = hash('sha256','PRISMA|PAY|LEGACY-LINK-EVIDENCE|1|production|pagament|' . $token);
    $file = $root . '/production/' . substr($digest, 0, 2) . '.tsv';
    $line = $digest . "\tCURS\t12345\n";
    $check = static fn($t=null, $s=null, $env='production', $route='pagament') =>
        $matches->invoke(null,$root,$env,$route,$t??$token,$s??$scope);
    checkLegacy(!$check()); // no evidence
    checkLegacy($lookup->invoke(null,$root,'production','pagament',$token) === null);
    file_put_contents($file,$line);
    checkLegacy($check());
    checkLegacy($lookup->invoke(null,$root,'production','pagament',$token) === ['source'=>'CURS','idpag'=>12345]);
    checkLegacy($lookup->invoke(null,$root,'production','pagament',base64_encode('B'.substr($raw,1))) === null);
    checkLegacy($check($token, array_replace($scope,['id_insc'=>778]))); // same receipt, current active enrollment
    checkLegacy(!$check($token, array_replace($scope,['idpag'=>12346])));
    checkLegacy(!$check($token, array_replace($scope,['source'=>'PACK'])));
    checkLegacy(!$check($token, array_replace($scope,['idpag'=>'12345'])));
    checkLegacy(!$check($token,$scope,'preproduction'));
    checkLegacy(!$check($token,$scope,'production','pagaments'));
    checkLegacy(!$check(base64_encode('B'.substr($raw,1))));
    checkLegacy(!$check(rawurlencode($token)));
    checkLegacy(!$check('ci3.synthetic'));
    foreach ([$line . $line, $line . "invalid\n", rtrim($line), str_replace("CURS","PACK",$line),
        str_replace("12345","12346",$line)] as $bad) {
        file_put_contents($file,$bad);
        checkLegacy(!$check());
    }
    file_put_contents($file,$line);
    // Actual historical API must expose only the accepted SMTP mask,
    // never the index contents, address, token, or any verification grant.
    $neutral = ['ok'=>true,'already_verified'=>false];
    $accepted = $neutral + ['masked_destination'=>'evi****@example.test'];
    $proved = $scope + ['attested_legacy_locator'=>$check()];
    checkLegacy($response->invoke(null,$proved,$accepted) === $accepted);
    checkLegacy($response->invoke(null,$proved,$accepted+['email'=>'unmasked@example.test']) === $accepted);
    checkLegacy($response->invoke(null,$scope,$accepted) === $neutral);
    checkLegacy($response->invoke(null,$scope+['attested_legacy_locator'=>'1'],$accepted) === $neutral);
    checkLegacy($response->invoke(null,$proved,array_replace($accepted,['ok'=>false])) === $neutral);
    checkLegacy($response->invoke(null,$proved,array_replace($accepted,['masked_destination'=>'unmasked@example.test'])) === $neutral);
    checkLegacy($response->invoke(null,$proved,array_replace($accepted,['already_verified'=>true])) === $neutral);
    unlink($file);
    if (function_exists('symlink')) {
        $other=$root.'/outside.tsv';
        file_put_contents($other,$line);
        if (@symlink($other,$file)) {
            checkLegacy(!$check());
            unlink($file);
        }
        unlink($other);
    }
    // Real route scope for PACK, GRUP and REGAL (no DB or SMTP).
    foreach (['PACK'=>'pagaments','GRUP'=>'pagaments','REGAL'=>'regal/pagament'] as $source=>$route) {
        $tok=base64_encode(str_repeat($source[0],64));
        $hash=hash('sha256','PRISMA|PAY|LEGACY-LINK-EVIDENCE|1|production|'.$route.'|'.$tok);
        $path=$root.'/production/'.substr($hash,0,2).'.tsv';
        file_put_contents($path,$hash."\t".$source."\t987\n");
        checkLegacy($matches->invoke(null,$root,'production',$route,$tok,['source'=>$source,'idpag'=>987]));
        checkLegacy($lookup->invoke(null,$root,'production',$route,$tok) === ['source'=>$source,'idpag'=>987]);
        unlink($path);
    }
} finally {
    foreach (glob($root.'/production/*') ?: [] as $f) unlink($f);
    rmdir($root.'/production');
    rmdir($root.'/preproduction');
    rmdir($root);
}
echo "PASS historical original link evidence: $count assertions\n";
