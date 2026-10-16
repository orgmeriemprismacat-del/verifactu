#!/usr/bin/env python3
"""Loopback PHP server: release boundaries only, no SIF/DB/session activation."""
from pathlib import Path
import json
import socket
import subprocess
import time
import urllib.error
import urllib.request

root = Path(__file__).resolve().parents[1]
with socket.socket() as listener:
    listener.bind(('127.0.0.1', 0))
    port = listener.getsockname()[1]
server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', str(root)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
passed = 0
try:
    for _ in range(40):
        try:
            with socket.create_connection(('127.0.0.1', port), timeout=.2):
                break
        except OSError:
            time.sleep(.05)
    else:
        raise RuntimeError('PHP loopback server did not start')
    endpoints = {
        '/alumnes-pagaments.php': 503,
        '/ajax/alumnes/buscarInfomacioPagament.php': 503,
        '/ajax/alumnes/mostrarModalInfoPag.php': 503,
        '/ajax/alumnes/efectuarPagament.php': 503,
        '/ajax/alumnes/enviarRebutManual.php': 503,
        '/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php': 410,
        '/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php': 410,
    }
    for path, expected in endpoints.items():
        for method in ['GET', 'POST', 'PUT', 'DELETE', 'HEAD']:
            request = urllib.request.Request(f'http://127.0.0.1:{port}{path}', method=method,
                data=b'{"uuid_factura":"untrusted"}' if method in ['POST','PUT'] else None,
                headers={'Content-Type':'application/json', 'X-CSRF-Token':'invalid'})
            try:
                response = urllib.request.urlopen(request, timeout=2)
            except urllib.error.HTTPError as error:
                response = error
            with response:
                body = response.read()
                assert response.status == expected, (path, method, response.status)
                assert 'no-store' in response.headers.get('Cache-Control', ''), path
                assert response.headers.get('Set-Cookie') is None, path
                if method != 'HEAD':
                    payload = json.loads(body)
                    assert payload['ok'] is False, (path, method)
                    assert b'PHP Warning' not in body and b'PHP Fatal' not in body, path
                passed += 1
                print(f'PASS {method} {path}: {expected}, no session cookie')
    print(f'UC002 loopback HTTP boundaries: {passed} passed, 0 failed')
finally:
    server.terminate()
    server.wait(timeout=5)
