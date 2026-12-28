<?php

declare(strict_types=1);

// Exercise the exact canonical Intranet endpoint with stubbed authentication
// and PAY client over 127.0.0.1 only. No databases, secrets or real flags.
if (PHP_SAPI !== 'cli' || !function_exists('proc_open') || !function_exists('stream_socket_server')) {
    fwrite(STDERR, "[NOT EXECUTED] PHP CLI/process/socket required\n");
    exit(2);
}
$source = dirname(__DIR__) . '/app/ajax/alumnes/sifDocument.php';
if (!is_file($source)) throw new RuntimeException('Missing canonical UC-080 proxy');

$root = sys_get_temp_dir() . '/uc080-intranet-pdf-' . bin2hex(random_bytes(8));
$intranet = $root . '/intranet';
$ajax = $intranet . '/app/ajax/alumnes';
foreach ([$root, $intranet, $intranet . '/app', $intranet . '/app/ajax', $ajax] as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0700)) throw new RuntimeException('Fixture directory unavailable');
}
$endpoint = $ajax . '/sifDocument.php';
if (!copy($source, $endpoint)) throw new RuntimeException('Cannot copy real Intranet endpoint');

$stubs = [
'SifInvoiceReadContext.php' => <<<'PHP'
<?php
final class SifInvoiceReadContext {
    public static function authenticate(): array { return ['synthetic-facturacio', ['FACTURACIO']]; }
}
PHP,
'Uc001ReadChannelGate.php' => <<<'PHP'
<?php
final class Uc001ReadChannelGate {
    public static function assertReady(string $flag): void {
        if ($flag !== 'SIF_UC080_DOCUMENT_ENABLED') throw new RuntimeException('Wrong UC flag', 503);
    }
}
PHP,
'LegacyInvoiceMutationAuthorization.php' => <<<'PHP'
<?php
final class LegacyInvoiceMutationAuthorization {
    public static function assertSameOrigin(): void {}
}
PHP,
'SifAuthenticatedActor.php' => <<<'PHP'
<?php
final class SifAuthenticatedActor {
    public static function fromUser($user): array { return ['synthetic-facturacio',['FACTURACIO']]; }
}
PHP,
'IntranetStudentConsultationAccess.php' => <<<'PHP'
<?php
final class IntranetStudentConsultationAccess {
    public const CSRF_SCOPE='alumne_consulta';
    public static function open(bool $write): array {
        if ($write || ($_SERVER['HTTP_X_REQUESTED_WITH']??null)!=='XMLHttpRequest')
            throw new RuntimeException('Consultation denied',403);
        return [(object)[], 'synthetic-facturacio',false];
    }
}
final class LegacyInvoiceReadAuthorization {
    public static function assertCanView($user,string $page): void {
        if ($page!=='/alumnes/factura/') throw new RuntimeException('Wrong route',403);
    }
}
PHP,
'IntranetMutationCsrf.php' => <<<'PHP'
<?php
final class IntranetMutationCsrf {
    public static function assertValid(string $scope,array $server): void {
        if ($scope!=='alumne_consulta' || ($server['HTTP_X_CSRF_TOKEN']??null)!=='fixture')
            throw new RuntimeException('CSRF denied',403);
    }
}
PHP,
'IntranetEnrollmentEconomicHistory.php' => <<<'PHP'
<?php
final class IntranetEnrollmentEconomicHistory {
    public static function assertEnrollment(int $id,string $dni): void {
        if ($id!==42 || $dni!=='FIXTURE') throw new RuntimeException('Selection changed',409);
    }
    public static function read($user,int $id,string $dni,bool $only): array {
        self::assertEnrollment($id,$dni);
        if (!$only) throw new RuntimeException('Wrong coverage',403);
        return ['ok'=>true,'id'=>$id,'coverage'=>'SELECTED_DOCUMENTS','documents'=>[['pdf_ids'=>!empty($GLOBALS['fixture_scope_changed'])?[]:[1]]]];
    }
}
PHP,
'IntranetEnrollmentInvoiceQuery.php' => <<<'PHP'
<?php
final class IntranetEnrollmentInvoiceQuery {
    public static function read($user,int $id,string $dni,int $offset): array {
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        return ['ok'=>true,'id'=>$id,'offset'=>$offset,'coverage'=>'SELECTED_DOCUMENTS',
            'documents'=>[['pdf_ids'=>!empty($GLOBALS['fixture_scope_changed'])?[]:($offset===0?[1]:[16])]]];
    }
}
PHP,
'IntranetEnrollmentInvoicePdfContext.php' => file_get_contents(dirname(__DIR__).'/app/IntranetEnrollmentInvoicePdfContext.php'),
'SifInternalDocumentClient.php' => <<<'PHP'
<?php
final class SifInternalDocumentClient {
    public function download(string $actor, array $roles, int $id): array {
        if ($actor !== 'synthetic-facturacio' || $roles !== ['FACTURACIO']) {
            throw new RuntimeException('Untrusted actor', 403);
        }
        if (($_SERVER['HTTP_X_FIXTURE_CHANGE']??'')==='scope') $GLOBALS['fixture_scope_changed']=true;
        $headers = [
            'content-type' => 'application/pdf',
            'x-sif-document-type' => 'PDF',
            'x-sif-document-id' => (string) $id,
            'content-disposition' => 'attachment; filename="FACT-001.pdf"',
        ];
        $pdf = '%PDF-1.4 synthetic UC080 private download %%EOF';
        switch ($id) {
            case 1: return ['status' => 200, 'headers' => $headers, 'bytes' => $pdf];
            case 2: $headers['content-type'] = 'application/xml'; $headers['x-sif-document-type'] = 'XML'; break;
            case 3: $headers['content-type'] = 'image/png'; $headers['x-sif-document-type'] = 'QR'; break;
            case 4: $headers['content-type'] = 'application/octet-stream'; break;
            case 5: $headers['x-sif-document-type'] = 'XML'; break;
            case 6: $headers['x-sif-document-id'] = '999'; break;
            case 7: $headers['content-disposition'] = 'attachment; filename="payload.pdf.exe"'; break;
            case 8: $headers['content-disposition'] = 'attachment; filename="../../outside.xml"'; break;
            case 9: return ['status' => 404, 'headers' => [], 'bytes' => 'private upstream details'];
            case 10: return ['status' => 503, 'headers' => [], 'bytes' => 'private MySQL diagnostics'];
            case 11: return ['status' => 200, 'headers' => $headers, 'bytes' => ''];
            case 12: unset($headers['x-sif-document-type']); break;
            case 13: unset($headers['x-sif-document-id']); break;
            case 14: $headers['content-type'] = 'text/html'; break;
            case 15: $headers['content-type'] = 'application/pdf; charset=binary'; break;
            case 16: $headers['content-disposition'] = 'attachment; filename="FACT-002.PDF"'; break;
            // Upstream lies about type and ID: positive metadata never makes
            // non-PDF bytes safe for a browser to download.
            case 18: return ['status' => 200, 'headers' => $headers, 'bytes' => '<?xml version="1.0"?><Invoice/>'];
            case 19: return ['status' => 200, 'headers' => $headers, 'bytes' => "\x89PNG\r\n\x1a\n"];
            case 20: return ['status' => 200, 'headers' => $headers, 'bytes' => '%PDF-1.7 truncated-no-eof'];
            case 21: return ['status' => 200, 'headers' => $headers, 'bytes' => '%PDF-1.7 %%EOF trailing-malware'];
            case 22: return ['status' => 200, 'headers' => $headers, 'bytes' => "%PDF-1.7\n%%EOF\r\n  "];

            default: return ['status' => 500, 'headers' => [], 'bytes' => 'internal backend stack trace'];
        }
        return ['status' => 200, 'headers' => $headers, 'bytes' => $pdf];
    }
}
PHP
];
foreach ($stubs as $name => $text) {
    if (file_put_contents($intranet . '/app/' . $name, $text) === false) {
        throw new RuntimeException('Could not stage synthetic source: ' . $name);
    }
}

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!is_resource($socket)) throw new RuntimeException('Cannot bind local test socket');
preg_match('/:(\d+)$/D', (string) stream_socket_get_name($socket, false), $match);
$port = (int) ($match[1] ?? 0);
fclose($socket);
if ($port < 1) throw new RuntimeException('Unresolved test port');
$process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $intranet . '/app'],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root,
    ['SIF_UC080_DOCUMENT_ENABLED' => '1', 'PATH' => (string) (getenv('PATH') ?: '/usr/bin:/bin')]);
