<?php
/**
 * PrisMa · Auditoria de PDF històrics al SIF DEV, via navegador · 2026-11-08
 *
 * INSTAL·LACIÓ EXACTA: <arrel>/public/tools/sif_historic_pdf_audit_dev.php
 * CLAU PRIVADA:         <arrel>/private/.sif-historic-pdf-audit-auth.sha256
 * REBUTS:               <arrel>/private/evidence/historic-pdf-audit/<run-id>/
 *
 * NO modifica factura/factura_documents ni els PDF. Només SELECT i evidències privades.
 * Inspecciona SIF_DOCUMENT_ROOT/historic-invoices i /historical-invoices.
 * El resultat NO acredita que els PDFs fossin expedits originalment.
 */
declare(strict_types=1);

const HPDF_BATCH = 180;
const HPDF_SCAN_BUDGET = 1200;
const HPDF_VERSION = 1;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; script-src \'unsafe-inline\'; connect-src \'self\'; form-action \'self\'; base-uri \'none\'');
if (PHP_SAPI === 'cli') { fwrite(STDERR, "Només navegador HTTPS amb autenticació.\n"); exit(1); }
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    http_response_code(403); exit('HTTPS obligatori.');
}
$projectRoot = dirname(__DIR__, 2);
$authFile = $projectRoot . '/private/.sif-historic-pdf-audit-auth.sha256';
$evidenceRoot = $projectRoot . '/private/evidence/historic-pdf-audit';
if (!is_file($authFile) || is_link($authFile)) { http_response_code(503); exit('Falta el fitxer privat de credencial.'); }
$expectedPassHash = strtolower(trim((string)file_get_contents($authFile)));
if (!preg_match('/^[0-9a-f]{64}$/D', $expectedPassHash)) { http_response_code(503); exit('Credencial privada invàlida.'); }
ini_set('session.use_strict_mode', '1');
session_name('SIF_HPDF_AUDIT_DEV');
session_set_cookie_params(['lifetime'=>0,'path'=>rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/tools/'),'/') ?: '/', 'secure'=>true, 'httponly'=>true, 'samesite'=>'Strict']);
session_start();
if (!isset($_SESSION['hpdf_csrf'])) $_SESSION['hpdf_csrf'] = bin2hex(random_bytes(24));
$csrf = $_SESSION['hpdf_csrf'];
$action = (string)($_POST['action'] ?? '');
if ($action === 'login') {
    $pwd = (string)($_POST['password'] ?? '');
    if (strlen($pwd) > 250 || !hash_equals($expectedPassHash, hash('sha256', $pwd))) {
        usleep(250000); http_response_code(403); exit('Clau incorrecta.');
    }
    session_regenerate_id(true);
    $_SESSION['hpdf_auth'] = true;
    header('Location: ' . ($_SERVER['SCRIPT_NAME'] ?? 'sif_historic_pdf_audit_dev.php'), true, 303);
    exit;
}
if (($_SESSION['hpdf_auth'] ?? false) !== true) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>Auditoria PDF SIF · accés</title><body style="font:17px system-ui;max-width:600px;margin:60px auto"><h1>Auditoria PDF històrics · SIF DEV</h1><p>Accés temporal restringit. No modifica bases de dades ni PDF.</p><form method="post"><input type="hidden" name="action" value="login"><label>Clau privada <input type="password" name="password" required autocomplete="off"></label><button>Entrar</button></form></body></html>';
    exit;
}
session_write_close();
if ($action !== '' && !hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('CSRF incorrecte.'); }

function hpdfJson(array $x, int $status=200): never {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($x, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR); exit;
}
function hpdfEsc(string $x): string { return htmlspecialchars($x, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function hpdfLoadRuntime(string $root): array {
    $bases = [$root, $root.'/sif'];
    foreach ($bases as $base) {
        if (is_file($base.'/config/sif.php') && is_file($base.'/src/autoload.php')) {
            require_once $base.'/src/autoload.php';
            $config=require $base.'/config/sif.php';
            if (!is_array($config) || !in_array(strtolower(trim((string)($config['env']??''))), ['dev','development'], true)) {
                throw new RuntimeException('SIF_ENV ha de ser DEV/development; mai test, local, PRE o PROD.');
            }
            $store=realpath((string)($config['documents']['root']??''));
            if ($store===false || !is_dir($store) || $store===realpath($root.'/public')) {
                throw new RuntimeException('SIF_DOCUMENT_ROOT no disponible.');
            }
            $public=realpath($root.'/public');
            if ($public && ($store===$public || str_starts_with($store, $public.'/'))) {
                throw new RuntimeException('Document root privat no pot estar dins public.');
            }
            /** @var PDO $db */
            $db=\Prisma\Sif\Database\ConnectionFactory::make($config);
            $actual=(string)$db->query('SELECT DATABASE()')->fetchColumn();
            if ($actual !== 'sif_dev') throw new RuntimeException('Base incorrecta: es requereix sif_dev.');
            $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
            return [$db, $store, max(1024,(int)($config['documents']['max_bytes']??20971520))];
        }
    }
    throw new RuntimeException('No es troba el runtime SIF (config/sif.php i src/autoload.php).');
}
function hpdfEnsureEvidence(string $base, string $public): void {
    if (!is_dir($base) && !@mkdir($base,0700,true) && !is_dir($base)) throw new RuntimeException('No es pot crear evidència privada.');
    $a=realpath($base);$p=realpath($public);
    if ($a===false || ($p!==false && ($a===$p || str_starts_with($a,$p.'/')))) throw new RuntimeException('Evidència sota DocumentRoot públic.');
    if (is_link($base)) throw new RuntimeException('Evidència simbòlica no admesa.');
}
function hpdfState(string $base): ?array {
    $p=$base.'/state.json'; if(!is_file($p))return null;
    $d=json_decode((string)file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
    if (!is_array($d) || ($d['version']??null)!==HPDF_VERSION || !isset($d['run_id'])) throw new RuntimeException('Checkpoint invàlid.');
    return $d;
}
function hpdfSave(string $base,array $s):void {
    $tmp=tempnam($base,'.hpdf-'); if(!$tmp)throw new RuntimeException('Checkpoint temporal no disponible.');
    try { @chmod($tmp,0600); $json=json_encode($s, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
        if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json) || !rename($tmp,$base.'/state.json'))throw new RuntimeException('Checkpoint no desat.');
    } finally {if(is_file($tmp))@unlink($tmp);}
}
function hpdfLock(string $base,callable $fn):mixed {
    $f=fopen($base.'/.lock','c'); if(!$f || !flock($f,LOCK_EX|LOCK_NB))throw new RuntimeException('Una petició anterior encara està executant-se.');
    try{return $fn();}finally{flock($f,LOCK_UN);fclose($f);}
}
function hpdfAppend(string $file, array $row):void {
    $encoded=json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    if(file_put_contents($file,$encoded,FILE_APPEND|LOCK_EX)!==strlen($encoded))throw new RuntimeException('No es pot desar evidència.');
}
function hpdfCount(array &$s,string $key,int $delta=1):void { $s['counts'][$key]=(int)($s['counts'][$key]??0)+$delta; }
function hpdfRunDir(string $base,array $s):string {
    $id=(string)$s['run_id'];if(!preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}$/',$id))throw new RuntimeException('Identificador de lot invàlid.');
    $p=$base.'/'.$id;if(!is_dir($p))throw new RuntimeException('Carpeta de lot absent.');return $p;
}
function hpdfUidFromPath(string $rel):?string {
    preg_match_all('/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}/i',$rel,$m);
    $uuids=array_unique(array_map('strtolower',$m[0]??[]));return count($uuids)===1?reset($uuids):null;
}
function hpdfScan(string $root,string $dir,array &$s):void {
    $budget=HPDF_SCAN_BUDGET;
    while($budget>0 && $s['stack']!==[]) {
        $k=count($s['stack'])-1;
        $frame=$s['stack'][$k];$rel=$frame['rel'];$path=$root.'/'.$rel;
        if(is_link($path) || !is_dir($path))throw new RuntimeException('Carpeta durant exploració absent o enllaç simbòlic.');
        $dh=opendir($path);if($dh===false)throw new RuntimeException('No es pot obrir la carpeta per explorar.');
        for($i=0;$i<(int)$frame['skip'];$i++) {if(readdir($dh)===false)throw new RuntimeException('Carpeta modificada mentre exploràvem: reinicia auditoria.');}
        $advanced=false; $exhausted=false;
        try {
            while($budget>0) {
                $entry=readdir($dh); if($entry===false){$exhausted=true;break;}
                $s['stack'][$k]['skip']++; $budget--;
                if($entry==='.' || $entry==='..')continue;
                $sub=$rel.'/'.$entry;$full=$root.'/'.$sub;
                if(is_link($full)){hpdfCount($s,'symlinks_ignored');continue;}
                if(is_dir($full)){
                    $s['stack'][]=['rel'=>$sub,'skip'=>0]; $advanced=true; break;
                }
                if(!is_file($full))continue;
                hpdfCount($s,'files_scanned');
                if(!preg_match('/\.pdf$/i',$entry))continue;
                hpdfCount($s,'pdf_scanned');
                $uuid=hpdfUidFromPath($sub);
                $signature=@file_get_contents($full,false,null,0,5);
                $size=@filesize($full);
                $valid=($signature==='%PDF-' && is_int($size) && $size>=100);
                if(!$valid)hpdfCount($s,'pdf_invalid_signature_or_size');
                $item=['uuid'=>$uuid,'rel'=>$sub,'bytes'=>$size===false?null:$size,'signature_ok'=>$valid];
                if($uuid===null){hpdfAppend($dir.'/unidentified.jsonl',$item);hpdfCount($s,'pdf_without_unique_uuid');}
                else{
                    $shard=substr($uuid,0,2);
                    hpdfAppend($dir.'/index-'.$shard.'.jsonl',$item);hpdfCount($s,'pdf_indexed');
                }
            }
        } finally {closedir($dh);}
        if($exhausted && !$advanced){array_pop($s['stack']);}
    }
    if($s['stack']===[]){$s['stage']='AUDIT_DB';$s['cursor_uuid']='';}
}
function hpdfSafeFile(string $root,string $rel,int $maxBytes):array {
    if($rel==='' || str_contains($rel,'..') || str_contains($rel,"\0") || str_starts_with($rel,'/'))return ['ok'=>false,'reason'=>'RUTA_INVALIDA'];
    $candidate=$root.'/'.$rel;
    for($step=$candidate;;$step=dirname($step)){
        if(is_link($step))return ['ok'=>false,'reason'=>'SYMLINK'];
        if(dirname($step)===$step)break;
    }
    $real=realpath($candidate);
    if($real===false || !str_starts_with($real,$root.'/') || !is_file($real) || !is_readable($real))return ['ok'=>false,'reason'=>'NO_ACCESSIBLE'];
    $n=filesize($real);if(!is_int($n) || $n<100 || $n>$maxBytes)return ['ok'=>false,'reason'=>'MIDA_INVALIDA'];
    if(file_get_contents($real,false,null,0,5)!=='%PDF-')return ['ok'=>false,'reason'=>'SIGNATURA_NO_PDF'];
    $hash=hash_file('sha256',$real);if(!is_string($hash))return ['ok'=>false,'reason'=>'NO_HASH'];
    return ['ok'=>true,'hash'=>$hash,'bytes'=>$n];
}
function hpdfVerifyDbPdf(string $root,array $doc,int $maxBytes):string {
    $hash=strtolower(trim((string)($doc['HASH_FITXER']??'')));
    $stored=trim((string)($doc['STORAGE_REF']?:$doc['PATH_FITXER']));
    if(!preg_match('/^[a-f0-9]{64}$/D',$hash) || $stored==='')return 'METADATA_INCOMPLETA';
    if(str_starts_with($stored,'/')){
        $real=realpath($stored); if(!$real || !str_starts_with($real,$root.'/'))return 'RUTA_FORA_CUSTODIA';
        $stored=substr($real,strlen($root)+1);
    }
    $verify=hpdfSafeFile($root,$stored,$maxBytes);
    if(!$verify['ok'])return 'FITXER_NO_VERIFICAT_'.$verify['reason'];
    return hash_equals($hash,(string)$verify['hash'])?'VERIFICAT':'HASH_DIFERENT';
}
function hpdfMatchInvoiceNumber(string $rel,array $f,string $hash):bool {
    $uuid=strtolower((string)$f['UUID_FACTURA']);
    $name=strtolower(pathinfo($rel,PATHINFO_FILENAME));
    $parts=explode('/',$rel);
    // Document de custòdia per UUID + SHA: comprovació d'identitat criptogràfica.
    if(count($parts)===3 && in_array($parts[0],['historical-invoices','historic-invoices'],true)
        && strtolower($parts[1])===$uuid && $name===$hash)return true;
    // Generador reconstruït: A2020-123_uuid.pdf, també D/R si el número coincideix.
    $num=strtoupper(trim((string)$f['NUM_VISIBLE']));
    if(!preg_match('~^([A-Z])(\d{4})/0*(\d+)$~',$num,$m))return false;
    $base=strtolower($m[1].$m[2].'-'.(int)$m[3].'_'.$uuid);
    return $name===$base;
}
function hpdfShard(string $runDir,string $prefix):array {
    $path=$runDir.'/index-'.$prefix.'.jsonl';$map=[];
    if(!is_file($path))return $map;
    $f=fopen($path,'r');if(!$f)throw new RuntimeException('Índex no accessible.');
    // Dedupliquem per ruta: un reintent d'un lot després d'un timeout no ha de
    // convertir un únic PDF físic en una falsa incidència de múltiples PDF.
    try{while(($line=fgets($f))!==false){$x=json_decode($line,true,512,JSON_THROW_ON_ERROR);$u=$x['uuid']??'';if($u!=='')$map[$u][(string)$x['rel']]=$x;}}finally{fclose($f);}
    foreach ($map as $uuid => $paths) $map[$uuid]=array_values($paths);
    return $map;
}
function hpdfAuditBatch(PDO $db,string $root,string $runDir,int $maxBytes,array &$s):void {
    $stmt=$db->prepare('SELECT UUID_FACTURA, NUM_VISIBLE, TIPUS_SERIE, ESTAT_FACTURA, ESTAT_AEAT FROM factura WHERE UUID_FACTURA > ? ORDER BY UUID_FACTURA LIMIT '.HPDF_BATCH);
    $stmt->execute([(string)$s['cursor_uuid']]);$invoices=$stmt->fetchAll();
    if(!$invoices){$s['stage']='ORPHANS';$s['orphan_shard']=0;return;}
    $uuids=array_column($invoices,'UUID_FACTURA');
    $placeholders=implode(',',array_fill(0,count($uuids),'?'));
    $docsStmt=$db->prepare('SELECT ID, UUID_FACTURA, TIPUS, PATH_FITXER, STORAGE_REF, HASH_FITXER, ESTAT FROM factura_documents WHERE UUID_FACTURA IN ('.$placeholders.')');
    $docsStmt->execute($uuids);$docs=[];
    foreach($docsStmt->fetchAll() as $row){if(strtoupper((string)$row['TIPUS'])==='PDF')$docs[strtolower((string)$row['UUID_FACTURA'])][]=$row;}
    $loaded=[];
    foreach($invoices as $f){
        $uuid=strtolower((string)$f['UUID_FACTURA']);$s['cursor_uuid']=(string)$f['UUID_FACTURA'];
        $prefix=substr($uuid,0,2);
        if(!array_key_exists($prefix,$loaded))$loaded[$prefix]=hpdfShard($runDir,$prefix);
        $files=$loaded[$prefix][$uuid]??[];$pdfDocs=$docs[$uuid]??[];
        $serie=strtoupper(trim((string)$f['TIPUS_SERIE'])); if($serie==='')$serie=substr(strtoupper((string)$f['NUM_VISIBLE']),0,1)?:'?';
        hpdfCount($s,'invoice_total');hpdfCount($s,'series_'.$serie);
        $status='';$source='';$sourceHash='';$checks=[];
        foreach($pdfDocs as $doc){$checks[]=['id'=>(int)$doc['ID'],'verification'=>hpdfVerifyDbPdf($root,$doc,$maxBytes)];}
        if(count($pdfDocs)>1)$status='CONFLICT_DOCS_PDF_MULTIPLES';
        elseif(count($pdfDocs)===1 && ($checks[0]['verification']??'')==='VERIFICAT')$status='DOC_SIF_VERIFICAT';
        else{
            $matches=[];
            foreach($files as $file){$v=hpdfSafeFile($root,(string)$file['rel'],$maxBytes);$matches[]=['rel'=>$file['rel'],'check'=>$v];}
            if(count($files)===0)$status=count($pdfDocs)?'DOC_SIF_SENSE_FITXER_VERIFICAT':'SENSE_PDF_A_LES_RUTES_EXPLORADES';
            elseif(count($files)!==1)$status='MULTIPLES_PDF_MATEIX_UUID';
            elseif(!($matches[0]['check']['ok']??false))$status='PDF_FISIC_INVALID';
            else{
                $source=(string)$matches[0]['rel'];$sourceHash=(string)$matches[0]['check']['hash'];
                $historical=strtoupper((string)$f['ESTAT_FACTURA'])==='HISTORICAL' && strtoupper((string)$f['ESTAT_AEAT'])==='NO_VERIFACTU';
                if(!$historical)$status='SIF_NO_HISTORICAL_NO_VERIFACTU';
                elseif(!hpdfMatchInvoiceNumber($source,$f,$sourceHash))$status='PDF_NOM_IDENTITAT_NO_CONCORDANT';
                elseif(count($pdfDocs)===0)$status='CANDIDAT_CUSTODIA';
                elseif(strtolower((string)$pdfDocs[0]['HASH_FITXER'])!==$sourceHash)$status='CONFLICT_HASH_EXISTENT';
                else {
                    $expected='historical-invoices/'.$uuid.'/'.$sourceHash.'.pdf';
                    $existing=trim((string)($pdfDocs[0]['STORAGE_REF']??''));
                    $status=($existing==='' || $existing===$expected)?'CANDIDAT_REPARACIO_MATEIX_HASH':'CONFLICT_STORAGE_REF_EXISTENT';
                }
            }
        }
        hpdfCount($s,'status_'.$status);
        $row=['uuid'=>$uuid,'numero'=>$f['NUM_VISIBLE'],'serie'=>$serie,
            'estat_factura'=>$f['ESTAT_FACTURA'],'estat_aeat'=>$f['ESTAT_AEAT'],
            'fitxers_indexats'=>count($files),'documents_pdf_sif'=>count($pdfDocs),
            'verificacio_documents'=>$checks,'estat_auditoria'=>$status,
            'ruta_candidat'=>$source,'sha256_candidat'=>$sourceHash];
        hpdfAppend($runDir.'/resultats.jsonl',$row);
        if(in_array($status,['CANDIDAT_CUSTODIA','CANDIDAT_REPARACIO_MATEIX_HASH'],true)){
            hpdfAppend($runDir.'/candidats.jsonl',$row);
        } elseif($status!=='DOC_SIF_VERIFICAT')hpdfAppend($runDir.'/incidencies.jsonl',$row);
    }
    $s['batches_db']=($s['batches_db']??0)+1;
}
function hpdfOrphanBatch(PDO $db,string $runDir,array &$s):void {
    $i=(int)$s['orphan_shard'];if($i>=256){$s['stage']='DONE';$s['finished_at_utc']=gmdate('c');return;}
    $prefix=str_pad(dechex($i),2,'0',STR_PAD_LEFT);$indexed=hpdfShard($runDir,$prefix);
    foreach(array_chunk(array_keys($indexed),180) as $chunk){
        if(!$chunk)continue;
        $q=$db->prepare('SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA IN ('.implode(',',array_fill(0,count($chunk),'?')).')');
        $q->execute($chunk);$known=array_fill_keys(array_map('strtolower',array_column($q->fetchAll(),'UUID_FACTURA')),true);
        foreach($chunk as $uuid)if(!isset($known[$uuid])){
            hpdfCount($s,'pdf_uuid_sense_factura_sif',count($indexed[$uuid]));
            hpdfAppend($runDir.'/fitxers_sense_factura.jsonl',['uuid'=>$uuid,'paths'=>array_column($indexed[$uuid],'rel')]);
        }
    }
    $s['orphan_shard']=$i+1;
    if($s['orphan_shard']>=256){$s['stage']='DONE';$s['finished_at_utc']=gmdate('c');}
}
function hpdfTick(PDO $db,string $root,string $runDir,int $maxBytes,array &$s):void {
    if($s['stage']==='SCAN')hpdfScan($root,$runDir,$s);
    elseif($s['stage']==='AUDIT_DB')hpdfAuditBatch($db,$root,$runDir,$maxBytes,$s);
    elseif($s['stage']==='ORPHANS')hpdfOrphanBatch($db,$runDir,$s);
    else throw new RuntimeException('Estat no executable.');
    $s['updated_at_utc']=gmdate('c');
}

try {
    hpdfEnsureEvidence($evidenceRoot,$projectRoot.'/public');
    if($action==='status')hpdfJson(['ok'=>true,'state'=>hpdfState($evidenceRoot)]);
    if($action==='start'){
        $s=hpdfLock($evidenceRoot,static function()use($evidenceRoot,$projectRoot):array {
            [$db,$root,$maxBytes]=hpdfLoadRuntime($projectRoot);
            $sources=[];
            foreach(['historic-invoices','historical-invoices'] as $sub)if(is_dir($root.'/'.$sub) && !is_link($root.'/'.$sub))$sources[]=['rel'=>$sub,'skip'=>0];
            if(!$sources)throw new RuntimeException('Ni historic-invoices ni historical-invoices existeixen a SIF_DOCUMENT_ROOT.');
            $id=gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));$run=$evidenceRoot.'/'.$id;
            if(!mkdir($run,0700))throw new RuntimeException('No es pot crear carpeta de rebuts.');
            $s=['version'=>HPDF_VERSION,'run_id'=>$id,'stage'=>'SCAN','started_at_utc'=>gmdate('c'),
                'updated_at_utc'=>gmdate('c'),'finished_at_utc'=>null,'stack'=>array_reverse($sources),
                'source_roots'=>array_column($sources,'rel'),'cursor_uuid'=>'','orphan_shard'=>0,
                'batches_db'=>0,'counts'=>[],'limits'=>['scan'=>HPDF_SCAN_BUDGET,'db'=>HPDF_BATCH],
                'note'=>'Auditoria només de rutes inspeccionades. Mai indica inexistència global de PDF.' ];
            hpdfSave($evidenceRoot,$s);return $s;
        });
        hpdfJson(['ok'=>true,'state'=>$s]);
    }
    if($action==='tick'){
        $s=hpdfLock($evidenceRoot,static function()use($evidenceRoot,$projectRoot):array{
            $s=hpdfState($evidenceRoot);if(!$s)throw new RuntimeException('Inicia una auditoria primer.');
            if($s['stage']==='DONE')return $s;
            [$db,$root,$maxBytes]=hpdfLoadRuntime($projectRoot);
            hpdfTick($db,$root,hpdfRunDir($evidenceRoot,$s),$maxBytes,$s);
            hpdfSave($evidenceRoot,$s);return $s;
        });
        hpdfJson(['ok'=>true,'state'=>$s]);
    }
    if(isset($_GET['download'])){
        $s=hpdfState($evidenceRoot);if(!$s || $s['stage']!=='DONE')throw new RuntimeException('Auditoria no acabada.');
        $what=(string)$_GET['download'];$known=['resultats','candidats','incidencies','fitxers_sense_factura','unidentified'];
        if($what==='resum'){
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="sif-historic-pdf-resum.json"');
            echo json_encode($s,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;
        }
        if(!in_array($what,$known,true))throw new RuntimeException('Descàrrega no permesa.');
        $path=hpdfRunDir($evidenceRoot,$s).'/'.$what.'.jsonl';
        header('Content-Type: application/x-ndjson');
        header('Content-Disposition: attachment; filename="sif-historic-pdf-'.$what.'.jsonl"');
        if(is_file($path))readfile($path);exit;
    }
} catch(Throwable $e){
    if($action!=='' || isset($_GET['download']))hpdfJson(['ok'=>false,'error'=>$e->getMessage()],409);
    http_response_code(409);echo '<pre>'.hpdfEsc($e->getMessage()).'</pre>';exit;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PrisMa · Auditoria PDF històrics SIF DEV</title>
<style>body{max-width:950px;margin:35px auto;padding:12px;font:16px/1.5 system-ui,sans-serif;background:#f4f6f8;color:#162132}main{background:#fff;border:1px solid #ddd;border-radius:12px;padding:22px}button,a{font:inherit;padding:8px 12px;margin:3px;color:#174181}button{cursor:pointer}pre{font-size:12px;white-space:pre-wrap;word-break:break-word;background:#eef2f5;padding:14px;border-radius:8px}a{display:inline-block}small{color:#536172}</style></head><body><main><h1>Auditoria de PDF històrics · SIF DEV</h1><p>Examina només <code>sif_dev</code>, <code>historic-invoices</code> i <code>historical-invoices</code>. No escriu a les factures, als documents fiscals ni als fitxers PDF.</p>
<button id="start">Començar nova auditoria</button><button id="resume">Continuar fins acabar</button><button id="stop">Aturar l'automatització</button><p id="msg"></p><pre id="state">Carregant...</pre><div id="links" hidden><a href="?download=resum">Rebut resum JSON</a><a href="?download=candidats">Candidats a custòdia JSONL</a><a href="?download=incidencies">Incidències JSONL</a><a href="?download=resultats">Totes les factures JSONL</a><a href="?download=fitxers_sense_factura">PDF sense factura SIF</a><a href="?download=unidentified">PDF sense UUID únic</a></div><small>Un candidat no és una autorització d'escriptura. Cal revisar els rebuts i utilitzar el servei canònic de custòdia, amb postflight.</small></main>
<script>
const csrf=<?=json_encode($csrf)?>;let running=false;const st=document.querySelector('#state'), msg=document.querySelector('#msg');
async function req(action){const body=new URLSearchParams({action,csrf});const r=await fetch(location.pathname,{method:'POST',credentials:'same-origin',body});const t=await r.text();let j;try{j=JSON.parse(t)}catch{throw Error(t.slice(0,450))};if(!r.ok||!j.ok)throw Error(j.error||'HTTP '+r.status);return j.state}
function draw(s){st.textContent=s?JSON.stringify({etapa:s.stage,lot:s.run_id,fonts:s.source_roots,comptadors:s.counts,factura_fins:s.cursor_uuid,lots_sif:s.batches_db,shard_orfes:s.orphan_shard,directoris_pendents:s.stack?.length,inici:s.started_at_utc,final:s.finished_at_utc,nota:s.note},null,2):'No hi ha auditoria';document.querySelector('#links').hidden=!s||s.stage!=='DONE'}
const delay=ms=>new Promise(r=>setTimeout(r,ms));
async function loop(){if(running)return;running=true;try{let s=await req('status');draw(s);while(running&&s&&s.stage!=='DONE'){s=await req('tick');draw(s);await delay(75);}if(s?.stage==='DONE')msg.textContent='Auditoria completada. Descarrega el rebut i les incidències.';}catch(e){msg.textContent=e.message;}finally{running=false}}
document.querySelector('#start').onclick=async()=>{if(!confirm('Començar auditoria nova? Conserva els rebuts dels lots anteriors.'))return;try{draw(await req('start'));await loop()}catch(e){msg.textContent=e.message}};
document.querySelector('#resume').onclick=loop;document.querySelector('#stop').onclick=()=>{running=false;msg.textContent='Pausat. Pots continuar sense perdre el checkpoint.'};
req('status').then(draw).catch(e=>msg.textContent=e.message);
</script></body></html>
