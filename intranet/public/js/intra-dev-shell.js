"use strict";
const toggle = document.getElementById("dev-menu-toggle");
const sidebar = document.getElementById("dev-sidebar");
if (toggle && sidebar) {
    const workspace = Boolean(sidebar.closest(".intra-workspace"));
    const mobile = window.matchMedia("(max-width: 991px)");
    function setMenu(open) {
        if (!open && sidebar.contains(document.activeElement)) toggle.focus();
        sidebar.classList.toggle("active", open);
        toggle.setAttribute("aria-expanded", String(open));
        if (workspace || mobile.matches) {
            sidebar.inert = !open;
            sidebar.setAttribute("aria-hidden", String(!open));
        } else {
            sidebar.inert = false;
            sidebar.removeAttribute("aria-hidden");
        }
    }
    setMenu(!mobile.matches && sidebar.classList.contains("active"));
    toggle.addEventListener("click", () => setMenu(!sidebar.classList.contains("active")));
    document.addEventListener("keydown", event => {
        if (event.key === "Escape" && sidebar.classList.contains("active")) {
            setMenu(false);
            toggle.focus();
        }
    });
    mobile.addEventListener("change", () => setMenu(false));
}