if (!is_resource($process)) throw new RuntimeException('Local server failed to start');
fclose($pipes[0]);
$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $name);
    ++$passed;
    echo '[PASS] ' . $name . PHP_EOL;
};
$request = static function (string $method, string $body, bool $csrf=false, string $change='') use ($port): array {
    $conn = @stream_socket_client('tcp://127.0.0.1:' . $port, $code, $err, 2);
    if (!is_resource($conn)) throw new RuntimeException('Loopback connect failed');
    stream_set_timeout($conn, 5);
    $wire = "{$method} /ajax/alumnes/sifDocument.php HTTP/1.1\r\n"
        . "Host: localhost\r\nConnection: close\r\nContent-Type: application/json\r\n"
        . ($csrf ? "X-Requested-With: XMLHttpRequest\r\nX-CSRF-Token: fixture\r\n" : "")
        . ($change!=='' ? "X-Fixture-Change: ".$change."\r\n" : "")
        . "Content-Length: " . strlen($body) . "\r\n\r\n" . $body;
    for ($i = 0; $i < strlen($wire); ) {
        $n = fwrite($conn, substr($wire, $i));
        if (!is_int($n) || $n < 1) throw new RuntimeException('Local request write failed');
        $i += $n;
    }
    $response = stream_get_contents($conn);
    fclose($conn);
    if (!is_string($response)) throw new RuntimeException('No response');
    $parts = explode("\r\n\r\n", $response, 2);
    preg_match('/^HTTP\/1\.[01] (\d{3})/', $response, $status);
    return [(int) ($status[1] ?? 0), strtolower($parts[0] ?? ''), $parts[1] ?? ''];
};
try {
    $ready = false;
    for ($i = 0; $i < 60; ++$i) {
        $probe = @stream_socket_client('tcp://127.0.0.1:' . $port, $code, $err, 0.15);
        if (is_resource($probe)) { fclose($probe); $ready = true; break; }
        usleep(50000);
    }
    if (!$ready) throw new RuntimeException('Server did not start');
    [$status, $headers, $body] = $request('GET', '');
    $check($status === 405, 'enabled document proxy accepts only POST');
    [$status, $headers, $body] = $request('POST', '{bad JSON');
    $check($status === 400, 'malformed JSON rejected before PAY');
    foreach (['{"document_id":"01"}', '{"document_id":0}', '{"document_id":2147483648}'] as $bad) {
        [$status] = $request('POST', $bad);
        $check($status === 422, 'noncanonical ID rejected');
    }
    foreach ([1, 15, 16] as $id) {
        [$status, $headers, $body] = $request('POST', json_encode(['document_id' => $id]));
        $check($status === 200 && str_starts_with($body, '%PDF-'), "PDF {$id} returned");
        $check(str_contains($headers, 'content-type: application/pdf')
            && str_contains($headers, 'no-store')
            && str_contains($headers, 'nosniff'), "PDF {$id} has safe response headers");
        $check(str_contains($headers, '.pdf"') || str_contains($headers, '.PDF"'), "PDF {$id} has PDF filename");
    }
    foreach ([2, 3, 4, 5, 6, 12, 13, 14] as $id) {
        [$status, $headers, $body] = $request('POST', json_encode(['document_id' => $id]));
        $decoded = json_decode($body, true);
        $check($status === 502 && ($decoded['ok'] ?? true) === false,
            "mismatched upstream type/ID {$id} rejected");
        $check(!str_starts_with($body, '%PDF-'), "upstream bytes never leaked: {$id}");
    }
    foreach ([18, 19, 20, 21] as $id) {
        [$status, $headers, $body] = $request('POST', json_encode(['document_id' => $id]));
        $decoded = json_decode($body, true);
        $check($status === 502 && ($decoded['ok'] ?? true) === false,
            "valid PDF headers with non-PDF bytes {$id} rejected");
        $check(!str_contains($body, '<Invoice') && !str_contains($body, 'PNG'),
            "non-PDF upstream bytes {$id} never leaked");
    }
    [$status, $headers, $body] = $request('POST', json_encode(['document_id' => 22]));
    $check($status === 200 && str_starts_with($body, '%PDF-')
        && str_contains($body, '%%EOF'), 'PDF EOF with trailing whitespace remains downloadable');
    foreach ([7, 8] as $id) {
        [$status, $headers, $body] = $request('POST', json_encode(['document_id' => $id]));
        $check($status === 200 && str_starts_with($body, '%PDF-'), "valid PDF {$id} still works");
        $check(str_contains($headers, 'factura-document-' . $id . '.pdf"'),
            "filename with invalid extension {$id} safely replaced");
    }
    foreach ([9 => 404, 10 => 503, 11 => 502, 17 => 502] as $id => $expected) {
        [$status, $headers, $body] = $request('POST', json_encode(['document_id' => $id]));
        $check($status === $expected && !str_contains($body, 'private MySQL')
            && !str_contains($body, 'internal backend'), "error {$id} stays safe");
    }
    $selected=['id'=>'42','dni'=>'FIXTURE','channel'=>'UC007','offset'=>0];
    $requestPdf=static fn(int $id,array $ctx,bool $csrf=true, string $change=''):array=>$request('POST',
        json_encode(['document_id'=>$id,'enrollment_context'=>$ctx]),$csrf,$change);
    [$status,,$body]=$requestPdf(1,$selected);
    $check($status===200 && str_starts_with($body,'%PDF-'),'Contextual PDF with exact UC007 selection');
    [$status,,$body]=$requestPdf(16,$selected);
    $check($status===403 && !str_starts_with($body,'%PDF-'),'Different page cannot deliver a document');
    [$status,,$body]=$requestPdf(16,['offset'=>20]+$selected);
    $check($status===200 && str_starts_with($body,'%PDF-'),'Contextual PDF on next page');
    [$status,,$body]=$requestPdf(1,['channel'=>'UC042']+$selected);
    $check($status===200 && str_starts_with($body,'%PDF-'),'UC042 exact selection fallback');
    [$status,,$body]=$requestPdf(1,['dni'=>'OTHER']+$selected);
    $check($status===409 && !str_starts_with($body,'%PDF-'),'WEB identity mismatch denies bytes');
    [$status,,$body]=$requestPdf(1,$selected,false);
    $check($status===403 && !str_starts_with($body,'%PDF-'),'Missing consultation authentication/CSRF denies PDF');
    foreach (['UC007','UC042'] as $channel) {
        [$status,$headers,$body]=$requestPdf(1,['channel'=>$channel]+$selected,true,'scope');
        $check($status===403 && !str_starts_with($body,'%PDF-')
            && preg_match('/x-intra-invoice-reference: [a-f0-9]{16}/',$headers)===1,
            'Removed relation during download denies bytes and offers correlation '.$channel);
    }
    echo "UC-080 recipient PDF proxy HTTP: {$passed} PASS / 0 FAIL\n";
} finally {
    proc_terminate($process);
    foreach ([$pipes[1], $pipes[2]] as $pipe) {
        if (is_resource($pipe)) fclose($pipe);
    }
    proc_close($process);
    unlink($endpoint);
    foreach (array_keys($stubs) as $name) unlink($intranet . '/app/' . $name);
    foreach ([$ajax, dirname($ajax), $intranet . '/app', $intranet, $root] as $dir) if (is_dir($dir)) rmdir($dir);
}
