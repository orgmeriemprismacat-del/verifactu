#!/usr/bin/env python3
"""Real UC035 page/bridge/client + session CSRF over loopback.

The shared identity context and HMAC transport are doubles in a disposable copy.
No application DB, hosted environment, fiscal writer or external HTTP is used.
"""
from __future__ import annotations

import argparse
import http.cookiejar
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

parser = argparse.ArgumentParser()
parser.add_argument("--php", default=shutil.which("php"))
args = parser.parse_args()
if not args.php:
    raise SystemExit("A native PHP runtime is required; HTTP test NOT EXECUTED")
source = Path(__file__).resolve().parents[1]
invoice_uuid = "a1111111-b222-4333-8444-e55555555555"
passed = 0


def check(condition: bool, message: str) -> None:
    global passed
    if not condition:
        raise AssertionError(message)
    passed += 1


with tempfile.TemporaryDirectory(prefix="uc035-http-") as temporary:
    root = Path(temporary)
    site = root / "site"
    site.mkdir()
    (root / "sessions").mkdir()
    for name in ["SifFiscalAuditRuntimeGate.php", "SifFiscalAuditClient.php", "sif-registre-fiscal.php",
                 "IntranetMutationCsrf.php", "SifAeatAccess.php", "SifAuthenticatedActor.php",
                 "SifFiscalAuditAccess.php", "SifFiscalAuditGrantSession.php",
                 "SifFiscalAuditNavigation.php", "sif-registres-aeat.php",
                 "ajax/sif/sifFiscalAudit.php", "js/sif-fiscal-workspace.js", "css/sif-registre-fiscal.css"]:
        target = site / name
        target.parent.mkdir(parents=True, exist_ok=True)
        browser_asset = name.startswith(('js/', 'css/'))
        source_file = source / ('public/' + name if browser_asset else name)
        shutil.copyfile(source_file, target)
        if browser_asset:
            canonical = site / 'public' / name
            canonical.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(source_file, canonical)
    trace = root / "trace.jsonl"
    trace.write_text("", encoding="utf-8")
    (site / "LegacyInvoiceReadContext.php").write_text(r'''<?php
final class Uc035FixtureUser {
    public function getUsuari() { return 'server-reader'; }
    public function getRols() { return [$_SERVER['HTTP_X_TEST_ROLE'] ?? 'READER']; }
}
final class LegacyInvoiceReadContext {
    public static function open(string $page): array {
        file_put_contents(getenv('UC035_FIXTURE_TRACE'), json_encode(['phase'=>'open', 'page'=>$page])."\n", FILE_APPEND);
        $denial = (int) ($_SERVER['HTTP_X_TEST_DENIAL'] ?? 0);
        if ($denial) throw new RuntimeException('PRIVATE_IDENTITY_DETAILS', $denial);
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        return [new Uc035FixtureUser(), (object) ['synthetic'=>true]];
    }
    public static function persist($user, $intranet): void {
        if (($_SERVER['HTTP_X_TEST_PERSIST_FAILURE'] ?? '') === '1') throw new RuntimeException('PRIVATE_PERSIST_DETAILS');
        $_SESSION['fixture_refreshed'] = true;
        file_put_contents(getenv('UC035_FIXTURE_TRACE'), json_encode(['phase'=>'persist'])."\n", FILE_APPEND);
    }
}
''', encoding="utf-8")
    (site / "SifInternalAeatClient.php").write_text(r'''<?php
final class SifInternalAeatClient {
    public function __construct(...$arguments) {
        if ($arguments[1] !== '/api/fiscal-records/query.php') throw new RuntimeException('Unexpected signed route');
    }
    public function request(string $actor, array $roles, array $payload): array {
        file_put_contents(getenv('UC035_FIXTURE_TRACE'), json_encode(['phase'=>'transport', 'actor'=>$actor, 'roles'=>$roles,
            'payload'=>$payload, 'session_status'=>session_status()])."\n", FILE_APPEND);
        $mode = $_SERVER['HTTP_X_TEST_UPSTREAM'] ?? '';
        if (ctype_digit($mode)) return ['ok'=>false, '_http_status'=>(int)$mode, 'error'=>'PRIVATE_UPSTREAM_DETAILS'];
        if (isset($payload['action'])) {
            $action = $payload['action'];
            $data = ['contract_version'=>'uc035.v2', 'operation'=>$action, 'queried_at'=>'2026-10-28T00:00:00Z',
                'audit_event_uuid'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','scope'=>['kind'=>'INTERNAL'], 'warnings'=>[]];
            $invoice = ['UUID_FACTURA'=>$payload['uuid_factura'] ?? 'a1111111-b222-4333-8444-e55555555555',
                'NUM_VISIBLE'=>'A-TEST','ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PENDING','ESTAT_AEAT'=>'PENDING'];
            $page = ['next_cursor'=>null,'has_more'=>false,'limit'=>$payload['limit'] ?? 25,
                'anchor'=>['fiscal_order'=>'0','hash'=>null],'consistency'=>'FISCAL_HIGH_WATERMARK_LIVE_AEAT'];
            if ($action === 'search') $data += ['records'=>[], 'page'=>$page, 'criteria'=>$payload['filters']];
            if ($action === 'history') $data += ['invoice'=>$invoice,'records'=>[], 'page'=>$page,
                'chain'=>['status'=>'NOT_APPLICABLE','scope'=>'PAGE_AND_GLOBAL_NEIGHBOURS','full_chain_verified'=>false,'head'=>null,'issues'=>[]],
                'supplemental'=>'OPEN_RECORD_FOR_TRANSPORT'];
            if ($action === 'record') $data += ['invoice'=>$invoice,'record'=>['ID'=>$payload['record_id']],
                'technical'=>[], 'queues'=>['items'=>[]], 'attempts'=>['items'=>[]]];
            if ($action === 'chain') $data['chain'] = ['status'=>'NOT_APPLICABLE','scope'=>'GLOBAL_SNAPSHOT',
                'complete'=>true,'full_chain_verified'=>false,'record_count'=>'0','head'=>null,'issues'=>[],
                'warnings'=>[],'issue_count'=>'0','issues_truncated'=>false];
            if ($action === 'export') {
                $query = $payload['query']; unset($query['cursor'], $query['queue_cursor'], $query['attempt_cursor']);
                $content = json_encode(['criteria'=>$query,'data'=>'synthetic authorized fields']);
                $canonical = static function ($value) use (&$canonical) {
                    if ($value instanceof stdClass) $value = (array) $value;
                    if (!is_array($value)) return $value;
                    if (!array_is_list($value)) ksort($value, SORT_STRING);
                    foreach ($value as $key => $item) $value[$key] = $canonical($item);
                    return $value;
                };
                $data['export'] = ['filename'=>'uc035-export.json','mime'=>'application/json','content'=>$content,
                    'sha256'=>hash('sha256',$content),'bytes'=>strlen($content),'scope'=>'SELECTED_QUERY_PAGE',
                    'criteria'=>$query,'reason'=>$payload['reason'],'actor_id'=>$actor,'authorized_by'=>$actor,
                    'authorization_basis'=>'INTERNAL_READ_ROLE','authorization_role'=>$roles[0],
                    'created_at'=>'2026-10-28T00:00:00Z','request_id'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
                    'selection'=>['query_sha256'=>hash('sha256',json_encode($canonical($payload['query']),JSON_THROW_ON_ERROR))]];
                if ($mode === 'export_tamper') $data['export']['content'] .= 'tampered';
                if ($mode === 'export_actor') $data['export']['authorized_by'] = 'wrong-actor';
                if ($mode === 'export_query') $data['export']['selection']['query_sha256'] = str_repeat('0',64);
            }
            if ($mode === 'wrong_operation') $data['operation'] = 'other';
            if ($mode === 'wrong_invoice' && isset($data['invoice'])) $data['invoice']['UUID_FACTURA'] = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
            if ($mode === 'wrong_record' && isset($data['record'])) $data['record']['ID'] = '999';
            return ['ok'=>true,'_http_status'=>200,'data'=>$data];
        }
        $data = [
            'contract_version'=>'uc035.v1', 'queried_at'=>'2026-10-28T00:00:00Z',
            'audit_event_uuid'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'invoice'=>['UUID_FACTURA'=>$payload['uuid_factura'], 'NUM_VISIBLE'=>'A-TEST',
                'ESTAT_FACTURA'=>'HISTORICAL', 'ESTAT_COBRAMENT'=>'PENDING', 'ESTAT_AEAT'=>'NO_VERIFACTU'],
            'records'=>[], 'chain'=>['status'=>'NOT_APPLICABLE', 'scope'=>'INVOICE_AND_GLOBAL_NEIGHBOURS',
                'full_chain_verified'=>false, 'head'=>null, 'issues'=>[]], 'warnings'=>[],
        ];
        if ($mode === 'wrong_invoice') $data['invoice']['UUID_FACTURA'] = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
        if ($mode === 'wrong_contract') $data['contract_version'] = 'unknown';
        return ['ok'=>true, '_http_status'=>200, 'data'=>$data];
    }
}
''', encoding="utf-8")
    router = root / "router.php"
    router.write_text(r'''<?php
// Test-only router: flags alter only this disposable PHP process.
putenv('SIF_UC035_READ_ENABLED=' . ($_SERVER['HTTP_X_TEST_FLAG'] ?? '1'));
putenv('SIF_ENV=' . ($_SERVER['HTTP_X_TEST_ENV'] ?? 'test'));
putenv('SIF_UC035_INTERNAL_READ_ROLES=READER');
return false;
''', encoding="utf-8")
    with socket.socket() as reserve:
        reserve.bind(("127.0.0.1", 0))
        port = reserve.getsockname()[1]
    base = f"http://127.0.0.1:{port}"
    environment = os.environ.copy()
    environment.update({"SIF_AEAT_READ_ROLES": "READER", "UC035_FIXTURE_TRACE": str(trace),
                        "SIF_INTERNAL_FISCAL_AUDIT_URL": base + "/api/fiscal-records/query.php"})
    server_log = (root / "server.log").open("w", encoding="utf-8")
    server = subprocess.Popen([args.php, "-d", "display_errors=0", "-d", "log_errors=1", "-d",
                               f"session.save_path={root / 'sessions'}", "-S", f"127.0.0.1:{port}",
                               "-t", str(site), str(router)], env=environment,
                              stdout=server_log, stderr=server_log)
    try:
        ready = False
        for _ in range(60):
            if server.poll() is not None:
                break
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=.1):
                    ready = True
                    break
            except OSError:
                time.sleep(.05)
        if not ready:
            raise RuntimeError("Isolated PHP loopback server did not start")
        cookies = http.cookiejar.CookieJar()
        opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies))

        def request(path: str, method: str = "GET", payload=None, headers=None, raw=None):
            trace.write_text("", encoding="utf-8")
            sent_headers = dict(headers or {})
            if method == "POST":
                sent_headers.setdefault("Content-Type", "application/json")
                sent_headers.setdefault("Origin", base)
            data = raw if raw is not None else (json.dumps(payload).encode() if payload is not None else None)
            req = urllib.request.Request(base + path, data=data, headers=sent_headers, method=method)
            try:
                with opener.open(req, timeout=5) as reply:
                    code, body, response_headers = reply.status, reply.read().decode(), dict(reply.headers)
            except urllib.error.HTTPError as reply:
                code, body, response_headers = reply.code, reply.read().decode(), dict(reply.headers)
            events = [json.loads(line) for line in trace.read_text().splitlines() if line]
            check("PRIVATE_" not in body, "No internal identity/transport details may reach browser")
            check("no-store" in response_headers.get("Cache-Control", ""), "Private data must not be cached")
            return code, body, response_headers, events

        page = "/sif-registre-fiscal.php"
        endpoint = "/ajax/sif/sifFiscalAudit.php"
        for path, method, headers in [(page, "GET", {"X-Test-Flag": "0"}),
                                       (endpoint, "POST", {"X-Test-Flag": "0"}),
                                       (page, "GET", {"X-Test-Env": "production"})]:
            code, body, _, events = request(path, method, {"uuid_factura": invoice_uuid} if method == "POST" else None, headers)
            check(code == 503 and not events and "data-csrf" not in body, "Inactive channel must stop before session or transport")
        for path, method in [(page, "POST"), (endpoint, "GET")]:
            code, _, _, events = request(path, method)
            check(code == 405 and not events, "Invalid method must stop before shared identity")
        for denial in [401, 403, 503]:
            code, body, _, events = request(page, headers={"X-Test-Denial": str(denial)})
            check(code == denial and "data-csrf" not in body and len(events) == 1, "Shared identity denial remains effective")
        code, body, _, _ = request(page, headers={"X-Test-Role": "OTHER"})
        check(code == 403 and "data-csrf" not in body, "Inherited read role must be enforced")
        code, body, response_headers, events = request(page)
        token_match = re.search(r'data-csrf="([a-f0-9]{64})"', body)
        check(code == 200 and token_match is not None, "Authorized page creates a query-scoped CSRF token")
        token = token_match.group(1)
        check(events[0]["page"] == "/sif-registres-aeat.php", "Subview inherits only the existing AEAT menu grant")
        check("frame-ancestors 'self'" in response_headers.get("Content-Security-Policy", ""), "Page framing policy")
        check(body.count("<script") == 1 and 'src="/js/sif-fiscal-workspace.js"' in body, "Only the v2 workspace script is loaded")
        check('id="uc035-history-form"' in body and 'id="uc035-query-form"' not in body,
              "All invoice UI paths use uncapped paginated v2; v1 remains API compatibility only")
        code, body, _, events = request(endpoint, "POST", {"uuid_factura": invoice_uuid.upper()}, {"X-CSRF-Token": token})
        check(code == 200 and json.loads(body)["data"]["invoice"]["UUID_FACTURA"] == invoice_uuid, "Nominal query of exact invoice")
        check([event["phase"] for event in events] == ["open", "persist", "transport"], "Refresh and persist context before the SIF query")
        transport = events[-1]
        check(transport["session_status"] == 1, "Session lock released before transport")
        check(transport["actor"] == "server-reader" and transport["roles"] == ["READER"]
              and transport["payload"] == {"uuid_factura": invoice_uuid}, "Transport receives server identity and only a UUID")
        for bad_headers, expected in [({}, 403), ({"X-CSRF-Token": "a" * 64}, 403),
                                       ({"X-CSRF-Token": token, "Origin": "https://other.invalid"}, 403),
                                       ({"X-CSRF-Token": token, "Origin": "null"}, 403),
                                       ({"X-CSRF-Token": token, "Content-Type": "text/plain"}, 415)]:
            code, _, _, events = request(endpoint, "POST", {"uuid_factura": invoice_uuid}, bad_headers)
            check(code == expected and not any(event["phase"] == "transport" for event in events), "CSRF/origin/type denial before transport")
        invalid_payloads = [[], None, {"uuid_factura": []}, {"uuid_factura": "invalid"},
                            {"uuid_factura": invoice_uuid, "action": "reconcile"},
                            {"uuid_factura": invoice_uuid, "actor_id": "browser-supplied"}]
        for payload in invalid_payloads:
            code, _, _, events = request(endpoint, "POST", payload, {"X-CSRF-Token": token}, raw=json.dumps(payload).encode())
            check(code == 422 and not any(event["phase"] == "transport" for event in events), "Invalid or mutating payload must not reach SIF")
            check(events[-1]["phase"] == "persist", "Shared context persists after rejected payload")
        for raw, expected in [(b"{", 422), (b"x" * 8193, 413),
                              (json.dumps({"uuid_factura": invoice_uuid}).encode() + b" " * 1024, 413)]:
            code, _, _, events = request(endpoint, "POST", headers={"X-CSRF-Token": token}, raw=raw)
            check(code == expected and not any(event["phase"] == "transport" for event in events), "Malformed or oversized JSON rejected")
        for mode, expected in [("403", 403), ("404", 404), ("422", 422), ("503", 503),
                               ("401", 502), ("wrong_invoice", 502), ("wrong_contract", 502)]:
            code, body, _, _ = request(endpoint, "POST", {"uuid_factura": invoice_uuid},
                                      {"X-CSRF-Token": token, "X-Test-Upstream": mode})
            check(code == expected and json.loads(body)["ok"] is False and '"data"' not in body,
                  "Upstream failure must return no fiscal snapshot")

        reads = [{"action": "search", "filters": {}, "limit": 25},
                 {"action": "history", "uuid_factura": invoice_uuid, "limit": 25},
                 {"action": "record", "record_id": "9007199254740993", "limit": 25,
                  "queue_cursor": "opaque.queue", "attempt_cursor": "opaque.attempt"},
                 {"action": "chain"},
                 {"action": "export", "query": {"action": "search", "filters": {}, "limit": 25},
                  "reason": "Auditoria interna"}]
        for read in reads:
            code, body, _, events = request(endpoint, "POST", read, {"X-CSRF-Token": token})
            check(code == 200 and json.loads(body)["data"]["operation"] == read["action"], "V2 operation reaches the fixed read channel")
            transport = events[-1]
            check(transport["actor"] == "server-reader" and transport["roles"] == ["READER"]
                  and transport["session_status"] == 1, "Every operation uses server identity after releasing session lock")
            if read["action"] == "search":
                check(transport["payload"]["filters"] == {}, "Empty search filters remain object across HMAC boundary")
        invalid_reads = [
            {"action": "retry", "record_id": "1"}, {"action": "chain", "complete": True},
            {"action": "search", "filters": {"actor_id": "forged"}},
            {"action": "history", "uuid_factura": invoice_uuid, "cursor": None},
            {"action": "record", "record_id": 9007199254740993},
            {"action": "export", "query": {"action": "chain"}, "reason": "audit"},
            {"action": "export", "query": {"action": "search"}, "reason": ""},
            {"action": "export", "query": {"action": "search"}, "reason": "audit", "authorized_by": "forged"},
        ]
        for read in invalid_reads:
            code, _, _, events = request(endpoint, "POST", read, {"X-CSRF-Token": token})
            check(code == 422 and not any(event["phase"] == "transport" for event in events), "V2 closed grammar rejects before transport")
        for read in reads:
            code, _, _, events = request(endpoint, "POST", read)
            check(code == 403 and not any(event["phase"] == "transport" for event in events), "All v2 operations retain purpose CSRF")
        for read, mode in [(reads[0], "wrong_operation"), (reads[1], "wrong_invoice"),
                           (reads[2], "wrong_record"), (reads[4], "export_tamper"), (reads[4], "export_actor"), (reads[4], "export_query")]:
            code, body, _, _ = request(endpoint, "POST", read, {"X-CSRF-Token": token, "X-Test-Upstream": mode})
            check(code == 502 and '"data"' not in body, "V2 wrong identity/export evidence fails closed")
        code, _, _, _ = request(endpoint, "POST", reads[0], {"X-CSRF-Token": token, "X-Test-Upstream": "409"})
        check(code == 409, "Expired/conflicting cursor remains a recoverable conflict")

        navigation = "/sif-registres-aeat.php"
        for headers in [{"X-Test-Flag": "0"}, {"X-Test-Env": "production"}]:
            code, body, _, events = request(navigation, headers=headers)
            check(code == 503 and "UC009_PANEL_PENDING_CUTOVER" in body and not events,
                  "Discovery OFF/other environment preserves old cutover before identity")
        code, body, _, events = request(navigation, "POST", {})
        check(code == 503 and "UC009_PANEL_PENDING_CUTOVER" in body and not events, "Non-GET cannot open discovery or UC009 runtime")
        code, body, _, events = request(navigation)
        check(code == 200 and 'href="/sif-registre-fiscal.php"' in body
              and [event["phase"] for event in events] == ["open", "persist"], "Authorized menu discovery persists context and exposes only UC035 link")
        check("<script" not in body and "sif-registres-aeat.js" not in body and "retry" not in body,
              "Discovery does not load shared operational JS or actions")
        for denial in [401, 403]:
            code, body, _, _ = request(navigation, headers={"X-Test-Denial": str(denial)})
            check(code == denial and 'href="/sif-registre-fiscal.php"' not in body, "Discovery preserves identity denial")
        code, body, _, _ = request(navigation, headers={"X-Test-Persist-Failure": "1"})
        check(code == 503 and 'href="/sif-registre-fiscal.php"' not in body, "Discovery persist failure does not expose link")
        print(f"UC-035 channel HTTP: {passed} PASS / 0 FAIL; loopback only, identity/transport doubled, no SQL")
    finally:
        server.terminate()
        try:
            server.wait(timeout=5)
        except subprocess.TimeoutExpired:
            server.kill()
            server.wait(timeout=5)
        server_log.close()
