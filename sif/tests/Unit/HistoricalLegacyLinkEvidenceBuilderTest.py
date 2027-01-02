"""No-DB synthetic test for the offline trusted-evidence index."""
import base64
import hashlib
import pathlib
import runpy
import urllib.parse

script = pathlib.Path(__file__).resolve().parents[2] / "scripts/build-historical-payment-link-evidence.py"
builder = runpy.run_path(str(script))
build = builder["build_index"]
context = builder["CONTEXT"]
routes = builder["ROUTES"]
count = 0


def check(ok):
    global count
    assert ok
    count += 1


def denied(rows, env="production"):
    try:
        build(rows, env)
    except ValueError:
        check(True)
        return
    raise AssertionError("Expected denial")


for source, route in routes.items():
    token = base64.b64encode(bytes([255, 251, 0, 3]) * 16).decode()
    url = "https://www.prisma.cat/" + route + "/#" + urllib.parse.quote(token, safe="")
    row = {"source": source, "idpag": "12345", "url": url}
    direct = {**row, "url": "http://prisma.cat/" + route + "/" + token}
    expected = hashlib.sha256((context + "production|" + route + "|" + token).encode()).hexdigest()
    data, n = build([row, direct], "production")
    check(n == 1 and data == {expected[:2]: (expected + "\t" + source + "\t12345\n").encode()})
    denied([row, {**row, "idpag": "999"}])
    denied([{**row, "url": url.replace("www.prisma.cat", "pay-dev.prisma.cat")}])
    denied([{**row, "url": url + "!"}])
    denied([{**row, "url": url.replace("/#", "/?x=1#")}])
    denied([{**row, "idpag": "012345"}])
    denied([{**row, "url": url.replace("/" + route + "/", "/another/")}])
    denied([row], "preproduction")
    denied([{**row, "url": url.replace("#", "#ci3.")}])
denied([])
print(f"PASS legacy original link evidence builder: {count} assertions")
