"""Loopback HTTP fixture; no real SIF, credentials, or database."""
import http.server
import subprocess
import threading
from pathlib import Path
import sys

class Handler(http.server.BaseHTTPRequestHandler):
    def do_POST(self):
        body = self.rfile.read(int(self.headers['Content-Length']))
        if self.path == '/disconnect':
            self.close_connection = True
            return
        self.send_response(int(self.path[1:]))
        if self.path == '/302':
            self.send_header('Location', '/200')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *args):
        pass

if __name__ == '__main__':
    server = http.server.HTTPServer(('127.0.0.1', 0), Handler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    try:
        subprocess.run([
            sys.argv[1] if len(sys.argv) > 1 else 'php',
            '-d', 'disable_functions=curl_init', '-d', 'error_reporting=32767',
            '-d', 'display_errors=stderr', '-d', 'log_errors=0',
            str(Path(__file__).with_name('test-php85-http-stream.php')),
            f'http://127.0.0.1:{server.server_port}',
        ], check=True, timeout=30)
    finally:
        server.shutdown()
        server.server_close()
