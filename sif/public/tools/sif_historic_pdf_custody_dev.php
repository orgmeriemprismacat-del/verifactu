<?php
/**
 * PrisMa · Custòdia de PDF històrics DEV per navegador · 2026-11-08
 * Instal·lació: /htdocs/public/tools/sif_historic_pdf_custody_dev.php
 * Reutilitza:  /htdocs/private/.sif-historic-pdf-audit-auth.sha256
 * Requereix:   auditoria completa de sif_historic_pdf_audit_dev.php
 * Evidències:  /htdocs/private/evidence/historic-pdf-custody/
 *
 * PREVIEW: SELECT, inspecció de fitxers, evidència privada. No modifica SIF.
 * APPLY: només després d'autorització explícita; usa el servei canònic
 * HistoricalInvoiceDocumentCustodyService, amb verificació post-commit.
 * NO crea factures, NO mou/esborra/substitueix PDFs originals, NO AEAT.
 */
declare(strict_types=1);

const HPC_VERSION = 1;
const HPC_PREVIEW_BATCH = 120;
const HPC_APPLY_BATCH = 8;
const HPC_MIN_STABLE_AGE_SECONDS = 180;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; script-src \'unsafe-inline\'; connect-src \'self\'; form-action \'self\'; base-uri \'none\'');
if (PHP_SAPI === 'cli' || !preg_match('/^pay-dev\.prisma\.cat(?::443)?$/iD', (string)($_SERVER['HTTP_HOST'] ?? ''))) {
    http_response_code(403); exit('Eina temporal només disponible a PAY-DEV per HTTPS.');
}
if (empty($_SERVER['HTTPS']) || strtolower((string)$_SERVER['HTTPS']) === 'off') {
    http_response_code(403); exit('HTTPS obligatori.');
}
$root = dirname(__DIR__, 2);
$authPath = $root . '/private/.sif-historic-pdf-audit-auth.sha256';
$auditHome = $root . '/private/evidence/historic-pdf-audit';
$home = $root . '/private/evidence/historic-pdf-custody';
if (!is_file($authPath) || is_link($authPath)) {
    http_response_code(503); exit('Falta la credencial privada compartida amb l\'auditor.');
}
$secretHash = strtolower(trim((string)file_get_contents($authPath)));
if (preg_match('/^[a-f0-9]{64}$/D', $secretHash) !== 1) {
    http_response_code(503); exit('El hash privat d\'autenticació no és vàlid.');
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('SIF_HPDF_CUSTODY_DEV');
session_set_cookie_params([
    'lifetime'=>0, 'path'=>'/tools/', 'secure'=>true, 'httponly'=>true, 'samesite'=>'Strict',
]);
session_start();
if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
$csrf = (string)$_SESSION['csrf'];
$action = (string)($_POST['action'] ?? '');
if ($action === 'login') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403); exit('CSRF incorrecte.');
    }
    $password = (string)($_POST['password'] ?? '');
    if (strlen($password) > 250 || !hash_equals($secretHash, hash('sha256', $password))) {
        usleep(300000); http_response_code(403); exit('Credencial incorrecta.');
    }
    session_regenerate_id(true);
    $_SESSION['authorized'] = true;
    header('Location: ' . ($_SERVER['SCRIPT_NAME'] ?? '/tools/sif_historic_pdf_custody_dev.php'), true, 303);
    exit;
}
if (($_SESSION['authorized'] ?? false) !== true) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>PrisMa SIF · Custòdia</title><body style="font:17px system-ui;max-width:650px;margin:60px auto"><h1>Custòdia històrica · SIF DEV</h1><p>PREVIEW i APPLY són independents. Només per a personal autoritzat.</p><form method="post"><input type="hidden" name="action" value="login"><input type="hidden" name="csrf" value="'.htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8').'"><label>Contrasenya d\'auditoria <input name="password" type="password" required autocomplete="off"></label> <button>Entrar</button></form></body></html>';
    exit;
}
session_write_close();
if ($action !== '' && !hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
    http_response_code(403); exit('CSRF incorrecte.');
}

