<?php
declare(strict_types=1);
/** Real source/class resolution in separated WEB and private flat PAY layouts.
 * This runner never instantiates a DB/SMTP client or submits a transaction.
 */
require_once dirname(__DIR__) . '/app/PrismaWebLayout.php';
$web=dirname(__DIR__);
$results=[];
$check=static function(string $name,bool $pass)use(&$results):void{$results[$name]=$pass;};
$check('public-pages-are-real-source',is_file($web.'/public/index.php')
    &&str_contains(file_get_contents($web.'/public/index.php'),'<!DOCTYPE HTML')
    &&!is_file($web.'/public/_web-entrypoint.php')&&!is_file($web.'/app/index.php'));
$checked=0;$missing=[];
foreach(['app','public']as$dir){
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($web.'/'.$dir,FilesystemIterator::SKIP_DOTS));
    foreach($it as$file){
        if($file->getExtension()!=='php')continue;
        $text=file_get_contents($file->getPathname());
        preg_match_all('~\b(?:require|include)(?:_once)?\s+PrismaWebLayout::path\(\s*([\'"])([^\'"\r\n]+)\1\s*\)~',$text,$matches,PREG_SET_ORDER);
        foreach($matches as$m){$checked++;if(!is_file(PrismaWebLayout::path($m[2])))$missing[]=$m[2];}
    }
}
$check('all-literal-runtime-includes-exist',$checked>1400&&$missing===[]);
$check('classes-resolve-under-app',PrismaWebLayout::path('Curs.php')===$web.'/app/Curs.php'
    &&PrismaWebLayout::path('inc/PrismaPayUrls.php')===$web.'/app/inc/PrismaPayUrls.php'
    &&PrismaWebLayout::path('templates/vistes/inputText.php')===$web.'/app/templates/vistes/inputText.php');
$check('public-assets-and-vendor-resolve',PrismaWebLayout::path('ajax/enviarInscripcio.php')===$web.'/public/ajax/enviarInscripcio.php'
    &&PrismaWebLayout::path('regal/dompdf/autoload.inc.php')===$web.'/vendor/dompdf/autoload.inc.php'
    &&PrismaWebLayout::path('vendor/phpmailer/src/PHPMailer.php')===$web.'/vendor/phpmailer/src/PHPMailer.php');
$check('internal-logs-and-sql-outside-public',PrismaWebLayout::path('logsWeb/error-log-web.txt')===$web.'/logsWeb/error-log-web.txt'
    &&PrismaWebLayout::path('database/migrations/example.sql')===$web.'/database/migrations/example.sql');
foreach(['../inc/Foo.php','/etc/passwd','php://input','inc/../../x.php',"inc\\Foo.php","inc/\0Foo.php"]as$bad){
    try{PrismaWebLayout::path($bad);$valid=false;}catch(InvalidArgumentException){$valid=true;}
    $check('reject-unsafe-internal-path-'.count($results),$valid);
}
$base=sys_get_temp_dir().'/prisma-real-layout-'.bin2hex(random_bytes(8));
mkdir($base,0700,true);$flat=$base.'/flat-pay';mkdir($flat,0700);
$remove=static function(string $dir)use(&$remove):void{
    if(!is_dir($dir))return;
    foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS)as$f){if($f->isDir()&&!$f->isLink())$remove($f->getPathname());else unlink($f->getPathname());}
    rmdir($dir);
};
$run=static function(string $script,array$args=[])use($base):array{
    $file=$base.'/case-'.bin2hex(random_bytes(4)).'.php';file_put_contents($file,$script);
    $process=proc_open([PHP_BINARY,$file,...$args],[1=>['pipe','w'],2=>['pipe','w']],$pipes,$base);
    if(!is_resource($process))return[-1,'','PROCESS_UNAVAILABLE'];
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    return[proc_close($process),$out,$err];
};
try{
    // Mirror the same canonical sources to PAY's existing logical paths.
    foreach(['app','public']as$dir){$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($web.'/'.$dir,FilesystemIterator::SKIP_DOTS));foreach($it as$f){
        if(!$f->isFile()||$f->getExtension()!=='php')continue;
        $relative=substr($f->getPathname(),strlen($web.'/'.$dir)+1);$dest=$flat.'/'.$relative;
        if(!is_dir(dirname($dest)))mkdir(dirname($dest),0700,true);copy($f->getPathname(),$dest);
    }}
    $script= <<<'CASE'
