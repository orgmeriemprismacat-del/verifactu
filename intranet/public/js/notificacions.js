/* Safata i comptador de notificacions INTRA DEV; les dades sempre provenen de l'API autenticada. */
(() => {
  "use strict";
  const root = document.querySelector("[data-intra-notificacions]");
  const badges = document.querySelectorAll("[data-notificacions-badge]");
  if (!root && badges.length === 0) return;

  const list = root?.querySelector("[data-notificacions-list]");
  const counter = root?.querySelector("[data-notificacions-count]");
  const message = root?.querySelector("[data-notificacions-message]");
  const refreshButton = root?.querySelector("[data-notificacions-refresh]");
  const moreButton = root?.querySelector("[data-notificacions-more]");
  let csrf = "";
  let nextOffset = null;
  let requestSequence = 0;

  function showMessage(value) {
    if (message) message.textContent = value;
  }
  function el(tag, text, className) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = String(text);
    if (className) node.className = className;
    return node;
  }
  function showUnread(total) {
    const count = Number.isInteger(total) && total >= 0 ? total : null;
    if (counter) counter.textContent = count === null ? "—" : String(count);
    badges.forEach(badge => {
      badge.hidden = count === null || count === 0;
      badge.textContent = count !== null && count > 99 ? "99+" : String(count ?? 0);
      const link = badge.closest("a");
      if (link) link.setAttribute("aria-label", count > 0
        ? "Notificacions, " + count + " no llegides" : "Notificacions");
    });
  }

  async function load(append = false) {
    const sequence = ++requestSequence;
    const offset = append && Number.isInteger(nextOffset) ? nextOffset : 0;
    if (moreButton) moreButton.disabled = true;
    showMessage("");
    const response = await fetch("/ajax/notificacions.php?limit=30&offset=" + offset, {
      method: "GET", cache: "no-store", credentials: "same-origin",
      headers: { Accept: "application/json" }
    });
    if (sequence !== requestSequence) return;
    if (response.status === 401 || response.status === 403) {
      csrf = "";
      nextOffset = null;
      if (moreButton) moreButton.hidden = true;
      if (list) list.replaceChildren();
      showUnread(null);
    }
    if (!response.ok) throw new Error(response.status === 403
      ? "No tens permís per consultar aquesta safata."
      : "El servei de notificacions no està disponible.");
    const data = await response.json();
    if (!data.ok || !Array.isArray(data.notifications)
      || typeof data.csrf_token !== "string") {
      throw new Error("Resposta de notificacions invàlida.");
    }
    if (sequence !== requestSequence) return; // Older poll responses cannot undo a read/refresh.
    csrf = data.csrf_token;
    nextOffset = Number.isInteger(data.next_offset) ? data.next_offset : null;
    if (moreButton) {
      moreButton.hidden = nextOffset === null;
      moreButton.disabled = false;
    }
    showUnread(data.unread_total);
    if (!list) return; // The shared header only needs the unread count.

    const fragment = document.createDocumentFragment();
    for (const item of data.notifications) {
      const article = el("article", undefined, "intra-notificacio");
      article.dataset.notificationId = String(item.id);
      if (!item.read_at) article.classList.add("unread");
      const heading = el("h3", item.title || "Notificació");
      const metadata = el("p", [
        item.origin, item.severity, item.status, item.occurred_at
      ].filter(Boolean).join(" · "), "intra-notificacio-meta");
      const description = el("p", item.message || "");
      const actions = el("div", undefined, "intra-notificacio-actions");
      if (!item.read_at) actions.append(makeAction("Marcar com a llegida", "read", item.id));
      actions.append(makeAction("Descartar", "dismiss", item.id));
      article.append(heading, metadata, description, actions);
      fragment.append(article);
    }
    if (append) list.append(fragment);
    else list.replaceChildren(fragment);
    if (!append && data.notifications.length === 0) showMessage("No tens notificacions per mostrar.");
  }

  function makeAction(label, action, notificationId) {
    const button = el("button", label);
    button.type = "button";
    button.addEventListener("click", async () => {
      button.disabled = true;
      try {
        const response = await fetch("/ajax/notificacions.php", {
          method: "POST", credentials: "same-origin", cache: "no-store",
          headers: {
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
            "X-CSRF-Token": csrf
          },
          body: JSON.stringify({ notification_id: notificationId, action })
        });
        if (!response.ok || !(await response.json()).ok) {
          throw new Error("No s'ha pogut desar el canvi.");
        }
        await load();
      } catch (error) {
        showMessage(error?.message || "Error de notificacions.");
        button.disabled = false;
      }
    });
    return button;
  }

  if (moreButton) moreButton.addEventListener("click", () => {
    load(true).catch(error => { moreButton.disabled = false; showMessage(error.message); });
  });
  if (refreshButton) refreshButton.addEventListener("click", () => {
    load().catch(error => showMessage(error.message));
  });
  load().catch(error => { showUnread(null); showMessage(error.message); });

  // Small, same-origin refresh while the tab is visible: no new transport,
  // push channel, SMTP, background worker or access to another user's items.
  let polling = false;
  async function refreshIfVisible() {
    if (document.visibilityState !== "visible" || polling) return;
    polling = true;
    try {
      await load();
    } catch (error) {
      showUnread(null);
      showMessage(error?.message || "No es poden consultar les notificacions.");
    } finally {
      polling = false;
    }
  }
  window.setInterval(refreshIfVisible, 60000);
  document.addEventListener("visibilitychange", () => {
    if (document.visibilityState === "visible") refreshIfVisible();
  });
})();
