"""Real Chromium regression of the QA controls with intercepted HTTP (no SMTP/DB).

CHROMIUM=/path/to/chromium python intranet/tests/cur013-qa-variants-browser.py
Requires Python Playwright and a local Chromium/browser installation.
"""
import os
import re
from pathlib import Path
from urllib.parse import parse_qs

from playwright.sync_api import sync_playwright

BASE = Path(__file__).resolve().parents[1]
PAGE = BASE / "app/pages/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.php"
JS = BASE / "public/js/cur013-qa-variants.js"
# Use the actual literal fragment of the PHP portal rather than a second hand-built DOM.
block = PAGE.read_text().split("if ($channel === 'qa') {", 1)[1]
block = block.split(";", 1)[0]
markup = "".join(re.findall(r"'([^']*)'", block))
assert 'data-qa-variant-suite' in markup and 'cur013-qa-variants.js' in markup

with sync_playwright() as pw:
    executable = os.environ.get("CHROMIUM")
    browser = pw.chromium.launch(executable_path=executable, args=["--no-sandbox"])
    try:
        # Success for both, duplicate, uncertainty and blocked/retry paths.
        scenarios = [
            (["sent", "sent"], ["2/2 acceptats", "2/2 acceptats"], [True, True]),
            (["duplicate", "review"], ["Parella ja confirmada", "Enviament incert"], [True, True]),
            (["blocked", "http_error"], ["Enviament bloquejat", "Resultat incert"], [False, True]),
        ]
        for width in (375, 1280):
            for statuses, expected, finished in scenarios:
                page = browser.new_page(viewport={"width": width, "height": 800})
                page.set_default_timeout(5000)
                posts, errors = [], []
                page.on("pageerror", lambda error: errors.append(str(error)))

                def route_handler(route):
                    req = route.request
                    if req.method == "GET" and "/js/" in req.url:
                        assert "/js/cur013-qa-variants.js?" in req.url
                        return route.fulfill(content_type="application/javascript", body=JS.read_text())
                    if req.method == "GET":
                        return route.fulfill(content_type="text/html; charset=utf-8",
                            body='<!doctype html><meta name="avis-csrf" content="fixture">' + markup)
                    assert req.method == "POST"
                    assert req.url == "https://test.invalid/tots/"
                    assert req.headers["x-csrf-token"] == "fixture"
                    posts.append(parse_qs(req.post_data or ""))
                    status = statuses[len(posts) - 1]
                    if status == "http_error":
                        return route.fulfill(status=503, body="Unavailable")
                    return route.fulfill(json={"status": status})

                page.route("https://test.invalid/**", route_handler)
                page.goto("https://test.invalid/tots/")
                assert not posts
                for index, variant in enumerate(("entity", "response")):
                    button = page.locator(f'[data-qa-variant="{variant}"]')
                    output = page.locator(f'[data-qa-result="{variant}"]')
                    button.click()
                    output.get_by_text(expected[index], exact=False).wait_for()
                    assert button.is_disabled() == finished[index]
                    assert len(posts) == index + 1
                assert posts == [
                    {"channel": ["qa"], "qa_variant": ["entity"]},
                    {"channel": ["qa"], "qa_variant": ["response"]},
                ]
                assert not errors, errors
                page.close()
                print(f"PASS {width}px {statuses}")
    finally:
        browser.close()
