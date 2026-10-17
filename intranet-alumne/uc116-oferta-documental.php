<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");

$post=($_SERVER['REQUEST_METHOD']??'')==='POST';
try {
    if (!in_array((string)getenv('SIF_ENV'),['development','preproduction'],true)
        || getenv('SIF_UC116_PORTAL_ENABLED')!=='1') {
        throw new RuntimeException('UC116_PORTAL_UNAVAILABLE',503);
    }
    if (!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','POST'],true)) {
        header('Allow: GET, POST');
        throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    }
    require_once __DIR__.'/inc/CampusPaymentSession.php';
    $root=(string)(getenv('PRISMA_COURSE_ACCESS_CODE_ROOT')?:'');
    $resolved=$root!==''?realpath($root):false;
    if ($resolved===false || !str_starts_with($resolved,'/')
        || !is_file($resolved.'/inc/Uc106VerifiedCampusAccess.php')) {
        throw new RuntimeException('UC116_PORTAL_DEPENDENCY_UNAVAILABLE',503);
    }
    require_once $resolved.'/inc/Uc106VerifiedCampusAccess.php';
    $principal=CampusPaymentSession::principal();
    $db=ExistingCoursePaymentAccess::connect();
    try {
        $courses=Uc106VerifiedCampusAccess::courses($db,$principal);
        // Only verified Moodle-bound enrollments are eligible for a personal offer.
        $readOffer=static function(mysqli $db,int $id): ?array {
            $stmt=$db->prepare('SELECT ID_INSC,IDPAG,STATE,TARGET_TYPE,TARGET_AMOUNT,ACCEPTANCE_REQUEST_HASH '
                .'FROM discount_documentary_projection WHERE ID_INSC=? LIMIT 2');
            if($stmt===false)throw new RuntimeException('UC116_WEB_OFFER_UNAVAILABLE',503);
            try {
                $stmt->bind_param('i',$id);
                $stmt->execute();$stmt->store_result();
                if($stmt->num_rows!==1)return null;
                $stmt->bind_result($idInsc,$idpag,$state,$targetType,$amount,$acceptedHash);
                if($stmt->fetch()!==true)return null;
                return ['id_insc'=>(int)$idInsc,'idpag'=>(int)$idpag,
                    'state'=>(string)$state,'target_type'=>(int)$targetType,
                    'target_amount'=>(string)$amount,'accepted_hash'=>$acceptedHash];
            }finally{$stmt->close();}
        };
        if ($post) {
            if (!function_exists('confirm_sesskey')
                || !confirm_sesskey($_POST['sesskey']??null)) {
                throw new RuntimeException('UC116_PORTAL_CSRF_DENIED',403);
            }
            $origin=(string)($_SERVER['HTTP_ORIGIN']??'');
            if ($origin==='' || !hash_equals($principal['origin'],$origin)
                || (isset($_SERVER['HTTP_SEC_FETCH_SITE'])
                    && $_SERVER['HTTP_SEC_FETCH_SITE']!=='same-origin')) {
                throw new RuntimeException('UC116_PORTAL_ORIGIN_DENIED',403);
            }
            $idRaw=$_POST['id_insc']??null;$requestId=$_POST['request_id']??null;
            if (!is_string($idRaw) || !preg_match('/^[1-9][0-9]{0,10}$/D',$idRaw)
                || !is_string($requestId)
                || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$requestId)) {
                throw new RuntimeException('UC116_PORTAL_REQUEST_INVALID',422);
            }
            $id=(int)$idRaw;$owned=null;
            foreach($courses as $course)if((int)$course['ID']===$id){$owned=$course;break;}
            if($owned===null || (string)($owned['IDPAG_UNIQUE']??'')!=='1') {
                throw new RuntimeException('UC116_PORTAL_NOT_VERIFIED_OWNER',403);
            }
            $offer=$readOffer($db,$id);
            if($offer===null || $offer['idpag']!==(int)$owned['IDPAG']
                || !in_array($offer['state'],['AWAITING_RECONFIRMATION','ACCEPTED'],true)) {
                throw new RuntimeException('UC116_PORTAL_OFFER_UNAVAILABLE',409);
            }
            if($offer['state']==='AWAITING_RECONFIRMATION') {
                if (!in_array((int)$owned['TIPUS_DESC'],[5,6,7,8],true)
                    || (string)$owned['VALID_DESC']!=='0'
                    || !preg_match('/^0+(?:\.0{1,2})?$/D', (string)$owned['PAGAMENT'])) {
                    throw new RuntimeException('UC116_PORTAL_OFFER_CHANGED',409);
                }
            }elseif(!hash_equals((string)$offer['accepted_hash'],hash('sha256',$requestId))) {
                throw new RuntimeException('UC116_PORTAL_REPLAY_MISMATCH',409);
            }
            require_once __DIR__.'/inc/Uc116PortalOfferClient.php';
            $response=Uc116PortalOfferClient::fromEnvironment()->accept(
                $principal,$id,$offer['idpag'],$requestId
            );
            if(($response['state']??null)!=='ACCEPTED'||($response['applied']??null)!==true
                || (int)($response['target_type']??-1)!==$offer['target_type']
                || (string)($response['target_amount']??'')!==$offer['target_amount']) {
                throw new RuntimeException('UC116_PORTAL_OFFER_NOT_CONFIRMED',409);
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok'=>true,'status'=>'ACCEPTED',
                'target_type'=>$offer['target_type'],'target_amount'=>$offer['target_amount']],
                JSON_THROW_ON_ERROR);
            return;
        }
        $available=[];
        foreach ($courses as $course) {
            $id=(int)($course['ID']??0);
            if ($id<1 || !in_array((int)($course['TIPUS_DESC']??-1),[5,6,7,8],true)
                || (string)($course['VALID_DESC']??'')!=='0'
                || (string)($course['IDPAG_UNIQUE']??'')!=='1')continue;
            $offer=$readOffer($db,$id);
            if($offer!==null && $offer['state']==='AWAITING_RECONFIRMATION'
                && $offer['idpag']===(int)$course['IDPAG']
                && in_array($offer['target_type'],[0,1],true)){
                $available[]=['id'=>$id,'course'=>(string)$course['CURS'],
                    'edition'=>(string)$course['MES'].'/'.(string)$course['ANY'],
                    'type'=>$offer['target_type'],'amount'=>$offer['target_amount']];
            }
        }
    }finally{$db->close();}
    $csrf=(function_exists('sesskey')?(string)sesskey():'');
    if ($csrf==='')throw new RuntimeException('UC116_PORTAL_CSRF_UNAVAILABLE',503);
}catch(Throwable $error) {
    $status=(int)$error->getCode();
    http_response_code(in_array($status,[401,403,405,409,422],true)?$status:503);
    header('Content-Type: '.($post?'application/json':'text/plain').'; charset=utf-8');
    echo $post?'{"ok":false,"status":"REVIEW_REQUIRED"}':
        'No es pot consultar o acceptar aquesta oferta. Accedeix al campus o contacta amb secretaria.';
    return;
}
$html=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Revisar oferta de matrícula · PrisMa</title>
<style>
:root{font-family:system-ui,sans-serif}body{max-width:780px;margin:2rem auto;padding:0 1rem;line-height:1.5}
section{border:1px solid #999;padding:1rem;border-radius:.5rem;margin:1rem 0}
button{padding:.7rem;cursor:pointer;font:inherit}output{display:block;white-space:pre-wrap}
</style>
<script defer src="js/uc116-oferta.js"></script></head>
<body data-sesskey="<?= $html($csrf) ?>">
<main>
<h1>Oferta actualitzada de matrícula</h1>
<p>La Secretaria ha denegat un descompte documental. La matrícula es conserva. Revisa l'import alternatiu i confirma'l abans de continuar cap pagament.</p>
<?php if($available===[]): ?>
<p>No tens cap oferta documental pendent associada de manera verificada a aquest compte.</p>
<?php endif; ?>
<?php foreach($available as $offer): ?>
<section>
<h2><?= $html($offer['course']) ?> · <?= $html($offer['edition']) ?></h2>
<p>Tarifa <?= $offer['type']===1?'Alumne PrisMa':'ordinària' ?>: <strong><?= $html($offer['amount']) ?> €</strong></p>
<form data-uc116-offer="1" data-id-insc="<?= $html($offer['id']) ?>">
<label><input type="checkbox" name="confirm" required> Accepto expressament aquest nou import i vull continuar amb la matrícula existent.</label>
<button type="submit">Acceptar l'oferta</button>
<output role="status" aria-live="polite"></output>
</form>
</section>
<?php endforeach; ?>
<p><a href="pagaments-cursos.php">Tornar als meus cursos i pagaments</a></p>
</main></body></html>