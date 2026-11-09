<?php
/**
 * PrisMa / VeriFactu - Reconstruccio selectiva de COPIES PDF historiques a DEV.
 * No emet factures ni modifica taules, hash fiscal o AEAT.
 * Desplegament MANUAL a /htdocs/public/tools/; eliminar en tancar migracio.
 * Entrades: auditoria DONE; sif_dev (SIF_DB_*); gestio_dev (SIF_HISTORIC_GESTIO_DEV_*).
 * Sortida: fitxers NOVA CREACIO a private/documents/historic-invoices/YYYY/;
 *          rebuts JSONL privats. Posteriorment usar l'actualitzador de custodia.
 */
declare(strict_types=1);

const HMG_VERSION = 1;
const HMG_PREVIEW_BATCH = 70;
const HMG_GENERATE_BATCH = 3;
const HMG_MIN_FREE_BYTES = 104857600;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; connect-src 'self'; form-action 'self'; base-uri 'none'");
if (PHP_SAPI === 'cli'
    || preg_match('/^pay-dev\.prisma\.cat(?::443)?$/iD', (string)($_SERVER['HTTP_HOST'] ?? '')) !== 1
    || empty($_SERVER['HTTPS']) || strtolower((string)$_SERVER['HTTPS']) === 'off') {
    http_response_code(403); exit('Nomes HTTPS a PAY-DEV.');
}

$project = dirname(__DIR__, 2);
$authFile = $project . '/private/.sif-historic-pdf-audit-auth.sha256';
$auditHome = $project . '/private/evidence/historic-pdf-audit';
$home = $project . '/private/evidence/historic-pdf-missing';
if (!is_file($authFile) || is_link($authFile)) {
    http_response_code(503); exit('Falta la credencial privada de l\'auditor.');
}
$authHash = strtolower(trim((string)file_get_contents($authFile)));
if (preg_match('/^[a-f0-9]{64}$/D', $authHash) !== 1) {
    http_response_code(503); exit('Credencial privada invalida.');
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('SIF_HPDF_MISSING_DEV');
session_set_cookie_params(['lifetime'=>0,'path'=>'/tools/','secure'=>true,
                           'httponly'=>true,'samesite'=>'Strict']);
session_start();
if (empty($_SESSION['hmg_csrf'])) $_SESSION['hmg_csrf'] = bin2hex(random_bytes(24));
$csrf = (string)$_SESSION['hmg_csrf'];
$action = (string)($_POST['action'] ?? '');
if ($action === 'login') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403); exit('CSRF incorrecte.');
    }
    $pw=(string)($_POST['password']??'');
    if (strlen($pw)>250 || !hash_equals($authHash,hash('sha256',$pw))) {
        usleep(300000); http_response_code(403); exit('Credencial incorrecta.');
    }
    session_regenerate_id(true);
    $_SESSION['hmg_ok']=true;
    header('Location: '.($_SERVER['SCRIPT_NAME']??'/tools/sif_historic_pdf_missing_generate_dev.php'),true,303);
    exit;
}
if (($_SESSION['hmg_ok']??false)!==true) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>PrisMa PDF que falten</title>'.
         '<body style="font:17px system-ui;max-width:650px;margin:60px auto">'.
         '<h1>Generacio selectiva de copies historiques DEV</h1>'.
         '<p>Acces restringit. La fase PREVIEW no genera PDF.</p>'.
         '<form method="post"><input type="hidden" name="action" value="login">'.
         '<input type="hidden" name="csrf" value="'.htmlspecialchars($csrf,ENT_QUOTES,'UTF-8').'">'.
         'Contrasenya <input type="password" name="password" required> <button>Entrar</button></form></body></html>';
    exit;
}
session_write_close();
if ($action!=='' && !hash_equals($csrf,(string)($_POST['csrf']??''))) {
    http_response_code(403); exit('CSRF incorrecte.');
}

function hmgJson(array $x,int $status=200):never {
    http_response_code($status);header('Content-Type: application/json; charset=utf-8');
    echo json_encode($x,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);exit;
}
function hmgE(string $s):string {return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function hmgPrivateDir(string $dir,string $public):void {
    if ((!is_dir($dir) && !@mkdir($dir,0700,true)) || is_link($dir))
        throw new RuntimeException('No es pot crear el directori privat.');
    $d=realpath($dir);$p=realpath($public);
    if (!$d || ($p && ($d===$p || str_starts_with($d,$p.'/'))))
        throw new RuntimeException('Directori de rebuts public o invalid.');
}
function hmgLock(string $home,callable $fn):mixed {
    $h=fopen($home.'/.lock','c');
    if (!$h || !flock($h,LOCK_EX|LOCK_NB)) throw new RuntimeException('Un altre lot ja s\'esta executant.');
    try{return $fn();}finally{flock($h,LOCK_UN);fclose($h);}
}
function hmgState(string $home):?array {
    $path=$home.'/state.json';
    if (!is_file($path))return null;
    $x=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    if (!is_array($x) || ($x['version']??null)!==HMG_VERSION || empty($x['run_id']))
        throw new RuntimeException('Checkpoint invalid.');
    return $x;
}
function hmgSave(string $home,array $s):void {
    $tmp=tempnam($home,'.hmg-');if(!$tmp)throw new RuntimeException('No es pot crear checkpoint.');
    try {
        @chmod($tmp,0600);
        $bytes=json_encode($s,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($tmp,$bytes,LOCK_EX)!==strlen($bytes)
            || !rename($tmp,$home.'/state.json'))throw new RuntimeException('No es pot desar checkpoint.');
    } finally {if(is_file($tmp))@unlink($tmp);}
}
function hmgAppend(string $file,array $row):void {
    $txt=json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    if (file_put_contents($file,$txt,FILE_APPEND|LOCK_EX)!==strlen($txt))
        throw new RuntimeException('No es pot desar l\'evidencia privada.');
}
function hmgCount(array &$state,string $key):void {$state['counts'][$key]=(int)($state['counts'][$key]??0)+1;}
function hmgRunDir(string $home,array $state):string {
    $id=(string)$state['run_id'];
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}$/D',$id))throw new RuntimeException('Run ID invalid.');
    $dir=$home.'/'.$id;
    if (!is_dir($dir)||is_link($dir))throw new RuntimeException('Directori de proces absent.');
    return $dir;
}
/**
 * A SIF, SIF_LEGACY_DB_* es el lector WEB (web_dev), MAI el de gestio_dev.
 * Per reconstruir factures historiques cal una connexio independent i explicita,
 * limitada a SELECT, configurada al runtime privat de PAY-DEV.
 */
