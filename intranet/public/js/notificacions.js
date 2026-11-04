/* Safata de notificacions INTRANET. Només presenta registres assignats al servidor. */
(() => {
  "use strict";
  const root = document.querySelector("[data-intra-notificacions]");
  if (!root) return;

  const list = root.querySelector("[data-notificacions-list]");
  const counter = root.querySelector("[data-notificacions-count]");
  const message = root.querySelector("[data-notificacions-message]");
  const refreshButton = root.querySelector("[data-notificacions-refresh]");
  let csrf = "";

  function showMessage(value) {
    if (message) message.textContent = value;
  }
  function el(tag, text, className) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = String(text);
    if (className) node.className = className;
    return node;
  }
  async function load() {
    if (!list) return;
    showMessage("");
    const response = await fetch("/intranet-dev/ajax/notificacions.php?limit=30", {
      method: "GET", cache: "no-store", credentials: "same-origin",
      headers: { Accept: "application/json" }
    });
    if (!response.ok) throw new Error("El servei de notificacions no està disponible");
    const data = await response.json();
    if (!data.ok || !Array.isArray(data.notifications) || typeof data.csrf_token !== "string") {
      throw new Error("Resposta de notificacions invàlida");
    }
    csrf = data.csrf_token;
    const fragment = document.createDocumentFragment();
    for (const item of data.notifications) {
      const article = el("article", undefined, "intra-notificacio");
      const heading = el("h3", item.title || "Notificació");
      const metadata = el("p", [item.origin, item.severity, item.status].filter(Boolean).join(" · "));
      const description = el("p", item.message || "");
      const actions = el("div");
      if (!item.read_at) actions.append(makeAction("Marcar com a llegida", "read", item.id));
      actions.append(makeAction("Descartar", "dismiss", item.id));
      article.append(heading, metadata, description, actions);
      fragment.append(article);
    }
    list.replaceChildren(fragment);
    if (counter) counter.textContent = Number.isInteger(data.unread_total)
      ? String(data.unread_total) : "—";
    if (!data.notifications.length) showMessage("No tens notificacions pendents.");
  }

  function makeAction(label, action, notificationId) {
    const button = el("button", label);
    button.type = "button";
    button.addEventListener("click", async () => {
      button.disabled = true;
      try {
        const response = await fetch("/intranet-dev/ajax/notificacions.php", {
          method: "POST",
          credentials: "same-origin", cache: "no-store",
          headers: {
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
            "X-CSRF-Token": csrf
          },
          body: JSON.stringify({ notification_id: notificationId, action })
        });
        if (!response.ok || !(await response.json()).ok) {
          throw new Error("No s'ha pogut desar el canvi");
        }
        await load();
      } catch (error) {
        showMessage(error.message || "Error de notificacions");
        button.disabled = false;
      }
    });
    return button;
  }

  if (refreshButton) {
    refreshButton.addEventListener("click", () => load().catch(error => showMessage(error.message)));
  }
  load().catch(error => showMessage(error.message));
})();
