<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/Uc111PortalEvidenceSignedProtocol.php');

/** Moodle backend -> WEB signed evidence relay. No PAY HMAC key on Moodle. */
final class Uc111PortalEvidencePrivateClient
{
    public function send(array $principal, string $idInsc, array $upload): array
    {
        if (getenv('UC111_PORTAL_EVIDENCE_ENABLED') !== '1') {
            throw new RuntimeException('UC111_EVIDENCE_PORTAL_DISABLED', 503);
        }
        $id = filter_var($idInsc, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!is_int($id) || (string)$id !== $idInsc
            || !is_string($upload['tmp_name'] ?? null)
            || ($upload['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_uploaded_file($upload['tmp_name'])
            || !is_int($upload['size'] ?? null) || $upload['size'] < 1
            || $upload['size'] > Uc111PortalEvidenceSignedProtocol::MAX_BYTES) {
            throw new RuntimeException('UC111_EVIDENCE_INVALID_UPLOAD', 422);
        }
        $file = $upload['tmp_name'];
        $size = filesize($file);
        if ($size !== $upload['size'] || !class_exists(finfo::class)) {
            throw new RuntimeException('UC111_EVIDENCE_INVALID_UPLOAD', 422);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
        if (!is_string($mime) || !in_array($mime, ['application/pdf','image/jpeg','image/png'], true)) {
            throw new RuntimeException('UC111_EVIDENCE_MIME_REFUSED', 422);
        }
        $bytes = file_get_contents($file);
        if (!is_string($bytes) || strlen($bytes) !== $size) {
            throw new RuntimeException('UC111_EVIDENCE_INVALID_UPLOAD', 422);
        }
        $data = [
            'id_insc' => $idInsc,
            'moodle_origin' => $principal['origin'] ?? null,
            'moodle_user_id' => $principal['user_id'] ?? null,
            'moodle_username' => $principal['username'] ?? null,
            'mime_type' => $mime,
            'evidence_base64' => base64_encode($bytes),
        ];
        unset($bytes);
        // Validate the exact signed representation before calling WEB.
        Uc111PortalEvidenceSignedProtocol::validate($data);
        $body=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        return $this->postValidatedBody($body);
    }

    /** Transport is isolated for direct offline checks; callers use send(). */
    private function postValidatedBody(string $body): array
    {
        $origin = trim((string)getenv('UC111_EVIDENCE_WEB_BASE_URL'));
        Uc111PortalEvidenceSignedProtocol::webOrigin($origin, (string)getenv('SIF_ENV'));
        $secret = getenv('UC111_PORTAL_EVIDENCE_HMAC_SECRET');
        if (!is_string($secret) || !function_exists('curl_init')) {
            throw new RuntimeException('UC111_EVIDENCE_PORTAL_UNAVAILABLE', 503);
        }
        $headers = Uc111PortalEvidenceSignedProtocol::sign($body, $secret);
        $headerLines=[];
        foreach ($headers as $name=>$value) $headerLines[] = $name . ': ' . $value;
        $curl=curl_init(rtrim($origin,'/') . Uc111PortalEvidenceSignedProtocol::PATH);
        if ($curl===false) throw new RuntimeException('UC111_EVIDENCE_PORTAL_UNAVAILABLE',503);
        $reply='';
        try {
            if (!curl_setopt_array($curl,[
                CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$body,
                CURLOPT_HTTPHEADER=>$headerLines,
                CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>25,
                CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_WRITEFUNCTION=>static function ($handle, string $part) use (&$reply):int {
                    if (strlen($reply)+strlen($part)>4096) return 0;
                    $reply.=$part; return strlen($part);
                },
            ])) throw new RuntimeException('UC111_EVIDENCE_PORTAL_UNAVAILABLE',503);
            if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
                if (!curl_setopt($curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS))
                    throw new RuntimeException('UC111_EVIDENCE_PORTAL_UNAVAILABLE',503);
            }
            $ok=curl_exec($curl); $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            if ($ok===false || $status!==200) {
                // A response lost after WEB/PAY commit is ambiguous. Do not resend.
                throw new RuntimeException('UC111_EVIDENCE_OUTCOME_REQUIRES_REVIEW',503);
            }
        } finally { curl_close($curl); }
        $json=json_decode($reply,true);
        if (!is_array($json)||($json['ok']??null)!==true
            ||($json['storage_status']??null)!=='READY') {
            throw new RuntimeException('UC111_EVIDENCE_OUTCOME_REQUIRES_REVIEW',503);
        }
        return ['storage_status'=>'READY'];
    }
}