/**
 * Diagnosi PDO segura: no exposar mai l'error original, el host, el DSN,
 * les credencials ni la configuracio del servidor.
 */
function hmgGestioDevDiagnostic(PDOException $e, string $etapa):string {
    $info=is_array($e->errorInfo??null)?$e->errorInfo:[];
    $sqlstate=strtoupper(trim((string)($info[0]??$e->getCode())));
    if(preg_match('/^[A-Z0-9]{5}$/D',$sqlstate)!==1)$sqlstate='00000';
    $raw=$info[1]??null;
    $mysql=(is_int($raw)||(is_string($raw)&&ctype_digit($raw)))?(int)$raw:0;
    if($mysql===0 && preg_match('/\[(\d{3,5})\]/',(string)$e->getMessage(),$m)===1)
        $mysql=(int)$m[1];
    $classe=match($mysql) {
        1045=>'USUARI_CONTRASENYA_O_HOST_NO_AUTORITZAT',
        1044=>'SENSE_PERMIS_BASE_GESTIO_DEV',
        1049=>'BASE_GESTIO_DEV_INEXISTENT_EN_AQUEST_MYSQL',
        1142,1143=>'SENSE_PERMIS_SELECT_FACTURES',
        1146=>'TAULA_FACTURES_INEXISTENT',
        2002,2003=>'SERVIDOR_MYSQL_INACCESSIBLE',
        2005=>'HOST_MYSQL_NO_ES_POT_RESOLDRE',
        1040,1203=>'LIMIT_CONNEXIONS_MYSQL',
        2054=>'PLUGIN_AUTENTICACIO_INCOMPATIBLE',
        default=>match($sqlstate) {
            '28000'=>'AUTENTICACIO_DENEGADA',
            '42S02'=>'TAULA_INEXISTENT',
            '08S01'=>'CONNEXIO_INTERRUMPDA',
            default=>'ERROR_MYSQL_NO_CLASSIFICAT',
        },
    };
    return sprintf('GESTIO_DEV_%s | etapa=%s | mysql=%d | sqlstate=%s. '
        .'Cap lot iniciat. No modifiquis SIF_LEGACY_DB_* (web_dev).',
        $classe,$etapa,$mysql,$sqlstate);
}

/**
 * SIF_LEGACY_DB_* apunta a web_dev. Gestio DEV requereix un usuari de lectura.
 */
function hmgGestioDevConnection():PDO {
    $dsn=trim((string)(getenv('SIF_HISTORIC_GESTIO_DEV_DSN') ?: ''));
    $user=trim((string)(getenv('SIF_HISTORIC_GESTIO_DEV_USER') ?: ''));
    $password=getenv('SIF_HISTORIC_GESTIO_DEV_PASSWORD');
    if($dsn==='' || $user==='' || !is_string($password) || $password==='') {
        throw new RuntimeException(
            'Falta connexio Gestio DEV: configura SIF_HISTORIC_GESTIO_DEV_DSN, '.
            'SIF_HISTORIC_GESTIO_DEV_USER i SIF_HISTORIC_GESTIO_DEV_PASSWORD '.
            'al runtime privat de PAY-DEV. No modifiquis SIF_LEGACY_DB_* (web_dev).'
        );
    }
    if(!str_starts_with(strtolower($dsn),'mysql:')) {
        throw new RuntimeException('DSN Gestio DEV invalid: cal PDO mysql.');
    }
    preg_match_all('/(?:^|;)\s*dbname\s*=\s*([^;]+)(?=;|$)/i',substr($dsn,6),$matches);
    if(count($matches[1]??[])!==1 || trim((string)$matches[1][0])!=='gestio_dev') {
        throw new RuntimeException("Connexio no segura: el DSN historic ha d'apuntar exclusivament a gestio_dev.");
    }
    $etapa='CONNECTAR';
    try {
        $db=new PDO($dsn,$user,$password,[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,
        ]);
        $etapa='VERIFICAR_BASE';
        if($db->query('SELECT DATABASE()')->fetchColumn()!=='gestio_dev') {
            throw new RuntimeException('Connexio no segura: DATABASE() no es gestio_dev.');
        }
        $etapa='LLEGIR_FACTURES';
        $db->query('SELECT 1 FROM factures LIMIT 1');
    } catch(PDOException $e) {
        throw new RuntimeException(hmgGestioDevDiagnostic($e,$etapa));
    }
    return $db;
}
/**
 * Carrega un Dompdf complet (amb les dependencies) des de la carpeta privada.
 * Accepta el SIF_DOMPDF_AUTOLOAD del runtime SIF; si no n'hi ha, prova els
 * punts d'instal.lacio privats habituals. Mai no carrega code remot.
 */