function hpcJson(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    exit;
}
function hpcE(string $str): string { return htmlspecialchars($str, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function hpcRequirePrivateDirectory(string $dir, string $public): void {
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('No es pot crear el directori privat d\'evidències.');
    }
    $d=realpath($dir); $p=realpath($public);
    if ($d===false || is_link($dir) || ($p!==false && ($d===$p || str_starts_with($d,$p.'/')))) {
        throw new RuntimeException('Carpeta d\'evidències invàlida o pública.');
    }
}
function hpcLoadState(string $home): ?array {
    $file=$home.'/state.json';
    if (!is_file($file)) return null;
    $state=json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($state) || ($state['version']??null)!==HPC_VERSION || empty($state['run_id'])) {
        throw new RuntimeException('Checkpoint de custòdia invàlid.');
    }
    return $state;
}
function hpcSaveState(string $home, array $state): void {
    $temp=tempnam($home, '.hpc-'); if ($temp===false) throw new RuntimeException('No es pot escriure checkpoint.');
    try {
        @chmod($temp,0600);
        $bytes=json_encode($state, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($temp,$bytes,LOCK_EX)!==strlen($bytes) || !rename($temp,$home.'/state.json')) {
            throw new RuntimeException('No es pot confirmar checkpoint.');
        }
    } finally { if (is_file($temp)) @unlink($temp); }
}
function hpcWithLock(string $home, callable $callback): mixed {
    $handle=fopen($home.'/.lock','c');
    if (!$handle || !flock($handle, LOCK_EX|LOCK_NB)) throw new RuntimeException('Hi ha una altra petició de custòdia executant-se.');
    try { return $callback(); } finally { flock($handle, LOCK_UN); fclose($handle); }
}
function hpcRunDir(string $home, array $state): string {
    $id=(string)$state['run_id'];
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}$/D',$id)) throw new RuntimeException('Identificador de procés invàlid.');
    $dir=$home.'/'.$id;
    if (!is_dir($dir) || is_link($dir)) throw new RuntimeException('Directori del procés invàlid.');
    return $dir;
}
function hpcAppend(string $file, array $row): void {
    $line=json_encode($row, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    if (file_put_contents($file,$line,FILE_APPEND|LOCK_EX)!==strlen($line)) {
        throw new RuntimeException('No s\'ha pogut escriure el rebut privat.');
    }
}
function hpcCounter(array &$state, string $key): void {
    $state['counts'][$key]=(int)($state['counts'][$key]??0)+1;
}
function hpcRuntime(string $root, bool $checkTables = true): array {
    foreach ([$root,$root.'/sif'] as $dir) {
        if (!is_file($dir.'/config/sif.php') || !is_file($dir.'/src/autoload.php')) continue;
        require_once $dir.'/src/autoload.php';
        $config=require $dir.'/config/sif.php';
        $env=strtolower(trim((string)($config['env']??'')));
        if (!in_array($env, ['dev','development'],true)) throw new RuntimeException('Només SIF_ENV=DEV/development.');
        $documentRoot=realpath((string)($config['documents']['root']??''));
        $public=realpath($root.'/public');
        if ($documentRoot===false || !is_dir($documentRoot) ||
            ($public!==false && ($documentRoot===$public || str_starts_with($documentRoot,$public.'/')))) {
            throw new RuntimeException('SIF_DOCUMENT_ROOT no existeix o és públic.');
        }
        $db=\Prisma\Sif\Database\ConnectionFactory::make($config);
        if ((string)$db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') {
            throw new RuntimeException('Connexió rebutjada: la BD ha de ser sif_dev.');
        }
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
        if ($checkTables) {
            foreach (['factura','factura_documents','operational_event','sif_audit_event'] as $table) {
                $s=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND BINARY TABLE_NAME = BINARY ?');
                $s->execute([$table]);
                if ((int)$s->fetchColumn()!==1) throw new RuntimeException('Falta la taula SIF requerida: '.$table);
            }
            $q=$db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'factura_documents' AND BINARY COLUMN_NAME = BINARY 'STORAGE_REF'");
            $q->execute();
            if ((int)$q->fetchColumn()!==1) throw new RuntimeException('Falta factura_documents.STORAGE_REF: no s\'aplica res.');
        }
        return [$db,$documentRoot, max(1024,(int)($config['documents']['max_bytes']??20971520))];
    }
    throw new RuntimeException('Runtime SIF no disponible: config/sif.php i src/autoload.php.');
}
function hpcAudit(string $auditHome, ?string $expectedRunId=null): array {
    $stateFile=$auditHome.'/state.json';
    if (!is_file($stateFile)) throw new RuntimeException('No existeix el rebut de l\'auditoria. Executa primer l\'auditor.');
    $audit=json_decode((string)file_get_contents($stateFile),true,512,JSON_THROW_ON_ERROR);
    if (!is_array($audit) || ($audit['version']??null)!==1 || ($audit['stage']??'')!=='DONE') {
        throw new RuntimeException('L\'auditoria no ha acabat. Només es pot preparar una auditoria DONE.');
    }
    $id=(string)($audit['run_id']??'');
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}$/D',$id) || ($expectedRunId!==null && $id!==$expectedRunId)) {
        throw new RuntimeException('L\'auditoria ha canviat de lot. Cal PREVIEW nou i cap APPLY del lot anterior.');
    }
    $dir=$auditHome.'/'.$id;
    if (!is_dir($dir) || is_link($dir)) throw new RuntimeException('Directori de l\'auditoria absent.');
    $file=$dir.'/candidats.jsonl';
    if (!is_file($file)) {
        $n=(int)($audit['counts']['status_CANDIDAT_CUSTODIA']??0)
          +(int)($audit['counts']['status_CANDIDAT_REPARACIO_MATEIX_HASH']??0);
        if ($n!==0) throw new RuntimeException('Hi ha candidats però falta el seu manifest JSONL.');
        return ['id'=>$id, 'file'=>null, 'size'=>0, 'finished_at'=>$audit['finished_at_utc']??null];
    }
    if (is_link($file)) throw new RuntimeException('Manifest de candidats simbòlic no admès.');
    $size=filesize($file);
    if (!is_int($size) || $size>150*1024*1024) throw new RuntimeException('Manifest de candidats massa gran o inestable.');
    return ['id'=>$id, 'file'=>$file, 'size'=>$size, 'finished_at'=>$audit['finished_at_utc']??null];
}
function hpcPath(string $root, string $relative, int $maxBytes): array {
    if ($relative==='' || str_contains($relative,"\0") || str_contains($relative,'\\') ||
        str_starts_with($relative,'/') || preg_match('~(?:^|/)\.\.(?:/|$)~',$relative) ||
        !preg_match('~^(?:historic-invoices|historical-invoices)/.+\.pdf$~iD',$relative)) {
        throw new RuntimeException('Ruta relativa no permesa.');
    }
    $path=$root.'/'.$relative;
    for ($item=$path;;$item=dirname($item)) {
        if (is_link($item)) throw new RuntimeException('Enllaç simbòlic no admès.');
        if (dirname($item)===$item) break;
    }
    $real=realpath($path);
    if ($real===false || !str_starts_with($real,$root.'/') || !is_file($real) || !is_readable($real)) {
        throw new RuntimeException('PDF no accessible a la custòdia privada.');
    }
    clearstatcache(true,$real);
    $before=@stat($real);
    if (!is_array($before) || $before['size']<100 || $before['size']>$maxBytes ||
        $before['mtime']>time()-HPC_MIN_STABLE_AGE_SECONDS) {
        throw new RuntimeException('PDF encara recent, incomplet o fora de límit. Espera a acabar la pujada.');
    }
    if (@file_get_contents($real,false,null,0,5)!=='%PDF-') throw new RuntimeException('Signatura PDF invàlida.');
    $tail=@file_get_contents($real,false,null,max(0,(int)$before['size']-4096),4096);
    if (!is_string($tail) || !str_contains($tail,'%%EOF')) {
        throw new RuntimeException('PDF incomplet o sense marcador final %%EOF.');
    }
    $hash=@hash_file('sha256',$real);
    clearstatcache(true,$real);
    $after=@stat($real);
    if (!is_string($hash) || !is_array($after) ||
        $before['size']!==$after['size'] || $before['mtime']!==$after['mtime'] || $before['ino']!==$after['ino']) {
        throw new RuntimeException('PDF modificat durant la comprovació.');
    }
    return ['real'=>$real,'hash'=>$hash,'bytes'=>(int)$after['size'],'mtime'=>(int)$after['mtime']];
}
function hpcName(string $relative, string $uuid, string $visible, string $hash): bool {
    $parts=explode('/',$relative);
    $file=strtolower(pathinfo($relative,PATHINFO_FILENAME));
    if (count($parts)===3 && in_array(strtolower($parts[0]),['historic-invoices','historical-invoices'],true)
        && strtolower($parts[1])===$uuid && $file===$hash) return true;
    if (!preg_match('~^([A-Z])(\d{4})/0*(\d+)$~iD',trim($visible),$m)) return false;
    $expected=strtolower($m[1].$m[2].'-'.(int)$m[3].'_'.$uuid);
    if ($file!==$expected) return false;
    if (preg_match('~^historic-invoices/(\d{4})/~',$relative,$folder) && $folder[1]!==$m[2]) return false;
    return true;
}
function hpcInvoiceAndDocs(PDO $db, string $uuid): array {
    $s=$db->prepare('SELECT UUID_FACTURA, NUM_VISIBLE, ESTAT_FACTURA, ESTAT_AEAT FROM factura WHERE BINARY UUID_FACTURA = BINARY ? LIMIT 2');
    $s->execute([$uuid]); $invoices=$s->fetchAll();
    if (count($invoices)!==1) throw new RuntimeException('Identitat de factura absent o ambigua a sif_dev.');
    $s=$db->prepare("SELECT ID, UUID_FACTURA, HASH_FITXER, STORAGE_REF, PATH_FITXER, ESTAT FROM factura_documents WHERE BINARY UUID_FACTURA = BINARY ? AND TIPUS = 'PDF' ORDER BY ID LIMIT 3");
    $s->execute([$uuid]); $docs=$s->fetchAll();
    if (count($docs)>1) throw new RuntimeException('Hi ha múltiples registres PDF per factura.');
    return [$invoices[0], $docs[0]??null];
}
function hpcInspect(PDO $db, string $root, int $maxBytes, array $candidate): array {
    $uuid=strtolower(trim((string)($candidate['uuid']??'')));
    $rel=(string)($candidate['ruta_candidat']??'');
    $auditHash=strtolower(trim((string)($candidate['sha256_candidat']??'')));
    $status=(string)($candidate['estat_auditoria']??'');
    if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',$uuid) ||
        !preg_match('/^[a-f0-9]{64}$/D',$auditHash) ||
        !in_array($status,['CANDIDAT_CUSTODIA','CANDIDAT_REPARACIO_MATEIX_HASH'],true) ||
        (int)($candidate['fitxers_indexats']??-1)!==1) {
        throw new RuntimeException('Identitat, evidència o classificació de candidat invàlida.');
    }
    $file=hpcPath($root,$rel,$maxBytes);
    if (!hash_equals($auditHash,$file['hash'])) throw new RuntimeException('HASH del PDF diferent del que consta a l\'auditoria.');
    [$f,$doc]=hpcInvoiceAndDocs($db,$uuid);
    $num=(string)$f['NUM_VISIBLE'];
    if (strtoupper((string)$f['ESTAT_FACTURA'])!=='HISTORICAL' || strtoupper((string)$f['ESTAT_AEAT'])!=='NO_VERIFACTU') {
        throw new RuntimeException('No és una factura històrica NO_VERIFACTU.');
    }
    if ($num!==(string)($candidate['numero']??'') || !hpcName($rel,$uuid,$num,$auditHash)) {
        throw new RuntimeException('El nom o el número visible no correspon a la factura SIF.');
    }
    if ($doc!==null) {
        $old=strtolower(trim((string)$doc['HASH_FITXER']));
        if (!hash_equals($old,$auditHash)) throw new RuntimeException('Document PDF ja registrat amb un HASH diferent.');
        $storage=trim((string)($doc['STORAGE_REF']??''));
        $existing=$storage!==''?$storage:trim((string)($doc['PATH_FITXER']??''));
        if ($existing!=='') {
            try {
                (new \Prisma\Sif\Service\PrivateDocumentStore($root,$maxBytes))->readVerified($existing,$auditHash);
                return ['decision'=>'ALREADY_VERIFIED','uuid'=>$uuid,'numero'=>$num,'rel'=>$rel,'hash'=>$auditHash,'bytes'=>$file['bytes'],'doc_id'=>(int)$doc['ID']];
            } catch (Throwable) {
                if ($storage!=='' && $storage!=='historical-invoices/'.$uuid.'/'.$auditHash.'.pdf') {
                    throw new RuntimeException('STORAGE_REF existent amb valor no canònic i no verificable.');
                }
            }
        }
    }
    return ['decision'=>'ELIGIBLE','uuid'=>$uuid,'numero'=>$num,'rel'=>$rel,'hash'=>$auditHash,'bytes'=>$file['bytes'],'doc_id'=>$doc===null?null:(int)$doc['ID']];
}
function hpcReadLines(string $filename, int $offset, int $limit): array {
    $fh=fopen($filename,'rb'); if ($fh===false || fseek($fh,$offset)!==0) throw new RuntimeException('No es pot llegir el manifest de candidats.');
    $items=[];
    try {
        while (count($items)<$limit && ($line=fgets($fh))!==false) {
            $decoded=json_decode($line,true,512,JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) throw new RuntimeException('Candidat amb format JSONL incorrecte.');
            $cursor=ftell($fh);
            if ($cursor===false) throw new RuntimeException('No es pot calcular la posició al manifest.');
            $decoded['_cursor_after']=$cursor;
            $items[]=$decoded;
        }
        $newOffset=ftell($fh);
        $end=feof($fh);
    } finally { fclose($fh); }
    if ($newOffset===false) throw new RuntimeException('No s\'ha pogut desar el cursor.');
    return [$items, $newOffset, $end];
}
function hpcPreviewTick(PDO $db, string $docRoot, int $maxBytes, string $home, string $auditHome, array &$state): void {
    $audit=hpcAudit($auditHome,(string)$state['audit_run_id']);
    if ($audit['size']!==(int)$state['audit_bytes']) throw new RuntimeException('Ha canviat el manifest d\'auditoria. Reinicia PREVIEW.');
    $run=hpcRunDir($home,$state);
    if ($audit['file']===null) {
        $state['stage']='READY'; $state['preview_finished_at_utc']=gmdate('c');
        $state['eligible_bytes']=0; $state['eligible_hash']=hash('sha256','');
        return;
    }
    [$rows,$offset,$end]=hpcReadLines($audit['file'],(int)$state['preview_offset'],HPC_PREVIEW_BATCH);
    foreach ($rows as $row) {
        hpcCounter($state,'candidates_examined');
        $uuid=strtolower(trim((string)($row['uuid']??'')));
        // L'auditor ordena per UUID; no cal processar dues vegades la mateixa
        // factura si una petició anterior s'ha repetit i ha duplicat un JSONL.
        if ($uuid!=='' && $uuid===($state['last_uuid']??'')) {
            hpcCounter($state,'duplicates_ignored');
            $state['preview_offset']=(int)$row['_cursor_after'];
            hpcSaveState($home,$state);
            continue;
        }
        $state['last_uuid']=$uuid;
        try {
            $inspected=hpcInspect($db,$docRoot,$maxBytes,$row);
            if ($inspected['decision']==='ELIGIBLE') {
                hpcAppend($run.'/eligible.jsonl',$inspected); hpcCounter($state,'eligible');
            } else { hpcAppend($run.'/already_verified.jsonl',$inspected); hpcCounter($state,'already_verified'); }
        } catch (Throwable $e) {
            hpcAppend($run.'/blocked.jsonl',['uuid'=>$uuid,'numero'=>$row['numero']??null,'ruta'=>$row['ruta_candidat']??null,'motiu'=>$e->getMessage()]);
            hpcCounter($state,'blocked');
        }
        $state['preview_offset']=(int)$row['_cursor_after'];
        hpcSaveState($home,$state);
    }
    $state['preview_offset']=$offset;
    if ($end) {
        $state['stage']='READY'; $state['preview_finished_at_utc']=gmdate('c');
        $state['eligible_bytes']=is_file($run.'/eligible.jsonl')?filesize($run.'/eligible.jsonl'):0;
        $state['eligible_hash']=is_file($run.'/eligible.jsonl')?hash_file('sha256',$run.'/eligible.jsonl'):hash('sha256','');
    }
    $state['updated_at_utc']=gmdate('c');
}
function hpcApplyTick(PDO $db, string $docRoot, int $maxBytes, string $home, string $auditHome, array &$state): void {
    hpcAudit($auditHome,(string)$state['audit_run_id']);
    $dir=hpcRunDir($home,$state); $eligible=$dir.'/eligible.jsonl';
    if (!is_file($eligible)) {
        if ((int)$state['eligible_bytes']!==0) throw new RuntimeException('Manifest elegible absent.');
        $state['stage']='DONE'; $state['finished_at_utc']=gmdate('c'); return;
    }
    if (filesize($eligible)!==(int)$state['eligible_bytes']) throw new RuntimeException('Manifest elegible alterat: APPLY bloquejat.');
    [$rows,$offset,$end]=hpcReadLines($eligible,(int)$state['apply_offset'],HPC_APPLY_BATCH);
    $svc=new \Prisma\Sif\Service\HistoricalInvoiceDocumentCustodyService(
        new \Prisma\Sif\Database\TransactionRunner($db), $docRoot, $maxBytes
    );
    foreach ($rows as $row) {
        $uuid=(string)$row['uuid'];
        $candidate=['uuid'=>$uuid,'numero'=>$row['numero'],'ruta_candidat'=>$row['rel'],
            'sha256_candidat'=>$row['hash'],'fitxers_indexats'=>1,'estat_auditoria'=>'CANDIDAT_CUSTODIA'];
        try {
            $check=hpcInspect($db,$docRoot,$maxBytes,$candidate);
            if ($check['decision']==='ALREADY_VERIFIED') {
                $out=['uuid'=>$uuid,'result'=>'SKIP_ALREADY_VERIFIED','document_id'=>$check['doc_id'],'sha256'=>$check['hash']];
                hpcCounter($state,'skipped_verified');
            } else {
                $receipt=$svc->custody($uuid,'PDF',hpcPath($docRoot,(string)$row['rel'],$maxBytes)['real'],[
                    'actor_type'=>'HUMAN', 'actor_id'=>(string)$state['actor_id'],
                    'actor_role'=>'MIGRATION_OPERATOR', 'request_id'=>'HPC-'.(string)$state['run_id'].'-'.substr($uuid,0,12),
                    'correlation_id'=>'HPC-'.(string)$state['run_id'].'-'.substr($uuid,0,12),
                ]);
                [$invoice,$doc]=hpcInvoiceAndDocs($db,$uuid);
                if ($doc===null || strtolower((string)$doc['HASH_FITXER'])!==(string)$row['hash']) {
                    throw new RuntimeException('POSTCHECK: falta registre únic o hash incorrecte.');
                }
                $stored=trim((string)($doc['STORAGE_REF']?:$doc['PATH_FITXER']));
                (new \Prisma\Sif\Service\PrivateDocumentStore($docRoot,$maxBytes))->readVerified($stored,(string)$row['hash']);
                $out=['uuid'=>$uuid,'result'=>'POSTCHECK_OK','document_id'=>(int)$doc['ID'],
                    'metadata_reused'=>(bool)$receipt['metadata_reused'],'storage_reused'=>(bool)$receipt['storage_reused'],
                    'sha256'=>$row['hash'],'storage_ref'=>$stored];
                hpcCounter($state,'postcheck_ok');
            }
            $out['at_utc']=gmdate('c');
            hpcAppend($dir.'/apply.jsonl',$out);
            $state['apply_offset']=(int)$row['_cursor_after'];
            $state['apply_count']=(int)$state['apply_count']+1;
            $state['updated_at_utc']=gmdate('c');
            hpcSaveState($home,$state);
        } catch (Throwable $e) {
            $state['stage']='STOP_ERROR';
            $state['last_error']='Procés aturat sobre '.$uuid.': '.$e->getMessage();
            hpcAppend($dir.'/errors.jsonl',['uuid'=>$uuid,'at_utc'=>gmdate('c'),'error'=>$e->getMessage(),
                'nota'=>'NO REINTENTAR A CEGUES: verificar DB + document i el COMMIT abans de continuar.']);
            hpcCounter($state,'apply_stopped');
            $state['updated_at_utc']=gmdate('c');
            hpcSaveState($home,$state);
            return;
        }
    }
    $state['apply_offset']=$offset;
    if ($end) { $state['stage']='DONE'; $state['finished_at_utc']=gmdate('c'); }
    $state['updated_at_utc']=gmdate('c');
}

