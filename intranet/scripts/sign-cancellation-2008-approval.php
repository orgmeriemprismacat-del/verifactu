<?php
declare(strict_types=1);

/**
 * Independent authority workstation/process only. NEVER install on PAY or
 * in a DocumentRoot. The custodian authenticates the actual accreditor and
 * explicitly confirms this exact request. No keys are generated here.
 * The existing PAY verifier verifies OBLIGATION and APPROVAL as well as
 * OWNERSHIP when required (not for an exact direct receipt scope), and
 * live ACL/source/receipt/fiscal conditions before any effect.
 */
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$mode=$argv[1]??'';
$approval=$mode==='--approve';
$source=in_array($mode,['--attest-obligation','--attest-ownership'],true);
if ((!$approval&&!$source)||($approval?$argc!==5:$argc!==4)
    || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',$argv[2]??'')
    || ($approval&&!preg_match('/^[A-Za-z0-9._@-]{1,120}$/D',$argv[3]??''))
    || !extension_loaded('openssl')) exit(2);
$out=fstat(STDOUT);$in=fstat(STDIN);
$private=static fn($st):bool=>is_array($st)&&($st['mode']&0170000)===0100000
    &&($st['mode']&0077)===0&&($st['nlink']??null)===1;
if (!$private($out)||!$private($in)) exit(2);
try {
    $raw=stream_get_contents(STDIN,6291457);
    if (!is_string($raw)||strlen($raw)>6291456) exit(2);
    $pair=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($pair)) exit(2);
    if ($approval) {
        if (count($pair)!==5) exit(2);
        foreach (['quote','quote_signature','owners','owners_signature','approval'] as $f)
            if (!is_string($pair[$f]??null)) exit(2);
        $data=json_decode($pair['approval'],true,16,JSON_THROW_ON_ERROR);
        $proof=$data['proof']??[];$plan=$proof['plan']??[];
        if (($data['context']['request_id']??null)!==$argv[2] || ($plan['accredited_by']??null)!==$argv[3]
            || ($plan['approved']??null)!==true || ($plan['decision']['request_id']??null)!==$argv[2]
            || ($plan['actor_id']??null)!==($data['context']['actor_id']??null)
            || !is_int($data['issued']??null)||!is_int($data['expires']??null)
            || $data['issued']>time()||$data['expires']<=time()||$data['expires']-$data['issued']>900
            || !is_string($proof['evidence_pair_sha256']??null)
            || !hash_equals(hash('sha256',$pair['quote']."\0".$pair['owners']),$proof['evidence_pair_sha256'])) exit(2);
        $role='APPROVAL';$message=$pair['approval'];
    } else {
        // Only the independently reviewed source proof may be signed. The
        // candidate context exported by PAY is intentionally not this shape.
        if (count($pair)!==2 || !is_array($pair['context']??null) || !is_array($pair['proof']??null)) exit(2);
        $ctx=$pair['context'];$proof=$pair['proof'];
        $hex=static fn($v):bool=>is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
        $ref=static fn($v):bool=>is_string($v)&&trim($v)===$v&&$v!==''&&strlen($v)<=160&&!preg_match('/[\\x00-\\x1f\\x7f]/',$v);
        if (count($ctx)!==10||($ctx['request_id']??null)!==$argv[2]||!$ref($ctx['actor_id']??null)
            || !$hex($ctx['input_hash']??null)||!$hex($ctx['source_hash']??null)||!$hex($ctx['snapshot_hash']??null)
            || !in_array($ctx['state']??null,['0','1'],true)) exit(2);
        foreach (['enrollment_id','idpag'] as $k) if (!is_int($ctx[$k]??null)||$ctx[$k]<=0||$ctx[$k]>2147483647) exit(2);
        foreach (['payment_cents','price_cents'] as $k) if (!is_int($ctx[$k]??null)||$ctx[$k]<0||$ctx[$k]>999999999999) exit(2);
        if ($ctx['payment_cents']>$ctx['price_cents']) exit(2);
        $role=$mode==='--attest-obligation'?'OBLIGATION':'OWNERSHIP';
        if ($role==='OBLIGATION') {
            if (($proof['approved']??null)!==true||($proof['basis']??null)!=='VERIFIED_ACTIVE_OBLIGATION'
                || !$ref($proof['evidence_ref']??null)||($proof['protected_cents']??null)!==$ctx['price_cents']) exit(2);
            foreach (['enrollment_id','idpag','state'] as $k) if (($proof[$k]??null)!==$ctx[$k]) exit(2);
        } elseif ($ctx['payment_cents']===0) {
            if (count($proof)!==2||($proof['no_funds']??null)!==true||!$ref($proof['evidence_ref']??null)) exit(2);
        } else {
            if ($proof===[]||count($proof)>200) exit(2);
            $total=0;
            foreach ($proof as $lot=>$receipt) {
                if (!is_array($receipt)||($receipt['verified']??null)!==true||($receipt['lot_uuid']??null)!==$lot
                    || ($receipt['root_movement_uuid']??null)!==$lot||!$hex($receipt['owner_key']??null)
                    || !$hex($receipt['certificate_fingerprint']??null)||!$hex($receipt['coverage_fingerprint']??null)
                    || !$ref($receipt['evidence_ref']??null)||!in_array($receipt['evidence_source']??null,['ACCOUNTING_APPROVED','PROVIDER_VERIFIED'],true)
                    || ($receipt['current_enrollment_id']??null)!==$ctx['enrollment_id']
                    || ($receipt['current_idpag']??null)!==$ctx['idpag']
                    || !is_int($receipt['remaining_cents']??null)||$receipt['remaining_cents']<=0
                    || $receipt['remaining_cents']>$ctx['payment_cents']-$total) exit(2);
                $total+=$receipt['remaining_cents'];
            }
            if ($total!==$ctx['payment_cents']) exit(2);
        }
        $issued=time();
        $message=json_encode(['context'=>$ctx,'proof'=>$proof,'issued'=>$issued,'expires'=>$issued+900],
            JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
    // The local independent key must be held outside PAY, the repo and the
    // webroot by the approving authority. Accept only private regular files.
    $path=$argv[$approval?4:3];$before=@lstat($path);
    if (!$private($before)||is_link($path)) exit(2);
    $handle=@fopen($path,'rb');if (!$handle) exit(2);
    try {
        $stat=fstat($handle);
        if (!$private($stat)||$stat['ino']!==$before['ino']||$stat['dev']!==$before['dev']) exit(2);
        $pem=stream_get_contents($handle,32769);
    } finally {fclose($handle);}
    if (!is_string($pem)||strlen($pem)>32768) exit(2);
    $key=@openssl_pkey_get_private($pem);unset($pem);
    if ($key===false) exit(2);
    $details=openssl_pkey_get_details($key);
    if (!$details||$details['type']!==OPENSSL_KEYTYPE_RSA||$details['bits']<2048) exit(2);
    if (!openssl_sign("SIF/DEV/CANCELLATION/1/$role\n".$message,$sig,$key,OPENSSL_ALGO_SHA256)) exit(2);
    unset($key);
    if ($approval) $pair['approval_signature']=base64_encode($sig);
    else {$field=$role==='OBLIGATION'?'quote':'owners';$pair=[$field=>$message,$field.'_signature'=>base64_encode($sig)];}
    echo json_encode($pair,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
} catch (Throwable) {fwrite(STDERR,"REVIEW_REQUIRED\n");exit(1);}