function hmgLoadDompdf(string $project,string $base,string $configured):void {
    if(class_exists(\Dompdf\Dompdf::class))return;
    $configured=trim($configured);
    if($configured!==''){
        $absolute=str_starts_with($configured,'/') || preg_match('~^[A-Za-z]:[\\\\/]~',$configured)===1;
        $loaders=$absolute?[$configured]:[
            $project.'/'.ltrim($configured,'/'),
            $base.'/'.ltrim($configured,'/'),
        ];
    }else{
        $loaders=[
            $project.'/private/vendor/dompdf/autoload.inc.php',
            $project.'/private/vendor/autoload.php',
            $project.'/private/vendor/dompdf/vendor/autoload.php',
            $base.'/vendor/autoload.php',
            $project.'/vendor/autoload.php',
        ];
    }
    $seen=false;
    foreach(array_unique($loaders) as $loader){
        if(!is_file($loader))continue;
        $seen=true;
        $resolved=realpath($loader);$public=realpath($project.'/public');
        if(!$resolved||($public&&($resolved===$public||str_starts_with($resolved,$public.'/'))))
            throw new RuntimeException('DOMPDF_LOADER_PUBLIC_O_INVALID: instal.la el motor fora de public/.');
        if(!is_readable($loader))
            throw new RuntimeException('DOMPDF_AUTOLOAD_NO_LLEGIBLE: revisa permisos del fitxer privat.');
        try{
            require_once $loader;
            if(class_exists(\Dompdf\Dompdf::class))return;
        }catch(Throwable $e){
            throw new RuntimeException('DOMPDF_DEPENDENCIES_INVALIDES: falta alguna llibreria o falla el carregador privat.');
        }
    }
    if($configured!==''&&!$seen)
        throw new RuntimeException('DOMPDF_AUTOLOAD_NO_TROBAT: comprova SIF_DOMPDF_AUTOLOAD al runtime privat.');
    if($seen)
        throw new RuntimeException('DOMPDF_AUTOLOAD_SENSE_CLASSE: puja la distribucio COMPLETA, inclosa la carpeta vendor/.');
    throw new RuntimeException('DOMPDF_NO_INSTAL_LAT: puja el ZIP oficial empaquetat a private/vendor/dompdf/ (autoload.inc.php i vendor/).');
}
/**
 * Prova un PDF sintetic nomes en memoria abans d'activar GENERAR.
 * No toca originals, fitxers fiscals ni dades de BD.
 */
