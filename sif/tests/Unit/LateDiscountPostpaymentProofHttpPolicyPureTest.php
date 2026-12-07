<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Service/LateDiscountPostpaymentProofHttpPolicy.php';

use Prisma\Sif\Service\LateDiscountPostpaymentProofHttpPolicy as P;

$passed = 0;
$ok = static function (bool $yes, string $label) use (&$passed): void {
    if (!$yes) throw new RuntimeException('UC090 proof wire policy failed: ' . $label);
    ++$passed;
};
$reject = static function (callable $fn, string $label) use ($ok): void {
    try { $fn(); } catch (InvalidArgumentException $e) { $ok(true, $label); return; }
    throw new RuntimeException('UC090 expected denial: ' . $label);
};
$req = '44444444-4444-4444-8444-444444444444';
$upload = '55555555-5555-4555-8555-555555555555';
$encode = static fn(array $v): string => json_encode($v, JSON_THROW_ON_ERROR);
$ok(P::parse($encode(['action'=>'attach','request_id'=>$req]))['request_id'] === $req,'attach');
$ok(P::parse($encode(['action'=>'preview','request_id'=>$req]))['action'] === 'preview','preview');
$ok(P::parse($encode(['action'=>'download','request_id'=>$req]))['action'] === 'download','download');
$bytes = "\x89PNG\r\n\x1a\nTEST";
$input = ['action'=>'upload','request_id'=>$req,'upload_id'=>$upload,'content_base64'=>base64_encode($bytes)];
$decoded = P::parse($encode($input));
$ok(P::evidenceBytes($decoded) === $bytes, 'exact binary bytes');
$review = ['action'=>'review','request_id'=>$req,'content_hash'=>str_repeat('a',64),
    'reason_code'=>'DOCUMENT_CONFIRMED','eligibility'=>true,'retroactivity'=>true,'subject'=>true];
$ok(P::parse($encode($review))['reason_code'] === 'DOCUMENT_CONFIRMED','review');
$reject(fn()=>P::parse($encode($review+['amount'=>20])),'never accept a financial amount');
$reject(fn()=>P::parse($encode(['action'=>'refund','request_id'=>$req])),'no refund action');
$reject(fn()=>P::parse($encode(['action'=>'approve','request_id'=>$req])),'no commercial grant action');
$reject(fn()=>P::parse($encode(['action'=>'upload','request_id'=>$req,'upload_id'=>$upload,
    'content_base64'=>'!!!!'])),'invalid base64');
$reject(fn()=>P::parse($encode(['action'=>'upload','request_id'=>$req,'upload_id'=>$upload,
    'content_base64'=>'a'])),'invalid padding');
$reject(fn()=>P::parse($encode(['action'=>'upload','request_id'=>$req,'upload_id'=>$upload,
    'content_base64'=>'QQ==\n'])),'no MIME/b64 newline injection');
$reject(fn()=>P::parse($encode($review+['actor_id'=>'director'])),'no actor spoofing');
$bad=$review;$bad['subject']=false;
$reject(fn()=>P::parse($encode($bad)),'require subject verification');
$bad=$review;$bad['eligibility']=false;
$reject(fn()=>P::parse($encode($bad)),'require eligibility');
$bad=$review;$bad['retroactivity']=false;
$reject(fn()=>P::parse($encode($bad)),'require retroactivity');
$bad=$review;$bad['content_hash']='bad';
$reject(fn()=>P::parse($encode($bad)),'refuse bad hash');
$bad=$review;$bad['reason_code']='not-confirmed';
$reject(fn()=>P::parse($encode($bad)),'strict reason code');
$reject(fn()=>P::parse($encode(['action'=>'preview','request_id'=>'11111111-1111-1111-1111-111111111111'])),'UUIDv4');
$reject(fn()=>P::parse('{bad json'), 'malformed JSON');
$reject(fn()=>P::parse('[]'), 'not an object');
$reject(fn()=>P::parse(''), 'empty request');
$reject(fn()=>P::evidenceBytes(['action'=>'download','content_base64'=>base64_encode($bytes)]), 'no bytes on download');
$oversized=['action'=>'upload','request_id'=>$req,'upload_id'=>$upload,
    'content_base64'=>base64_encode(str_repeat('Z',P::MAX_EVIDENCE_BYTES+1))];
$reject(fn()=>P::evidenceBytes(P::parse($encode($oversized))), 'oversized binary rejected at byte-size gate');
$ok($passed===23,'all known cases');
echo "$passed PASS / 0 FAIL\n";
