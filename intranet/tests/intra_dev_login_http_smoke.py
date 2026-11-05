#!/usr/bin/env python3
"""Smoke real del login DEV. Sense guardar ni mostrar secrets.
Execucio: python3 intranet/tests/intra_dev_login_http_smoke.py
Opcions: --preflight (nomes GET) o --self-test (parser local).
No prova altres endpoints i no autoritza cap desplegament.
"""
import argparse
import getpass
from html.parser import HTMLParser
from http.cookiejar import CookieJar
import json
import ssl
import sys
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import HTTPRedirectHandler, HTTPCookieProcessor, HTTPSHandler, Request, build_opener

HOST = "intranet-dev.prisma.cat"
ORIGIN = "https://" + HOST
BASE = ORIGIN  # dedicated DEV virtual host; DocumentRoot is intranet/public/
ROOT_PATH = "/"
COOKIE_NAME = "PRISMA_INTRA_DEV_SESSION"

class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, request, fp, code, msg, headers, newurl):
        return None

class FormParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.forms = []
        self.current = None

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "form":
            self.current = {"action": a.get("action"), "method": a.get("method", "get").lower(), "fields": {}}
            self.forms.append(self.current)
        elif tag == "input" and self.current is not None and a.get("name"):
            self.current["fields"][a["name"]] = a.get("value", "")

    def handle_endtag(self, tag):
        if tag == "form":
            self.current = None

def form(html, field):
    parser = FormParser()
    parser.feed(html)
    matches = [f for f in parser.forms if f["action"] == ROOT_PATH and f["method"] == "post" and field in f["fields"]]
    if len(matches) != 1 or not matches[0]["fields"].get("csrf"):
        raise ValueError("formulari/CSRF de sessio absent o ambigu")
    return matches[0]["fields"]

def main():
    parser = argparse.ArgumentParser(description="Smoke HTTP autenticat, només intranet-dev.prisma.cat/")
    parser.add_argument("--preflight", action="store_true")
    parser.add_argument("--self-test", action="store_true")
    opt = parser.parse_args()
    if opt.self_test:
        assert BASE + ROOT_PATH == "https://intranet-dev.prisma.cat/"
        assert ROOT_PATH == "/"
        assert form('<form action="/" method="post"><input name="csrf" value="a"><input name="password"></form>', "password")["csrf"] == "a"
        assert form('<form action="/" method="post"><input name="csrf" value="b"><input name="action" value="logout"></form>', "action")["csrf"] == "b"
        print(json.dumps({"result": "PASS", "mode": "parser_offline_only"}))
        return 0

    jar = CookieJar()
    opener = build_opener(HTTPSHandler(context=ssl.create_default_context()), HTTPCookieProcessor(jar), NoRedirect())
    passed = []

    def request(method, data=None):
        payload = urlencode(data).encode("utf-8") if data is not None else None
        headers = {"User-Agent": "PrisMa-Intra-Dev-Login-Smoke/1", "Accept": "text/html"}
        if payload is not None:
            headers["Content-Type"] = "application/x-www-form-urlencoded"
            headers["Origin"] = ORIGIN
        req = Request(BASE + "/", data=payload, headers=headers, method=method)
        try:
            resp = opener.open(req, timeout=15)
        except HTTPError as exc:
            resp = exc
        try:
            return resp.code, resp.headers.get("Location", ""), resp.read(1000000).decode("utf-8", "replace")
        finally:
            resp.close()

    def session_cookie():
        cookies = [c.value for c in jar if c.name == COOKIE_NAME and c.domain.lstrip(".") == HOST and c.path == ROOT_PATH and c.secure]
        return cookies[0] if len(cookies) == 1 else None

    try:
        code, _, page = request("GET")
        if code != 200:
            raise ValueError("GET / HTTP " + str(code) + "; verifica el package/manifest privat")
        login = form(page, "password")
        if login.get("username") != "meriem_developer":
            raise ValueError("shell DEV no coincideix amb el contracte aprovat")
        old_cookie = session_cookie()
        if not old_cookie:
            raise ValueError("falta cookie de sessio DEV")
        passed.append("GET_LOGIN_CSRF_COOKIE")
        if opt.preflight:
            print(json.dumps({"result": "PASS", "mode": "GET_ONLY", "checks": passed}))
            return 0

        password = getpass.getpass("Contrasenya DEV (entrada oculta): ")
        if not password:
            raise ValueError("no s'ha introduit contrasenya")
        code, location, _ = request("POST", {"csrf": login["csrf"], "username": "meriem_developer", "password": password})
        password = None
        if code != 303 or location != ROOT_PATH:
            raise ValueError("POST login no acreditat; HTTP " + str(code))
        new_cookie = session_cookie()
        if not new_cookie or new_cookie == old_cookie:
            raise ValueError("no s'ha regenerat la sessio")
        passed.append("LOGIN_303_AND_ROTATION")
        code, _, page = request("GET")
        if code != 200 or "Inici | Intranet DEV" not in page or "Sessió iniciada" not in page:
            raise ValueError("portal autenticat no acreditat; HTTP " + str(code))
        logout = form(page, "action")
        if logout.get("action") != "logout":
            raise ValueError("formulari logout incorrecte")
        passed.append("AUTHENTICATED_HOME")
        code, location, _ = request("POST", {"csrf": logout["csrf"], "action": "logout"})
        if code != 303 or location != ROOT_PATH:
            raise ValueError("logout 303 no acreditat")
        code, _, page = request("GET")
        if code != 200 or "Accés | Intranet DEV" not in page:
            raise ValueError("login no recuperat despres logout")
        form(page, "password")
        passed.append("LOGOUT_AND_LOGIN_REQUIRED")
        print(json.dumps({"result": "PASS", "mode": "REAL_HTTPS_LOGIN", "checks": passed}, ensure_ascii=False))
        return 0
    except (ValueError, URLError, TimeoutError, OSError) as exc:
        print(json.dumps({"result": "FAIL", "checks": passed, "reason": str(exc)}, ensure_ascii=False))
        return 2

if __name__ == "__main__":
    sys.exit(main())