<?php
$web=$argv[1];$flat=$argv[2]==='flat';
$before=[getcwd(),get_include_path(),$_SERVER['DOCUMENT_ROOT']??null,$_SERVER['SCRIPT_FILENAME']??null];
require_once $web.($flat?'/PrismaWebLayout.php':'/app/PrismaWebLayout.php');
foreach(['Curs.php','Pack.php','DescompteGrup.php','RegalCurs.php','Template.php','MailSMTP.php','MailSMTPComvive.php','MailSMTPFile.php','Uc108ConfirmationToken.php']as$file)require_once PrismaWebLayout::path($file);
$after=[getcwd(),get_include_path(),$_SERVER['DOCUMENT_ROOT']??null,$_SERVER['SCRIPT_FILENAME']??null];
$ok=$before===$after;
foreach(['Curs','Pack','DescompteGrup','RegalCurs','Template','MailSMTP','MailSMTPComvive','MailSMTPFile','Uc108ConfirmationToken']as$class)$ok=$ok&&class_exists($class,false);
echo json_encode(['ok'=>$ok,'endpoint'=>is_file(PrismaWebLayout::path('ajax/enviarInscripcio.php'))]);
exit($ok?0:1);
CASE;
    foreach([['separated',$web],['flat',$flat]]as[$kind,$dir]){
        [$code,$out,$err]=$run($script,[$dir,$kind]);$data=json_decode($out,true);
        $check($kind.'-real-classes-load-from-unrelated-cwd',$code===0&&$err===''&&($data['ok']??false)===true&&($data['endpoint']??false)===true);
        // Exercise the actual method guard after its real include chain loads.
        $ajax= <<<'CASE'
<?php
$_SERVER['REQUEST_METHOD']='GET';$_SERVER['HTTP_HOST']='web-dev.prisma.cat';
putenv('SIF_ENV=development');
ob_start();require $argv[1];$out=ob_get_clean();
echo json_encode(['status'=>http_response_code(),'response'=>json_decode($out,true)]);
CASE;
        [$code,$out,$err]=$run($ajax,[$dir.($kind==='flat'?'':'/public').'/ajax/uc116-submeter-justificant.php']);$data=json_decode($out,true);
        $check($kind.'-real-ajax-loads-and-rejects-get-before-db',$code===0&&$err===''&&($data['status']??null)===405&&($data['response']['code']??null)==='METHOD_NOT_ALLOWED');
    }
    // Exact public page sources, with only metadata persistence replaced by a
    // marker. Both layouts must render from a CWD unrelated to either webroot.
    $separated=$base.'/separated';
    mkdir($separated.'/app/inc',0700,true);mkdir($separated.'/public',0700,true);
    copy($web.'/app/PrismaWebLayout.php',$separated.'/app/PrismaWebLayout.php');
    copy($web.'/app/inc/PrismaPayUrls.php',$separated.'/app/inc/PrismaPayUrls.php');
    $pages=['index.php','pagina_curs.php','pagina_inscripcions.php','pagina_pack.php',
        'pagina_regal.php','pagina_inscripcio_pack.php','pagina_inscripcio_taller.php','pagina_descompte_grup.php'];
    foreach([['separated',$separated.'/app',$separated.'/public'],['flat',$flat,$flat]]as[$kind,$app,$public]){
        foreach(['buscarMetaTags.php','buscarMetaTagsStmt.php']as$file)
            file_put_contents($app.'/inc/'.$file,'<?php echo "<title>LAYOUT_METADATA_FIXTURE</title>";');
        foreach(['cursos','faqs','packs']as$section){
            mkdir($public.'/json/'.$section,0700,true);
            file_put_contents($public.'/json/'.$section.'/layout-fixture.jsonld','{"layoutFixture":true}');
        }
        foreach($pages as$page){
            copy($web.'/public/'.$page,$public.'/'.$page);
            $render= <<<'CASE'
<?php
putenv('SIF_ENV=development');ini_set('session.save_path',__DIR__);
$_SERVER['REQUEST_METHOD']='GET';$_SERVER['REQUEST_URI']='/cursos/layout-fixture';
$_SERVER['HTTP_HOST']='web-dev.prisma.cat';$_SERVER['DOCUMENT_ROOT']='/unrelated-document-root';
$_SERVER['SCRIPT_FILENAME']='/unrelated-script';
$before=[getcwd(),get_include_path(),$_SERVER['DOCUMENT_ROOT'],$_SERVER['SCRIPT_FILENAME']];
ob_start();require $argv[1];$html=ob_get_clean();
$after=[getcwd(),get_include_path(),$_SERVER['DOCUMENT_ROOT'],$_SERVER['SCRIPT_FILENAME']];
echo json_encode(['ok'=>$before===$after&&str_contains($html,'LAYOUT_METADATA_FIXTURE')
    &&str_contains($html,'<html'),'jsonLd'=>str_contains($html,'"layoutFixture":true')]);
CASE;
            [$code,$out,$err]=$run($render,[$public.'/'.$page]);$data=json_decode($out,true);
            $check($kind.'-real-page-'.$page.'-synthetic-metadata',$code===0&&$err===''&&($data['ok']??false)===true
                &&(!in_array($page,['pagina_curs.php','pagina_pack.php'],true)||($data['jsonLd']??false)===true));
        }
    }
}finally{$remove($base);}
$failed=array_keys(array_filter($results,static fn(bool $pass):bool=>!$pass));
echo json_encode(['scope'=>'REAL_WEB_AND_PRIVATE_PAY_SOURCE_PATHS_NO_DB','php'=>PHP_VERSION,
    'literalIncludesChecked'=>$checked,'passed'=>count($results)-count($failed),'total'=>count($results),
    'failed'=>$failed,'missing'=>$missing,'realMysqlApacheRedsysSmtpTest'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($failed===[]?0:1);
