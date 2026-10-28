<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Staff-uploaded private evidence for a family payer mandate.
 * Blob is durably stored BEFORE the SIF case can be made visible to CAMPUS.
 * On DB failure the unreferenced private blob is quarantined for retention;
 * never infer a successfully issued mandate from a file write alone.
 */
final class LateDiscountFamilyPayerPrivateMandateStaging
{
    public function __construct(private DiscountEvidencePrivateStorage $storage,
        private string $privateRoot) {}

    public function publish(string $uuid, string $encoded): array
    {
        LateDiscountPayerContext::uuid($uuid);
        if (strlen($encoded)>2796204 || $encoded==='') {
            throw new \InvalidArgumentException('UC090 mandate proof exceeds private upload limit.');
        }
        $bytes=base64_decode($encoded,true);
        if(!is_string($bytes)||strlen($bytes)<1||strlen($bytes)>2097152){
            throw new \InvalidArgumentException('UC090 mandate evidence is missing or malformed.');
        }
        $root=realpath($this->privateRoot);
        if($root===false||$root==='/'||is_link($this->privateRoot)
            ||!is_dir($root)||!is_writable($root)
            ||(fileperms($root)&0077)!==0){
            throw new \LogicException('UC090 private mandate staging root unavailable.');
        }
        $ref='discount-evidence/'.$uuid.'.bin';
        $digest=hash('sha256',$bytes);
        $temp=tempnam($root,'.uc090-family-mandate-');
        if($temp===false)throw new \RuntimeException('UC090 private staging creation failed.');
        try {
            if(chmod($temp,0600)!==true
                ||file_put_contents($temp,$bytes,LOCK_EX)!==strlen($bytes)){
                throw new \RuntimeException('UC090 private staging write failed.');
            }
            $this->storage->putVerified($temp,$ref,$digest,strlen($bytes));
            $this->storage->verifyPrivate($ref,$digest,strlen($bytes));
            return ['evidence_ref'=>$ref,'evidence_hash'=>$digest,
                'evidence_size'=>strlen($bytes)];
        }finally{
            @unlink($temp);
        }
    }
}
