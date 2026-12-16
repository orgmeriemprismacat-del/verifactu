"""Local-only HTTP server for PHP 8.4/8.5 transport checks; no live endpoints."""
import http.server
import re
import subprocess
import sys
import threading
from pathlib import Path

class Handler(http.server.BaseHTTPRequestHandler):
    redirect_hits = 0

    def do_GET(self):
        if self.path == '/redirect-target':
            type(self).redirect_hits += 1
        self.send_error(404)

    def do_POST(self):
        if self.path == '/redirect-target':
            type(self).redirect_hits += 1
            self.send_error(404)
            return
        body = self.rfile.read(int(self.headers['Content-Length']))
        if self.path == '/disconnect':
            self.close_connection = True
            return
        status = 200
        if self.path == '/redirect':
            status = 302
        elif re.fullmatch(r'/status/(200|302|422|503)', self.path):
            status = int(self.path.split('/')[-1])
        elif re.fullmatch(r'/size/\d+', self.path):
            size = int(self.path.split('/')[-1])
            if not 0 <= size <= 20971522:
                self.send_error(400)
                return
            body = b'x' * size
        else:
            self.send_error(404)
            return
        self.send_response(status)
        if self.path == '/redirect':
            self.send_header('Location', '/redirect-target')
        self.send_header('X-Fixture', 'local')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        try:
            self.wfile.write(body)
        except (BrokenPipeError, ConnectionResetError):
            pass

    def log_message(self, *_):
        pass

if __name__ == '__main__':
    server = http.server.HTTPServer(('127.0.0.1', 0), Handler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    try:
        subprocess.run([
            sys.argv[1] if len(sys.argv) > 1 else 'php',
            '-d', 'disable_functions=curl_init', '-d', 'error_reporting=32767',
            '-d', 'display_errors=stderr', '-d', 'log_errors=0',
            str(Path(__file__).with_name('test-php85-http-stream-clients.php')),
            f'http://127.0.0.1:{server.server_port}',
        ], check=True, timeout=90)
        if Handler.redirect_hits:
            raise AssertionError(f'Unexpected redirected requests: {Handler.redirect_hits}')
        print('PASS no requests reached the redirect target')
    finally:
        server.shutdown()
        server.server_close()
