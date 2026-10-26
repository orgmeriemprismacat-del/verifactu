"use strict";
(() => {
  const root = document.getElementById("reconciliation-app");
  if (!root) return;
  const el = (id) => document.getElementById(id);
  const message = (text) => { el("message").textContent = text; };
  const states = { RUNNING: "En curs o pendent de reprendre", COMPLETED: "Inventari registrat" };
  const codes = {
    REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED: "Referència present; import pendent de verificar",
    LEGACY_INSCRIPTION_NOT_IN_SNAPSHOT: "Inscripció absent de la captura WEB",
    SIF_INVOICE_NOT_IN_SNAPSHOT: "Document absent de la captura SIF",
    MULTIPLE_INVOICES_REQUIRE_HISTORY_REVIEW: "Cal revisar l’historial de documents",
    DUPLICATE_SNAPSHOT_RELATION: "Relació repetida a la captura",
    ECONOMIC_SCOPE_NOT_VERIFIED: "Verificació econòmica pendent",
    SCOPE_INCOMPLETE: "Captura incompleta",
    UNLINKED_SIF_INVOICE_REQUIRES_SCOPE_REVIEW: "Document sense pont; cal revisar l’abast",
    UNLINKED_LEGACY_INSCRIPTION_REQUIRES_SCOPE_REVIEW: "Inscripció sense pont; cal revisar l’abast"
  };
  let after = 0;
  let busy = false;
  let detailRequest = 0;
  const cell = (row, value) => {
    const td = document.createElement("td"); td.textContent = String(value ?? "—"); row.append(td); return td;
  };
  async function request(payload) {
    const response = await fetch("./actions.php", {
      method: "POST", credentials: "same-origin", cache: "no-store",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": root.dataset.csrf },
      body: JSON.stringify(payload)
    });
    const data = await response.json();
    if (!response.ok || data.ok !== true) throw new Error("No s’ha pogut completar la consulta. Comprova la sessió i els permisos.");
    return data;
  }
  async function detail(uuid) {
    const current = ++detailRequest;
    message("Carregant el lot…");
    try {
      const data = await request({ action: "status", uuid_run: uuid });
      if (current !== detailRequest) return;
      el("run-id").textContent = data.uuid_run;
      const sources = data.summary.source_evidence;
      el("capture-info").textContent = `Captura SIF: ${sources.SIF.captured_at}. Captura WEB: ${sources.WEB.captured_at}.`;
      const reviews = Array.isArray(data.economic_reviews) ? data.economic_reviews : [];
      const limited = data.more_economic_reviews === true ? " (només les 20 més recents)" : "";
      el("review-info").textContent = `Expedient d’incidència: ${data.summary.incident_id}. Revisió econòmica pendent. ${reviews.length} observacions econòmiques vinculades a aquest lot${limited}; cap d’elles acredita la conciliació global.`;
      el("items").replaceChildren();
      for (const item of data.items) {
        const row = document.createElement("tr");
        const observed = item.evidence?.evidence ?? {};
        cell(row, observed.source_type === "INSCRIPCIO" ? observed.source_id : null); cell(row, observed.uuid_factura);
        cell(row, codes[item.DIFFERENCE_CODE] ?? item.DIFFERENCE_CODE);
        cell(row, item.RESOLUTION_STATUS === "RESOLVED" ? "Resolució registrada" : "Pendent de revisió");
        el("items").append(row);
      }
      el("rechecks").replaceChildren();
      for (const recheck of data.revalidations ?? []) {
        const li = document.createElement("li"); const button = document.createElement("button");
        button.type = "button"; button.textContent = `Consultar lot posterior ${recheck.revalidated_run}`;
        button.addEventListener("click", () => detail(recheck.revalidated_run)); li.append(button); el("rechecks").append(li);
      }
      if (!(data.revalidations ?? []).length) {
        const li = document.createElement("li"); li.textContent = "Cap comprovació posterior registrada."; el("rechecks").append(li);
      }
      if (data.more_revalidations === true) {
        const li = document.createElement("li"); li.textContent = "Es mostren les 100 comprovacions més recents. L’auditoria conserva l’historial anterior."; el("rechecks").append(li);
      }
      el("detail").hidden = false; message("Lot carregat.");
    } catch (error) { if (current === detailRequest) { el("detail").hidden = true; message(error.message); } }
  }
  async function page(reset) {
    if (busy) return; busy = true; el("refresh").disabled = true; el("more").disabled = true;
    if (reset) { detailRequest++; after = 0; el("runs").replaceChildren(); el("detail").hidden = true; }
    message("Carregant lots…");
    try {
      const data = await request({ action: "list", after_id: after, limit: 25 });
      for (const run of data.runs) {
        const row = document.createElement("tr");
        cell(row, run.uuid_run); cell(row, run.started_at); cell(row, states[run.status] ?? run.status);
        cell(row, run.expected_items);
        const button = document.createElement("button"); button.type = "button"; button.textContent = "Consultar";
        button.addEventListener("click", () => detail(run.uuid_run)); cell(row, "").append(button); el("runs").append(row);
      }
      after = data.next_after_id; el("more").hidden = data.has_more !== true;
      message(el("runs").children.length ? "Lots carregats." : "Encara no hi ha lots registrats en aquest entorn.");
    } catch (error) { message(error.message); el("more").hidden = true; }
    finally { busy = false; el("refresh").disabled = false; el("more").disabled = false; }
  }
  el("refresh").addEventListener("click", () => page(true));
  el("more").addEventListener("click", () => page(false));
  page(true);
})();
