<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** PAY/SIF reader: no shared WEB paths, no render fallback, no persisted copy. */
final class WebGiftCardHttpsClient
{
    public function metadata(int $giftId,array $card,?array $proof=null): array
    {
        $env=(string)getenv('SIF_ENV'); $hash=WebGiftCardReservationCustody::cardHash($card);
        $reply=$this->post(['operation'=>'metadata','environment'=>$env,'gift_id'=>$giftId,
            'card_sha256'=>$hash,'proof'=>$proof,'authority'=>null],4096,'application/json');
        $received=WebGiftCardHttpsProtocol::proof(json_decode($reply,true,16,JSON_THROW_ON_ERROR),$giftId,$env,$hash);
        if ($proof!==null&&!WebGiftCardHttpsProtocol::same($proof,$received)) {
            throw new \RuntimeException('GIFT_WEB_HTTPS_PROOF_MISMATCH');
        }
        return ['proof'=>$received];
    }

    /** Only PaidGiftCardService invokes this after its committed authority checks. */
    public function download(int $giftId,array $card,array $proof,array $authority): array
    {
        $env=(string)getenv('SIF_ENV'); $hash=WebGiftCardReservationCustody::cardHash($card);
        WebGiftCardHttpsProtocol::proof($proof,$giftId,$env,$hash);
        $bytes=$this->post(['operation'=>'download','environment'=>$env,'gift_id'=>$giftId,
            'card_sha256'=>$hash,'proof'=>$proof,'authority'=>$authority],$proof['size'],'application/pdf');
        if (strlen($bytes)!==$proof['size'] || !hash_equals($proof['pdf_sha256'],hash('sha256',$bytes))
            || !str_starts_with($bytes,'%PDF-') || !str_contains(substr($bytes,-1024),'%%EOF')) {
            throw new \RuntimeException('GIFT_WEB_HTTPS_PDF_MISMATCH');
        }
        return ['storage_key'=>$env.'-gift-'.$giftId.'/card.pdf','hash'=>$proof['pdf_sha256'],
            'size'=>$proof['size'],'reused'=>true,'bytes'=>$bytes,'proof'=>$proof];
    }

    private function post(array $data,int $max,string $mime): string
    {
        if (!WebGiftCardHttpsProtocol::enabled()||!function_exists('curl_init')) {
            throw new \RuntimeException('GIFT_WEB_HTTPS_DISABLED_OR_UNAVAILABLE');
        }
        $request=WebGiftCardHttpsProtocol::sign($data);
        $url='https://'.WebGiftCardHttpsProtocol::host($data['environment']).WebGiftCardHttpsProtocol::PATH;
        $ch=curl_init($url);
        if ($ch===false) throw new \RuntimeException('GIFT_WEB_HTTPS_UNAVAILABLE');
        $response='';
        try {
            $headers=$request['headers']; $headers[]='Accept: '.$mime;
            if (!curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request['body'],
                CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>15,
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_WRITEFUNCTION=>static function($ch,string $part) use (&$response,$max): int {
                    if (strlen($response)+strlen($part)>$max) return 0;
                    $response.=$part; return strlen($part);
                }])) throw new \RuntimeException('GIFT_WEB_HTTPS_UNAVAILABLE');
            if (defined('CURLOPT_PROTOCOLS')&&defined('CURLPROTO_HTTPS')
                && !curl_setopt($ch,CURLOPT_PROTOCOLS,CURLPROTO_HTTPS)) {
                throw new \RuntimeException('GIFT_WEB_HTTPS_UNAVAILABLE');
            }
            $ok=curl_exec($ch);
            $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
            $type=strtolower(trim(explode(';',(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE),2)[0]));
            if ($ok===false||$status!==200||$type!==$mime||$response==='') {
                throw new \RuntimeException('GIFT_WEB_HTTPS_READ_UNAVAILABLE');
            }
            return $response;
        } finally {curl_close($ch);}
    }
}
