"use strict";
// Actual panel JS/template + browser fixtures; no PHP session/HMAC/MySQL claims.
const { chromium } = require("playwright");
const fs = require("node:fs");
const path = require("node:path");
const assert = require("node:assert/strict");
const dir = path.join(__dirname, "../public/sif/reconciliacio");
const a = "aaaaaaaa-1111-4111-8111-000000000001";
const b = "bbbbbbbb-1111-4111-8111-000000000002";
let passed = 0;
function check(value, name) { assert.ok(value, name); console.log("PASS " + name); passed++; }
(async () => {
  const browser = await chromium.launch({ headless: true });
  try {
    const page = await browser.newPage();
    let deny = false;
    let slowA = false;
    const payloads = [];
    await page.route("**/*", async (route) => {
      const req = route.request(); const url = new URL(req.url());
      if (url.pathname === "/actions.php") {
        const payload = req.postDataJSON(); payloads.push(payload);
        assert.equal(req.headers()["x-csrf-token"], "synthetic-csrf");
        if (deny) return route.fulfill({ status: 403, contentType: "application/json", body: '{"ok":false}' });
        if (payload.action === "list") {
          const second = payload.after_id > 0;
          return route.fulfill({ contentType: "application/json", body: JSON.stringify({ ok: true,
            runs: [{ id: second ? 2 : 1, uuid_run: second ? b : a, started_at: "2026-10-16 10:00:00", status: "COMPLETED", expected_items: 2 }],
            next_after_id: second ? 2 : 1, has_more: !second }) });
        }
        if (slowA && payload.uuid_run === a) await new Promise(r => setTimeout(r, 200));
        return route.fulfill({ contentType: "application/json", body: JSON.stringify({ ok: true, uuid_run: payload.uuid_run,
          summary: { incident_id: 7, source_evidence: { SIF: { captured_at: "2026-10-16T10:00:00Z" }, WEB: { captured_at: "2026-10-16T10:01:00Z" } } },
          items: [{ DIFFERENCE_CODE: '<img src=x onerror="window.compromised=true">', RESOLUTION_STATUS: "PENDING",
            evidence: { evidence: { source_id: "101", uuid_factura: a } } }], revalidations: [] }) });
      }
      if (url.pathname === "/app.js" || url.pathname === "/style.css") return route.fulfill({
        contentType: url.pathname.endsWith("js") ? "application/javascript" : "text/css",
        body: fs.readFileSync(path.join(dir, url.pathname.slice(1)), "utf8") });
      if (url.pathname === "/") {
        const source = fs.readFileSync(path.join(dir, "index.php"), "utf8");
        return route.fulfill({ contentType: "text/html", body: source.slice(source.indexOf("<!doctype html>"))
          .replace(/<\?=[\s\S]*?\?>/g, "synthetic-csrf") });
      }
      return route.abort();
    });
    await page.goto("http://uc082.test/");
    await page.locator("#runs tr").first().waitFor();
    check(await page.locator("#runs tr").count() === 1, "initial page loads");
    check((await page.locator("#runs").innerText()).includes("Inventari registrat"), "completed is shown as inventory, not reconciliation success");
    await page.locator("#more").click();
    await page.waitForFunction(() => document.querySelectorAll("#runs tr").length === 2);
    check(await page.locator("#runs tr").count() === 2, "pagination appends the next run");
    await page.locator("#runs tr button").first().click();
    await page.locator("#detail").waitFor({ state: "visible" });
    check((await page.locator("#review-info").innerText()).includes("Revisió econòmica pendent"), "economic review remains explicit");
    check(await page.locator("#items img").count() === 0 && (await page.locator("#items").innerText()).includes("<img"), "diagnostic content is text, never HTML");
    check(await page.evaluate(() => window.compromised !== true), "diagnostic text cannot execute script");
    slowA = true;
    await page.locator("#runs tr button").first().click();
    await page.locator("#runs tr button").nth(1).click();
    await page.waitForFunction(uuid => document.getElementById("run-id").textContent === uuid, b);
    await page.waitForTimeout(300);
    check(await page.locator("#run-id").innerText() === b, "older detail response cannot replace the latest selection");
    deny = true;
    await page.locator("#runs tr button").first().click();
    await page.waitForFunction(() => document.getElementById("message").textContent.includes("permisos"));
    check(await page.locator("#detail").isHidden(), "denied response hides stale detail");
    check(payloads.every(p => ["list", "status"].includes(p.action)), "panel only sends read actions");
    console.log(`${passed} PASS / 0 FAIL; BROWSER FIXTURES ONLY`);
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