function hmgTestDompdfRender():void {
    try{
        $o=new \Dompdf\Options();$o->set('isRemoteEnabled',false);
        $d=new \Dompdf\Dompdf($o);
        $d->setPaper('A4','portrait');
        $d->loadHtml('<!doctype html><html><body><p>PrisMa · prova privada Dompdf</p></body></html>','UTF-8');
        $d->render();$pdf=$d->output();
        if(!is_string($pdf)||strlen($pdf)<100||substr($pdf,0,5)!=='%PDF-')
            throw new RuntimeException('format invalid');
    }catch(Throwable $e){
        throw new RuntimeException('DOMPDF_RENDER_TEST_FAILED: el carregador hi es, pero no pot crear un PDF de prova en memoria.');
    }
}
function hmgRuntime(string $project,bool $requirePdfEngine):array {
    foreach ([$project,$project.'/sif'] as $base) {
        if (!is_file($base.'/config/sif.php')||!is_file($base.'/src/autoload.php'))continue;
        require_once $base.'/src/autoload.php';
        $config=require $base.'/config/sif.php';
        $env=strtolower(trim((string)($config['env']??'')));
        if (!in_array($env,['dev','development'],true))throw new RuntimeException('Només SIF_ENV de DEV.');
        $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
        if($sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
            throw new RuntimeException("Connexio no segura: SIF ha d'apuntar a sif_dev.");
        $sif->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
        $legacy=hmgGestioDevConnection();
        $docRoot=realpath((string)($config['documents']['root']??''));
        $public=realpath($project.'/public');
        if (!$docRoot || !is_dir($docRoot) || is_link($docRoot)
            || ($public && ($docRoot===$public||str_starts_with($docRoot,$public.'/'))))
            throw new RuntimeException('SIF_DOCUMENT_ROOT no es privat o no existeix.');
        if ($requirePdfEngine) hmgLoadDompdf($project,$base,(string)($config['documents']['dompdf_autoload']??''));
        return [$sif,$legacy,$docRoot];
    }
    throw new RuntimeException('Runtime SIF no disponible.');
}
function hmgAudit(string $auditHome,?string $expectedId=null):array {
    $path=$auditHome.'/state.json';
    if (!is_file($path))throw new RuntimeException('Executa l\'auditoria primer.');
    $state=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    if (!is_array($state)||($state['version']??null)!==1||($state['stage']??'')!=='DONE')
        throw new RuntimeException('L\'auditoria no ha acabat a DONE.');
    $id=(string)($state['run_id']??'');
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}$/D',$id)
        || ($expectedId!==null&&!hash_equals($expectedId,$id)))
        throw new RuntimeException('Auditoria canviada: PREVIEW nou obligatori.');
    $file=$auditHome.'/'.$id.'/incidencies.jsonl';
    if(!is_file($file)||is_link($file))throw new RuntimeException('Manifest privat d\'incidencies absent.');
    return ['run_id'=>$id,'file'=>$file,'size'=>(int)filesize($file),
            'hash'=>hash_file('sha256',$file),'finished'=>$state['finished_at_utc']??null];
}
function hmgReadBatch(string $file,int $offset,int $count):array {
    $fh=fopen($file,'rb');if(!$fh||fseek($fh,$offset)!==0)throw new RuntimeException('Manifest il·legible.');
    $rows=[];
    try {
        while(count($rows)<$count && ($line=fgets($fh))!==false) {
            $r=json_decode($line,true,512,JSON_THROW_ON_ERROR);
            if(!is_array($r))throw new RuntimeException('Linia JSONL no valida.');
            $r['_next']=ftell($fh);$rows[]=$r;
        }
        $pos=(int)ftell($fh);$end=feof($fh);
    }finally{fclose($fh);}
    return [$rows,$pos,$end];
}
function hmgNum(string $s):?array {
    if(!preg_match('~^([AR])([0-9]{4})/0*([0-9]{1,10})$~iD',trim($s),$m))return null;
    if((int)$m[3]<1)return null;
    return ['serie'=>strtoupper($m[1]),'year'=>(int)$m[2],'sequence'=>(int)$m[3]];
}
function hmgCents(mixed $v):?int {
    $x=trim((string)$v);
    if(!preg_match('/^(-?)(\d{1,12})(?:[.,](\d{1,2}))?$/D',$x,$m))return null;
    $val=((int)$m[2])*100+(int)str_pad($m[3]??'',2,'0');
    return ($m[1]==='-'?-1:1)*$val;
}
function hmgNif(mixed $s):string {
    return strtoupper(preg_replace('/[\s.\-]+/u','',(string)$s)??(string)$s);
}
function hmgText(mixed $x):string {
    return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function hmgConcept(mixed $x):string {
    $text=(string)$x;
    $text=preg_replace('/<br\s*\/?\s*>/iu',"\n",$text)??$text;
    $text=preg_replace('/<\/(?:p|div|li)>/iu',"\n",$text)??$text;
    $text=html_entity_decode(strip_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8');
    return nl2br(hmgText($text));
}
function hmgDate(string $raw):string {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',substr($raw,0,10));
    if(!$d || $d->format('Y-m-d')!==substr($raw,0,10))throw new RuntimeException('DATA_HISTORICA_INVALIDA');
    return $d->format('d/m/Y');
}
function hmgVerify(PDO $sif,PDO $legacy,string $docRoot,array $candidate):array {
    if(($candidate['estat_auditoria']??'')!=='SENSE_PDF_A_LES_RUTES_EXPLORADES'
      ||(int)($candidate['fitxers_indexats']??-1)!==0
      ||(int)($candidate['documents_pdf_sif']??-1)!==0)
      throw new RuntimeException('NO_ES_CAS_SENSE_PDF_NET');
    $uuid=strtolower(trim((string)($candidate['uuid']??'')));
    if(preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$uuid)!==1)
       throw new RuntimeException('UUID_INVALID');
    $nr=hmgNum((string)($candidate['numero']??''));
    if($nr===null || !in_array($nr['serie'],['A','R'],true))
       throw new RuntimeException('SERIE_SENSE_GENERADOR_AUTORITZAT');
    $year=$nr['year'];
    if($year<2015 || $year>2026)throw new RuntimeException('ANY_FORA_ABAST');
    $stmt=$sif->prepare('SELECT * FROM factura WHERE BINARY UUID_FACTURA = BINARY ? LIMIT 2');
    $stmt->execute([$uuid]);$matches=$stmt->fetchAll();
    if(count($matches)!==1)throw new RuntimeException('FACTURA_SIF_NO_UNICA');
    $inv=$matches[0];
    if(strtoupper((string)$inv['ESTAT_FACTURA'])!=='HISTORICAL'
      ||strtoupper((string)$inv['ESTAT_AEAT'])!=='NO_VERIFACTU')
      throw new RuntimeException('FACTURA_NO_HISTORICA');
    if((string)$inv['NUM_VISIBLE']!==(string)$candidate['numero']
      ||strtoupper((string)$inv['TIPUS_SERIE'])!==$nr['serie']
      ||(int)$inv['ANY_FACT']!==$year ||(int)$inv['NUM_SEQ']!==$nr['sequence'])
      throw new RuntimeException('IDENTITAT_SIF_NO_COINCIDEIX');
    $stmt=$sif->prepare("SELECT ID FROM factura_documents WHERE BINARY UUID_FACTURA=BINARY ? AND TIPUS='PDF' LIMIT 2");
    $stmt->execute([$uuid]);if($stmt->fetchAll())throw new RuntimeException('DOCUMENT_PDF_JA_REGISTRAT');
    $stmt=$sif->prepare("SELECT SOURCE_ID, IDEMPOTENCY_KEY FROM historical_invoice_legacy_coverage WHERE BINARY UUID_FACTURA=BINARY ? AND SOURCE_TYPE='HISTORIC_WEB_FACTURES' LIMIT 2");
    $stmt->execute([$uuid]);$claims=$stmt->fetchAll();
    if(count($claims)!==1 || (int)$claims[0]['SOURCE_ID']<=0)
      throw new RuntimeException('COVERAGE_HISTORICA_NO_UNICA');
    if((string)$claims[0]['IDEMPOTENCY_KEY']!==(string)$inv['IDEMPOTENCY_KEY'])
      throw new RuntimeException('IDEMPOTENCY_NO_COINCIDEIX');
    $legacyId=(int)$claims[0]['SOURCE_ID'];
    $stmt=$sif->prepare("SELECT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? LIMIT 2");
    $stmt->execute([$legacyId]);$rels=$stmt->fetchAll();
    if(count($rels)!==1 || strtolower((string)$rels[0]['UUID_FACTURA'])!==$uuid)
      throw new RuntimeException('RELACIO_FACTURA_HISTORICA_NO_UNICA');
    $stmt=$legacy->prepare('SELECT * FROM factures WHERE id = ? LIMIT 2');
    $stmt->execute([$legacyId]);$legacyRows=$stmt->fetchAll();
    if(count($legacyRows)!==1)throw new RuntimeException('FACTURA_GESTIO_ABSENT_O_DUPLICADA');
    $f=$legacyRows[0];
    if(trim((string)($f['num']??''))!==(string)$inv['NUM_VISIBLE']
       ||strtoupper(trim((string)($f['tipus']??'')))!==$nr['serie']
       ||(int)($f['any']??0)!==$year ||(int)($f['ordre']??0)!==$nr['sequence'])
       throw new RuntimeException('NUMERO_GESTIO_NO_COINCIDEIX');
    if(substr((string)$f['data'],0,10)!==substr((string)$inv['DATA_EMISSIO'],0,10))
       throw new RuntimeException('DATA_NO_COINCIDEIX');
    if(hmgCents($f['import']??'')===null
       ||hmgCents($f['import'])!==hmgCents($inv['TOTAL']))
       throw new RuntimeException('IMPORT_NO_COINCIDEIX');
    if(hmgNif($f['cif']??'')!==hmgNif($inv['BILLING_NIF_CIF']??''))
       throw new RuntimeException('NIF_DESTINATARI_NO_COINCIDEIX');
    if(hmgNif($inv['EMISSOR_NIF']??'')!=='G17881988'
      ||strtoupper((string)($inv['IVA_REGIM']??''))!=='EXEMPT'
      ||hmgCents($inv['IVA_IMPORT']??'')!==0)
      throw new RuntimeException('PLANTILLA_EXEMPCIO_O_EMISSOR_INCOMPATIBLE');
    // Les rectificatives R necessiten una factura d'origen unica i comprovable.
    if($nr['serie']==='R'){
       $stmt=$sif->prepare('SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE BINARY UUID_FACTURA_RECTIFICATIVA=BINARY ? LIMIT 3');
       $stmt->execute([$uuid]);$rect=$stmt->fetchAll();
       if(count($rect)!==1)throw new RuntimeException('R_RECTIFICACIO_ABSENT_O_AMBIGUA');
       $original=strtolower(trim((string)$rect[0]['UUID_FACTURA_RECTIFICADA']));
       if($original===$uuid || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$original)!==1)
           throw new RuntimeException('R_FACTURA_ORIGINAL_INVALIDA');
       $stmt=$sif->prepare('SELECT UUID_FACTURA FROM factura WHERE BINARY UUID_FACTURA = BINARY ? LIMIT 2');
       $stmt->execute([$original]);if(count($stmt->fetchAll())!==1)
           throw new RuntimeException('R_FACTURA_ORIGINAL_NO_EXISTEIX_AL_SIF');
    }
    if(trim((string)($f['rao']??''))==='' || trim((string)($f['cif']??''))===''
      || (trim((string)($f['concepte1']??''))==='' && trim((string)($f['concepte2']??''))===''))
      throw new RuntimeException('DESTINATARI_O_CONCEPTES_INCOMPLETS');
    // Les factures electròniques originals s'han de recuperar, no simular.
    if((int)($f['E_FACT']??0)===1)throw new RuntimeException('E_FACT_RECUPERAR_ORIGINAL');
    $normalized=static function(string $s):string {return mb_strtoupper(trim(preg_replace('/\s+/u',' ',$s)??$s),'UTF-8');};
    if(!function_exists('mb_strtoupper')
       ||$normalized((string)($f['rao']??''))!==$normalized((string)($inv['BILLING_NOM_RAO']??'')))
       throw new RuntimeException('RAO_SOCIAL_NO_COINCIDEIX');
    $prefix=sprintf('%s%d-%d_', $nr['serie'],$year,$nr['sequence']);
    $file=$prefix.$uuid.'.pdf';
    $dir=$docRoot.'/historic-invoices/'.$year;
    $expected=$dir.'/'.$file;
    // Si el PDF ha arribat despres de l'auditoria, NO es reconstrueix.
    if(is_file($expected)||is_link($expected))throw new RuntimeException('PDF_JA_EXISTEIX');
    foreach(glob($docRoot.'/historic-invoices/*/*_'.$uuid.'.pdf')?:[] as $found)
        if(is_file($found)||is_link($found))throw new RuntimeException('PDF_JA_APAREGUT_EN_UN_ALTRE_ANY');
    return ['uuid'=>$uuid,'numero'=>(string)$inv['NUM_VISIBLE'],'year'=>$year,'series'=>$nr['serie'],
      'relative'=>'historic-invoices/'.$year.'/'.$file,'legacy_id'=>$legacyId,
      'legacy_hash'=>hash('sha256',json_encode($f,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR)),
      'invoice_hash'=>hash('sha256',json_encode([
        $inv['UUID_FACTURA'],$inv['NUM_VISIBLE'],$inv['DATA_EMISSIO'],$inv['TOTAL'],
        $inv['BILLING_NIF_CIF'],$inv['EMISSOR_NIF'],$inv['ESTAT_FACTURA'],$inv['ESTAT_AEAT']],JSON_THROW_ON_ERROR)),
      'legacy'=>$f];
}
function hmgPdf(array $f):string {
    $num=hmgText($f['num']??'');$data=hmgDate((string)($f['data']??''));
    $nom=hmgText($f['rao']??'');$nif=hmgText($f['cif']??'');
    $address=hmgText($f['adreca']??'');
    $post=hmgText(trim((string)($f['cp']??'').' '.(string)($f['poblacio']??'')));
    $concept1=hmgConcept($f['concepte1']??'');$concept2=hmgConcept($f['concepte2']??'');
    $euros=number_format(hmgCents($f['import']??'')/100,2,',','.').' €';
    $amount=hmgText($euros);
    $html='<!doctype html><html lang="ca"><head><meta charset="UTF-8"><style>'.
      'body{font:13px DejaVu Sans,Arial,sans-serif;margin:30px;color:#25334b}'.
      '.heading{color:#5577b3;font-weight:bold;font-size:15px;margin-bottom:15px}'.
      '.label{color:#5577b3;font-weight:bold}table{border-collapse:collapse;width:100%}'.
      'th,td{border:1px solid #8094b2;padding:12px;vertical-align:top}th{background:#edf3fb}'.
      '.note{font-size:10px;margin-top:30px}.footer{font-size:11px;text-align:center;margin-top:55px}'.
      '</style></head><body><div class="heading">PrisMa · CÒPIA RECONSTRUÏDA D\'UNA FACTURA HISTÒRICA</div>'.
      '<p><span class="label">Número:</span> '.$num.' &nbsp; <span class="label">Data original:</span> '.$data.'</p>'.
      '<p><strong>'.$nom.'</strong><br>'.$nif.'<br>'.$address.'<br>'.$post.'</p>'.
      '<table><tr><th>CONCEPTE</th><th style="width:22%">IMPORT</th></tr>'.
      '<tr><td style="height:220px">'.$concept1.'<p>'.$concept2.'</p></td><td>'.$amount.'</td></tr>'.
      '<tr><td><strong>TOTAL</strong></td><td><strong>'.$amount.'</strong></td></tr></table>'.
      '<p class="note">Factura exempta d\'IVA d\'acord amb l\'article 20.Uno.9 de la Llei 37/1992. '.
      'Aquest document és una còpia reconstruïda a DEV a partir dels registres històrics; '.
      'no és un nou registre d\'emissió fiscal ni un original electrònic recuperat.</p>'.
      '<div class="footer">Associació per al Desenvolupament Infantil i Familiar PrisMa · G17881988</div>'.
      '</body></html>';
    $o=new \Dompdf\Options();$o->set('isRemoteEnabled',false);
    $dompdf=new \Dompdf\Dompdf($o);$dompdf->setPaper('A4','portrait');
    $dompdf->loadHtml($html,'UTF-8');$dompdf->render();
    $pdf=$dompdf->output();
    if(!is_string($pdf)||strlen($pdf)<1000||substr($pdf,0,5)!=='%PDF-')
      throw new RuntimeException('DOMPDF_RESULTAT_INVALID');
    return $pdf;
}
function hmgPersist(string $root,string $relative,string $pdf):array {
    $dest=$root.'/'.$relative;$dir=dirname($dest);
    $rootReal=realpath($root);
    if(!$rootReal||is_link($root.'/historic-invoices'))throw new RuntimeException('ARREL_DOCUMENTAL_INVALIDA');
    if(!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir))
      throw new RuntimeException('NO_PUC_CREAR_CARPETA_ANY');
    $dirReal=realpath($dir);
    if(!$dirReal || is_link($dir) || !str_starts_with($dirReal,$rootReal.'/historic-invoices/'))
      throw new RuntimeException('RUTA_DOCUMENTAL_FORA_CUSTODIA');
    if(is_file($dest)||is_link($dest))throw new RuntimeException('PDF_APAREGUT_ABANS_D_ESCRIURE');
    $free=disk_free_space($dirReal);
    if($free===false || $free<HMG_MIN_FREE_BYTES+2*strlen($pdf))
       throw new RuntimeException('ESPAI_LLIURE_INSUFICIENT');
    $tmp=tempnam($dirReal,'.hmg-');if(!$tmp)throw new RuntimeException('NO_TEMPORAL_PDF');
    try {
        @chmod($tmp,0600);
        if(file_put_contents($tmp,$pdf,LOCK_EX)!==strlen($pdf))
            throw new RuntimeException('ERROR_ESCRIURE_PDF_TEMPORAL');
        if(hash_file('sha256',$tmp)!==hash('sha256',$pdf))throw new RuntimeException('HASH_TEMPORAL_DIFERENT');
        // Link dur atomic: mai substitueix un fitxer pujat concurrentment.
        if(!@link($tmp,$dest))throw new RuntimeException('PDF_APAREGUT_O_LINK_ATOMIC_NO_DISPONIBLE');
    }finally{if(is_file($tmp))@unlink($tmp);}
    @chmod($dest,0600);
    $hash=hash_file('sha256',$dest);
    if($hash!==hash('sha256',$pdf))throw new RuntimeException('POSTCHECK_HASH_DIFERENT_NO_CONTINUAR');
    return ['relative'=>$relative,'sha256'=>$hash,'bytes'=>strlen($pdf)];
}
function hmgPreviewTick(PDO $sif,PDO $legacy,string $docRoot,string $home,string $auditHome,array &$state):void {
    $audit=hmgAudit($auditHome,(string)$state['audit_run_id']);
    if($audit['size']!==(int)$state['audit_size']||!hash_equals((string)$state['audit_hash'],(string)$audit['hash']))
      throw new RuntimeException('MANIFEST_AUDITORIA_ALTERAT_REPETIR_PREVIEW');
    $run=hmgRunDir($home,$state);
    [$rows,$next,$end]=hmgReadBatch($audit['file'],(int)$state['preview_offset'],HMG_PREVIEW_BATCH);
    foreach($rows as $row) {
        hmgCount($state,'incidencies_examinades');
        if(($row['estat_auditoria']??'')==='SENSE_PDF_A_LES_RUTES_EXPLORADES') {
            hmgCount($state,'sense_pdf_candidats');
            try{
                $candidate=hmgVerify($sif,$legacy,$docRoot,$row);
                unset($candidate['legacy']);
                hmgAppend($run.'/elegibles.jsonl',$candidate);
                hmgCount($state,'elegibles');
            }catch(Throwable $e){
                hmgAppend($run.'/bloquejats.jsonl',['uuid'=>$row['uuid']??null,
                  'numero'=>$row['numero']??null,'motiu'=>$e->getMessage()]);
                hmgCount($state,'bloquejats');
            }
        }
        $state['preview_offset']=(int)$row['_next'];hmgSave($home,$state);
    }
    $state['preview_offset']=$next;
    if($end){$state['stage']='READY';$state['preview_finished_at_utc']=gmdate('c');
       $elegible=$run.'/elegibles.jsonl';
       $state['elegibles_bytes']=is_file($elegible)?(int)filesize($elegible):0;
       $state['elegibles_hash']=is_file($elegible)?hash_file('sha256',$elegible):hash('sha256','');
    }
}
function hmgGenerateTick(PDO $sif,PDO $legacy,string $docRoot,string $home,string $auditHome,array &$state):void {
    $audit=hmgAudit($auditHome,(string)$state['audit_run_id']);
    if($audit['size']!==(int)$state['audit_size']||!hash_equals((string)$audit['hash'],(string)$state['audit_hash']))
        throw new RuntimeException('AUDITORIA_CANVIADA_ABANS_GENERAR');
    $run=hmgRunDir($home,$state);$manifest=$run.'/elegibles.jsonl';
    if(!is_file($manifest)){
       if((int)$state['elegibles_bytes']!==0)throw new RuntimeException('MANIFEST_ELEGIBLES_ABSENT');
       $state['stage']='DONE';$state['finished_at_utc']=gmdate('c');return;
    }
    if(filesize($manifest)!==(int)$state['elegibles_bytes']
        ||!hash_equals((string)$state['elegibles_hash'],hash_file('sha256',$manifest)))
        throw new RuntimeException('MANIFEST_ELEGIBLES_MODIFICAT');
    [$rows,$next,$end]=hmgReadBatch($manifest,(int)$state['generate_offset'],HMG_GENERATE_BATCH);
    foreach($rows as $row){
      $uuid=(string)($row['uuid']??'');
      try{
        // Torna a validar la font i la inexistencia del PDF en el moment d'escriure.
        $fresh=['uuid'=>$uuid,'numero'=>$row['numero']??'',
            'estat_auditoria'=>'SENSE_PDF_A_LES_RUTES_EXPLORADES',
            'fitxers_indexats'=>0,'documents_pdf_sif'=>0];
        $v=hmgVerify($sif,$legacy,$docRoot,$fresh);
        if($v['relative']!==$row['relative'] || $v['legacy_id']!==$row['legacy_id']
            ||!hash_equals($v['legacy_hash'],(string)$row['legacy_hash'])
            ||!hash_equals($v['invoice_hash'],(string)$row['invoice_hash']))
            throw new RuntimeException('FONT_HA_CANVIAT_DESPRES_PREVIEW');
        $pdf=hmgPdf($v['legacy']);
        $done=hmgPersist($docRoot,$v['relative'],$pdf);
        hmgAppend($run.'/generats.jsonl',['uuid'=>$uuid,'numero'=>$v['numero'],
           'legacy_id'=>$v['legacy_id'],'path'=>$done['relative'],
           'sha256'=>$done['sha256'],'bytes'=>$done['bytes'],'at_utc'=>gmdate('c')]);
        hmgCount($state,'generats_postcheck_ok');
      }catch(Throwable $e){
        // Si un arxiu ha aparegut despres de l'auditoria, es deixa intacte i es continua.
        if(in_array($e->getMessage(),['PDF_JA_EXISTEIX','PDF_JA_APAREGUT_EN_UN_ALTRE_ANY','DOCUMENT_PDF_JA_REGISTRAT'],true)){
           hmgAppend($run.'/omessos.jsonl',['uuid'=>$uuid,'motiu'=>$e->getMessage()]);
           hmgCount($state,'omessos_ja_existien');
        }else{
           $state['stage']='STOP_ERROR';$state['last_error']='Aturat a '.$uuid.': '.$e->getMessage();
           hmgAppend($run.'/errors.jsonl',['uuid'=>$uuid,'motiu'=>$e->getMessage(),
               'nota'=>'No reintentar automàticament sense inspeccio del PDF/BD']);
           hmgCount($state,'errors');hmgSave($home,$state);return;
        }
      }
      $state['generate_offset']=(int)$row['_next'];hmgSave($home,$state);
    }
    $state['generate_offset']=$next;
    if($end){$state['stage']='DONE';$state['finished_at_utc']=gmdate('c');}
}

