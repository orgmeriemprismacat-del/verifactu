#!/usr/bin/env python3
"""Read-only DEV/PRE HTTP probe: no credentials, POST, cookies saved or state changes.

Run from an environment with DNS/HTTPS access:
  python3 intranet/tests/intra_dev_pre_public_http_smoke.py
  python3 intranet/tests/intra_dev_pre_public_http_smoke.py --self-test

Use intra_dev_login_http_smoke.py separately for a human-authorized login.
This probe never certifies authentication, PRE runtime or deployment readiness.
"""
import argparse
import json
import ssl
import sys
from http.cookiejar import CookieJar
from email.message import Message
from urllib.error import HTTPError, URLError
from urllib.parse import urlsplit
from urllib.request import (HTTPRedirectHandler, HTTPSHandler,
                            HTTPCookieProcessor, Request, build_opener)

HOSTS = ("intranet-dev.prisma.cat", "intranet-pre.prisma.cat")
ASSETS_DEV = (
    "/css/intra-dev-access.css",
    "/js/intra-dev-shell.js",
    "/assets/css/general.min.css",
)
PRIVATES = ("/app/IntranetDevAccess.php", "/private/config/intra-dev-access.json")
COOKIE_NAME = "PRISMA_INTRA_DEV_SESSION"


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, request, fp, code, msg, headers, newurl):
        return None


def safe_location(location, host):
    if not location:
        return True
    try:
        parsed = urlsplit(location)
        port = parsed.port
    except ValueError:
        return False
    return (not parsed.scheme and not parsed.netloc and location.startswith("/")) or (
        parsed.scheme == "https" and parsed.hostname == host and
        parsed.username is None and parsed.password is None and
        port in (None, 443))


def cookie_flags(headers, cookie_name=COOKIE_NAME):
    flags = []
    for line in headers.get_all("Set-Cookie", []):
        if cookie_name is not None and line.split("=", 1)[0].strip() != cookie_name:
            continue
        pieces = [p.strip() for p in line.split(";")]
        names = {p.split("=", 1)[0].lower(): (p.split("=", 1)[1] if "=" in p else "")
                 for p in pieces[1:]}
        flags.append({
            "secure": "secure" in names, "httponly": "httponly" in names,
            "strict": names.get("samesite", "").lower() == "strict",
            "path_root": names.get("path") == "/",
            "host_only": "domain" not in names,
        })
    return flags


def perform(host, path, opener, timeout, method="GET"):
    req = Request("https://" + host + path,
                  headers={"User-Agent": "PrisMa-Intra-DevPre-Public-Smoke/1",
                           "Accept": "text/html,*/*;q=0.5"}, method=method)
    try:
        response = opener.open(req, timeout=timeout)
    except HTTPError as exc:
        response = exc
    try:
        code = response.code
        location = response.headers.get("Location", "")
        flags = cookie_flags(response.headers)
        all_flags = cookie_flags(response.headers, cookie_name=None)
        content_type = response.headers.get("Content-Type", "").split(";", 1)[0]
        data = response.read(200000) if method == "GET" else b""
        return {"code": code, "location_safe": safe_location(location, host),
                "cookie_flags": flags, "all_cookie_flags": all_flags,
                "content_type": content_type,
                "form_present": (b'name="password"' in data and b'name="csrf"' in data)}
    finally:
        response.close()


def main():
    args = argparse.ArgumentParser()
    args.add_argument("--self-test", action="store_true")
    args.add_argument("--timeout", type=float, default=8.0)
    opt = args.parse_args()
    if opt.self_test:
        assert safe_location("/", HOSTS[0])
        assert not safe_location("https://intranet-pre.prisma.cat/", HOSTS[0])
        assert not safe_location("http://intranet-dev.prisma.cat/", HOSTS[0])
        assert cookie_flags(Message()) == []
        assert not safe_location("https://intranet-dev.prisma.cat:444/", HOSTS[0])
        print(json.dumps({"status": "PASS", "scope": "OFFLINE_PARSER_ONLY",
                          "http_verified": False}))
        return 0
    report = {"audit": "INTRA_DEV_PRE_READONLY_HTTP", "http_verified": False,
              "login_verified": False, "hosts": {}, "issues": []}
    for host in HOSTS:
        jar = CookieJar()
        opener = build_opener(HTTPSHandler(context=ssl.create_default_context()),
                              HTTPCookieProcessor(jar), NoRedirect())
        try:
            root = perform(host, "/", opener, opt.timeout)
            report["hosts"][host] = {"root_http_status": root["code"],
                                     "redirect_stays_on_host": root["location_safe"],
                                     "login_form_detected": root["form_present"],
                                     "dev_cookie_flags": root["cookie_flags"] if host == HOSTS[0] else []}
            if not root["location_safe"]:
                report["issues"].append(host + ":REDIRECT_CROSSES_HOST")
            if root["code"] != 200:
                report["issues"].append(host + ":ROOT_NOT_200:" + str(root["code"]))
            if host == HOSTS[0]:
                if not root["form_present"] and root["code"] == 200:
                    report["issues"].append("DEV_LOGIN_FORM_NOT_DETECTED")
                if root["code"] == 200 and not root["cookie_flags"]:
                    report["issues"].append("DEV_COOKIE_NOT_OBSERVED")
                for flags in root["cookie_flags"]:
                    if not all(flags.values()):
                        report["issues"].append("DEV_COOKIE_ATTRIBUTE_MISMATCH")
            else:
                if root["cookie_flags"]:
                    report["issues"].append("PRE_REUSES_DEV_COOKIE_NAME")
                if any(not flags["host_only"] for flags in root["all_cookie_flags"]):
                    report["issues"].append("PRE_COOKIE_DOMAIN_SCOPE_TOO_WIDE")
            if host == HOSTS[0]:
                assets = {}
                for path in ASSETS_DEV:
                    asset = perform(host, path, opener, opt.timeout)
                    assets[path] = {"http_status": asset["code"],
                                    "content_type": asset["content_type"]}
                    if asset["code"] != 200:
                        report["issues"].append("DEV_ASSET_NOT_200:" + path)
                report["hosts"][host]["assets"] = assets
                privates = {}
                for path in PRIVATES:
                    private = perform(host, path, opener, opt.timeout, method="HEAD")
                    privates[path] = private["code"]
                    if private["code"] == 200:
                        report["issues"].append("PRIVATE_RESOURCE_PUBLICLY_EXPOSED:" + path)
                report["hosts"][host]["private_path_head_statuses"] = privates
        except (URLError, TimeoutError, OSError) as exc:
            report["hosts"][host] = {"connectivity": "UNVERIFIED",
                                     "error_type": type(exc).__name__}
            report["issues"].append(host + ":DNS_OR_TLS_OR_CONNECTIVITY_UNVERIFIED")
    report["http_verified"] = all("root_http_status" in report["hosts"].get(h, {}) for h in HOSTS)
    report["status"] = "READONLY_HTTP_PASS_AUTH_PENDING" if (
        report["http_verified"] and not report["issues"]) else "READONLY_HTTP_INCOMPLETE_OR_FAILED"
    report["safe_to_deploy"] = False
    print(json.dumps(report, indent=2, ensure_ascii=False))
    return 0 if report["status"] == "READONLY_HTTP_PASS_AUTH_PENDING" else 2


if __name__ == "__main__":
    sys.exit(main())