try {
    hpcRequirePrivateDirectory($home,$root.'/public');
    if ($action==='status') hpcJson(['ok'=>true,'state'=>hpcLoadState($home)]);
    if ($action==='prepare') {
        $state=hpcWithLock($home,static function() use ($home,$auditHome,$root):array {
            hpcRuntime($root);
            $audit=hpcAudit($auditHome);
            $id=gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
            $dir=$home.'/'.$id;
            if (!mkdir($dir,0700)) throw new RuntimeException('No es pot crear l\'evidència del procés.');
            $state=['version'=>HPC_VERSION,'run_id'=>$id,'audit_run_id'=>$audit['id'],'audit_bytes'=>$audit['size'],
                'stage'=>'PREVIEW','preview_offset'=>0,'apply_offset'=>0,'apply_count'=>0,'last_uuid'=>'',
                'counts'=>[],'started_at_utc'=>gmdate('c'),'updated_at_utc'=>gmdate('c'),
                'preview_finished_at_utc'=>null,'finished_at_utc'=>null,
                'note'=>'PREVIEW no modifica SIF; APPLY només explícit després de completar la pujada i nova auditoria.'];
            hpcSaveState($home,$state); return $state;
        });
        hpcJson(['ok'=>true,'state'=>$state]);
    }
    if ($action==='tick') {
        $state=hpcWithLock($home,static function() use ($home,$auditHome,$root):array {
            $state=hpcLoadState($home);
            if ($state===null) throw new RuntimeException('Executa PREVIEW primer.');
            if (in_array($state['stage'],['READY','DONE','STOP_ERROR'],true)) return $state;
            [$db,$docRoot,$maxBytes]=hpcRuntime($root);
            if ($state['stage']==='PREVIEW') hpcPreviewTick($db,$docRoot,$maxBytes,$home,$auditHome,$state);
            elseif ($state['stage']==='APPLYING') hpcApplyTick($db,$docRoot,$maxBytes,$home,$auditHome,$state);
            else throw new RuntimeException('Fase invàlida.');
            hpcSaveState($home,$state); return $state;
        });
        hpcJson(['ok'=>true,'state'=>$state]);
    }
    if ($action==='apply_start') {
        $state=hpcWithLock($home,static function() use ($home,$auditHome,$root):array {
            $state=hpcLoadState($home);
            if ($state===null || $state['stage']!=='READY') throw new RuntimeException('Abans cal un PREVIEW acabat.');
            $phrase=(string)($_POST['confirmation']??'');
            if (!hash_equals('APPLY '.$state['run_id'],$phrase)) throw new RuntimeException('Confirmació literal incorrecta.');
            $actor=trim((string)($_POST['actor']??''));
            if (!preg_match('/^[a-zA-Z0-9_.@-]{3,80}$/D',$actor)) throw new RuntimeException('Identificador d\'operador invàlid (3–80 caràcters).');
            $audit=hpcAudit($auditHome,(string)$state['audit_run_id']);
            if ($audit['size']!==(int)$state['audit_bytes']) throw new RuntimeException('Manifest d\'auditoria diferent.');
            $dir=hpcRunDir($home,$state);
            if ((int)($state['eligible_bytes']??0)>0) {
                $eligible=$dir.'/eligible.jsonl';
                if (!is_file($eligible) || filesize($eligible)!==(int)$state['eligible_bytes'] ||
                    !hash_equals((string)$state['eligible_hash'], (string)hash_file('sha256',$eligible))) {
                    throw new RuntimeException('Manifest PREVIEW alterat.');
                }
            }
            hpcRuntime($root);
            $state['actor_id']=$actor; $state['stage']='APPLYING'; $state['apply_started_at_utc']=gmdate('c');
            $state['updated_at_utc']=gmdate('c'); hpcSaveState($home,$state); return $state;
        });
        hpcJson(['ok'=>true,'state'=>$state]);
    }
    if (isset($_GET['download'])) {
        $state=hpcLoadState($home); if ($state===null) throw new RuntimeException('No existeix cap procés.');
        $what=(string)$_GET['download'];
        if ($what==='resum') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="hpc-rebut-resum.json"');
            echo json_encode($state,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR); exit;
        }
        $allow=['eligible','already_verified','blocked','apply','errors'];
        if (!in_array($what,$allow,true)) throw new RuntimeException('Descàrrega no permesa.');
        $file=hpcRunDir($home,$state).'/'.$what.'.jsonl';
        header('Content-Type: application/x-ndjson');
        header('Content-Disposition: attachment; filename="hpc-'.$what.'.jsonl"');
        if (is_file($file)) readfile($file); exit;
    }
} catch(Throwable $e) {
    if ($action!=='' || isset($_GET['download'])) hpcJson(['ok'=>false,'error'=>$e->getMessage()],409);
    http_response_code(409); echo '<pre>'.hpcE($e->getMessage()).'</pre>'; exit;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PrisMa · Custòdia PDF històrics SIF DEV</title><style>
body{font:16px/1.5 system-ui,sans-serif;max-width:960px;margin:25px auto;padding:15px;background:#f4f7fa;color:#17233b}main{background:white;border:1px solid #ddd;border-radius:12px;padding:24px}button,a,input{font:inherit;padding:8px;margin:3px}button{cursor:pointer}button:disabled{opacity:.4}input{max-width:100%}pre{white-space:pre-wrap;word-break:break-word;background:#eff3f8;padding:15px;font-size:12px}small{color:#516072}.warning{border-left:4px solid #b65d16;padding:10px;background:#fff7ed}a{display:inline-block}
</style></head><body><main><h1>Custòdia dels PDF històrics · SIF DEV</h1>
<p>La PREVIEW comprova els candidats de l'auditoria acabada. L'APPLY és separat i només registra còpies canòniques verificades a <code>factura_documents</code> utilitzant el servei del SIF.</p>
<p class="warning"><strong>Si encara s'estan pujant PDF, NO facis APPLY.</strong> Acaba la pujada, executa una auditoria NOVA fins a DONE i després prepara la PREVIEW definitiva. L'APPLY s'atura al primer conflicte o error.</p>
<button id="prepare">Nova PREVIEW</button> <button id="continue">Continuar PREVIEW/APPLY en curs</button> <button id="pause">Pausar automatització</button><p id="message"></p><pre id="state">Carregant...</pre>
<div id="apply" hidden><h2>Autorització explícita d'APPLY</h2><p>Després de comprovar el resum i els casos bloquejats, escriu la frase exacta indicada i el teu identificador d'operador.</p><label>Operador <input id="actor" placeholder="meriem_developer" autocomplete="off"></label><p><label>Confirmació <input id="confirmation" size="38" autocomplete="off"></label></p><button id="applyStart">Iniciar APPLY</button></div>
<div><a href="?download=resum">Resum</a><a href="?download=eligible">Elegibles PREVIEW</a><a href="?download=blocked">Bloquejats</a><a href="?download=already_verified">Ja verificats</a><a href="?download=apply">Rebuts d'APPLY</a><a href="?download=errors">Errors</a></div>
<small>NO emet factures noves, NO toca AEAT, NO reemplaça els originals i NO actualitza taules econòmiques. Requereix postflight global amb una nova auditoria després d'APPLY.</small>
</main><script>
const csrf=<?=json_encode($csrf)?>;let loopActive=false;
const pre=document.querySelector('#state'), message=document.querySelector('#message'), apply=document.querySelector('#apply');
async function req(action,extras={}){const body=new URLSearchParams({action,csrf,...extras});const response=await fetch(location.pathname,{method:'POST',credentials:'same-origin',body});const raw=await response.text();let data;try{data=JSON.parse(raw)}catch{throw Error(raw.slice(0,500))}if(!response.ok||!data.ok)throw Error(data.error||'HTTP '+response.status);return data.state}
function draw(s){pre.textContent=s?JSON.stringify({fase:s.stage,procés:s.run_id,auditoria:s.audit_run_id,comptadors:s.counts,llegits:s.apply_count,nota:s.note,últim_error:s.last_error,inici:s.started_at_utc,final:s.finished_at_utc},null,2):'Encara no hi ha cap PREVIEW';apply.hidden=!s||s.stage!=='READY';if(s?.stage==='READY')document.querySelector('#confirmation').placeholder='APPLY '+s.run_id}
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
async function run(){if(loopActive)return;loopActive=true;try{let s=await req('status');draw(s);while(loopActive&&s&&['PREVIEW','APPLYING'].includes(s.stage)){s=await req('tick');draw(s);await sleep(140)}if(s?.stage==='STOP_ERROR')message.textContent='APPLY aturat. Descarrega errors i no reintentis a cegues.';else if(s?.stage==='READY')message.textContent='PREVIEW completada. Revisa elegibles i bloquejats abans d\'autoritzar l\'APPLY.';else if(s?.stage==='DONE')message.textContent='APPLY completat. Cal postflight amb una nova auditoria.'}catch(e){message.textContent=e.message}finally{loopActive=false}}
document.querySelector('#prepare').onclick=async()=>{if(!confirm('Crear PREVIEW nova des de l\'última auditoria DONE? Els rebuts previs es conserven.'))return;try{draw(await req('prepare'));await run()}catch(e){message.textContent=e.message}};
document.querySelector('#continue').onclick=run;
document.querySelector('#pause').onclick=()=>{loopActive=false;message.textContent='Pausat al navegador. El checkpoint privat permet reprendre.'};
document.querySelector('#applyStart').onclick=async()=>{const phrase=document.querySelector('#confirmation').value,actor=document.querySelector('#actor').value;if(!confirm('Confirmes que ja han acabat les pujades, has revisat el PREVIEW i vols fer escriptures a sif_dev.factura_documents?'))return;try{draw(await req('apply_start',{confirmation:phrase,actor}));await run()}catch(e){message.textContent=e.message}};
req('status').then(draw).catch(e=>message.textContent=e.message);
</script></body></html>