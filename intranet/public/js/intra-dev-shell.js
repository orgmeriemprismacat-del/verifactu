"use strict";
const toggle = document.getElementById("dev-menu-toggle");
const sidebar = document.querySelector(".sidebar");
if (toggle && sidebar) {
    if (window.matchMedia("(max-width: 991px)").matches) {
        sidebar.classList.remove("active");
        toggle.setAttribute("aria-expanded", "false");
    }
    toggle.addEventListener("click", () => {
        const open = sidebar.classList.toggle("active");
        toggle.setAttribute("aria-expanded", String(open));
    });
}
