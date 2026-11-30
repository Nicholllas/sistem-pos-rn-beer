import "bootstrap/dist/js/bootstrap.bundle.min.js";
import "admin-lte/dist/js/adminlte.min.js";
import "./admin/currency-input.js";
import "./admin/combobox.js";
import "./admin/crud.js";
import "./admin/sidebar.js";
import "./admin/sidebar-status.js";

import Alpine from "alpinejs";

window.Alpine = Alpine;

function bootAlpine() {
    if (window.__rnbeerAlpineStarted) {
        return;
    }

    window.__rnbeerAlpineStarted = true;
    Alpine.start();
}

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bootAlpine, { once: true });
} else {
    bootAlpine();
}
