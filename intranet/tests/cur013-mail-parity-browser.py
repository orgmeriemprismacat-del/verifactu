"""Compare the recovered signed email HTML with golden captures of the original.
Run: python intranet/tests/cur013-mail-parity-browser.py [--render-json file]
The PHP CLI produces the tested signed HTML when --render-json is not provided.
All remote images get the same local stand-in; no live mailbox/images/SMTP.
"""
import argparse
import io
import json
import os
from pathlib import Path
import re
import subprocess

from PIL import Image, ImageChops
from playwright.sync_api import sync_playwright

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--render-json", type=Path)
args = parser.parse_args()
data = json.loads(args.render_json.read_text() if args.render_json else subprocess.check_output(
    [os.environ.get("PHP", "php"), str(Path(__file__).with_name("cur013-mail-parity-no-db.php")), "--render-json"], text=True
))
assert len(data["cases"]) == 10
# Both versions point to the exact same five external images, verified by the
# byte-for-byte signature test. Using a deterministic stand-in isolates layout.
buf = io.BytesIO()
Image.new("RGB", (30, 30), "#496baa").save(buf, format="PNG")
png = buf.getvalue()
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get("CHROMIUM"), args=["--no-sandbox", "--disable-dev-shm-usage"])
    try:
        for width in (375, 800):
            page = browser.new_page(viewport={"width": width, "height": 1000}, device_scale_factor=1)
            page.route("**/*", lambda route: route.fulfill(status=200, content_type="image/png", body=png)
                       if route.request.resource_type == "image" else route.abort())

            def render(body):
                page.set_content('<!doctype html><html lang="ca"><head><meta charset="UTF-8"></head><body>'
                                 + body + "</body></html>", wait_until="load")
                text = re.sub(r"\s+", " ", page.locator("body").inner_text()).strip()
                image = Image.open(io.BytesIO(page.screenshot(full_page=True))).convert("RGB")
                return text, image

            for case in data["cases"]:
                reference, original = render(case["reference_body"] + data["legacy_signature"])
                actual, current = render(case["actual_signed"])
                assert reference == actual, (width, case["id"], "visible text")
                assert original.size == current.size and not ImageChops.difference(original, current).getbbox(), (
                    width, case["id"], "rendered pixels")
                print(f"{width}px {case['id']}: text and pixels PASS")
            page.close()
    finally:
        browser.close()