try {
    hmgPrivateDir($home,$project.'/public');
    if($action==='status')hmgJson(['ok'=>true,'state'=>hmgState($home)]);
    if($action==='prepare'){
       $state=hmgLock($home,static function()use($project,$home,$auditHome):array{
          hmgRuntime($project,false);$audit=hmgAudit($auditHome);
          $id=gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
          if(!mkdir($home.'/'.$id,0700))throw new RuntimeException('No puc crear lot.');
          $s=['version'=>HMG_VERSION,'run_id'=>$id,'audit_run_id'=>$audit['run_id'],
              'audit_size'=>$audit['size'],'audit_hash'=>$audit['hash'],
              'stage'=>'PREVIEW','counts'=>[],'preview_offset'=>0,'generate_offset'=>0,
              'created_at_utc'=>gmdate('c'),'finished_at_utc'=>null,
              'note'=>'Només copies reconstruïdes A/R. Sèrie D i E_FACT bloquejats. Cap INSERT/UPDATE.'];
          hmgSave($home,$s);return $s;
       });hmgJson(['ok'=>true,'state'=>$state]);
    }
    if($action==='tick'){
       $state=hmgLock($home,static function()use($project,$home,$auditHome):array{
         $s=hmgState($home);if(!$s)throw new RuntimeException('PREVIEW obligatoria.');
         if(in_array($s['stage'],['READY','DONE','STOP_ERROR'],true))return $s;
         [$db,$legacy,$docs]=hmgRuntime($project,$s['stage']==='GENERATING');
         if($s['stage']==='PREVIEW')hmgPreviewTick($db,$legacy,$docs,$home,$auditHome,$s);
         elseif($s['stage']==='GENERATING')hmgGenerateTick($db,$legacy,$docs,$home,$auditHome,$s);
         else throw new RuntimeException('Estat desconegut.');
         hmgSave($home,$s);return $s;
       });hmgJson(['ok'=>true,'state'=>$state]);
    }
    if($action==='pdf_check'){
       hmgRuntime($project,true);hmgTestDompdfRender();
       hmgJson(['ok'=>true,'state'=>hmgState($home),'diagnostic'=>'DOMPDF_OK_PDF_EN_MEMORIA']);
    }
    if($action==='generate_start'){
       $state=hmgLock($home,static function()use($project,$home,$auditHome):array{
         $s=hmgState($home);if(!$s||$s['stage']!=='READY')throw new RuntimeException('Cal PREVIEW acabada.');
         $expected='GENERAR '.$s['run_id'].' PUJADA_ACABADA';
         if(!hash_equals($expected,(string)($_POST['confirmation']??'')))
             throw new RuntimeException('Frase de confirmacio incorrecta.');
         hmgRuntime($project,true);hmgTestDompdfRender();
         $audit=hmgAudit($auditHome,(string)$s['audit_run_id']);
         if(!hash_equals((string)$s['audit_hash'],(string)$audit['hash']))
             throw new RuntimeException('Canvi de manifest.');
         $s['stage']='GENERATING';$s['generate_started_at_utc']=gmdate('c');
         hmgSave($home,$s);return $s;
       });hmgJson(['ok'=>true,'state'=>$state]);
    }
    if(isset($_GET['download'])){
       $state=hmgState($home);if(!$state)throw new RuntimeException('No hi ha lots.');
       $what=(string)$_GET['download'];
       if($what==='resum'){
         header('Content-Type: application/json; charset=utf-8');
         header('Content-Disposition: attachment; filename="hmg-rebut-resum.json"');
         echo json_encode($state,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
       }
       $allowed=['elegibles','bloquejats','generats','omessos','errors'];
       if(!in_array($what,$allowed,true))throw new RuntimeException('Descarrega no permesa.');
       $file=hmgRunDir($home,$state).'/'.$what.'.jsonl';
       if(!is_file($file))throw new RuntimeException('Fitxer encara no generat.');
       header('Content-Type: application/x-ndjson; charset=utf-8');
       header('Content-Disposition: attachment; filename="hmg-'.$what.'.jsonl"');
       readfile($file);exit;
    }
    if($action!==''||isset($_GET['download']))hmgJson(['ok'=>false,'error'=>'Accio desconeguda.'],400);
} catch(Throwable $e){hmgJson(['ok'=>false,'error'=>$e->getMessage()],409);}
?>
<!doctype html><html lang="ca"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Generar PDF històrics absents · DEV</title>
<style>body{font:16px system-ui,Arial,sans-serif;background:#f4f6fa;color:#142335;max-width:920px;margin:25px auto;padding:18px}main{background:white;border:1px solid #d9e0e7;border-radius:12px;padding:25px}button,input,a{font:inherit;padding:8px;margin:4px}button{cursor:pointer}pre{white-space:pre-wrap;word-break:break-word;background:#eef2f7;padding:15px;font-size:13px}a{display:inline-block;color:#1654a0}</style></head><body><main>
<h1>PrisMa · Generació de PDF històrics absents</h1>
<p><strong>PREVIEW:</strong> comprova factura Gestió/SIF i si ja hi ha PDF. No genera ni modifica res fiscal.</p>
<p><strong>GENERAR:</strong> només crea còpies reconstruïdes A/R físicament absents, amb nom <code>A2020-123_UUID.pdf</code>. No registra <code>factura_documents</code>; això es fa després amb l'eina de custòdia.</p>
<p><strong>No executar GENERAR fins que acabi la pujada dels arxius i es repeteixi l'auditoria completa.</strong> La sèrie D, E_FACT i divergències queden bloquejades per revisar.</p>
<button id="prepare">Nova PREVIEW</button><button id="checkPdf">Comprovar Dompdf (sense generar)</button><button id="continue">Continuar el lot</button><button id="pause">Pausar</button><p id="message"></p><pre id="state">Comprovant...</pre>
<div id="generate" hidden><p>Després de revisar els elegibles i els bloquejats, confirma literalment que la pujada ha acabat:</p><label>Frase <input id="confirmation" style="width:90%;max-width:600px"></label><button id="generateStart">Iniciar GENERAR</button></div>
<p><a href="?download=resum">Resum</a><a href="?download=elegibles">Elegibles PREVIEW</a><a href="?download=bloquejats">Bloquejats</a><a href="?download=generats">Generats</a><a href="?download=omessos">Omesos</a><a href="?download=errors">Errors</a></p>
<p>En acabar: auditoria nova DONE → PREVIEW de custòdia → APPLY de custòdia amb postflight.</p>
</main><script>
const csrf=<?=json_encode($csrf)?>;let active=false;
const state=document.getElementById('state'), message=document.getElementById('message'), gate=document.getElementById('generate');
async function req(action,more={}){const b=new URLSearchParams({action,csrf,...more});const r=await fetch(location.pathname,{method:'POST',credentials:'same-origin',body:b});const t=await r.text();let x;try{x=JSON.parse(t)}catch{throw Error(t.slice(0,500))}if(!r.ok||!x.ok)throw Error(x.error||'HTTP '+r.status);return x.state}
function draw(s){state.textContent=s?JSON.stringify({fase:s.stage,lot:s.run_id,auditoria:s.audit_run_id,comptadors:s.counts,ultim_error:s.last_error},null,2):'Sense cap lot';gate.hidden=!s||s.stage!=='READY';if(s?.stage==='READY')document.getElementById('confirmation').placeholder='GENERAR '+s.run_id+' PUJADA_ACABADA'}
async function run(){if(active)return;active=true;try{let s=await req('status');draw(s);while(active&&s&&['PREVIEW','GENERATING'].includes(s.stage)){s=await req('tick');draw(s);await new Promise(resolve=>setTimeout(resolve,140))}if(s?.stage==='READY')message.textContent='PREVIEW acabada: revisa els rebuts abans de generar.';else if(s?.stage==='DONE')message.textContent='Generació acabada: torna a executar l\'auditor.';else if(s?.stage==='STOP_ERROR')message.textContent='Aturat per error: comprova rebuts. NO reintentar a cegues.';}catch(e){message.textContent=e.message}finally{active=false}}
document.getElementById('prepare').onclick=async()=>{if(!confirm('Crear una PREVIEW nova des de la darrera auditoria DONE?'))return;try{draw(await req('prepare'));await run()}catch(e){message.textContent=e.message}};
document.getElementById('checkPdf').onclick=async()=>{try{await req('pdf_check');message.textContent='DOMPDF_OK: prova PDF en memoria correcta. No s\'ha creat cap factura ni fitxer.'}catch(e){message.textContent=e.message}};
document.getElementById('continue').onclick=run;
document.getElementById('pause').onclick=()=>{active=false};
document.getElementById('generateStart').onclick=async()=>{if(!confirm('Confirma que tots els PDF existents ja s\'han acabat de pujar i que has revisat els bloquejats.'))return;try{draw(await req('generate_start',{confirmation:document.getElementById('confirmation').value}));await run()}catch(e){message.textContent=e.message}};
req('status').then(draw).catch(e=>{message.textContent=e.message});
</script></body></html>