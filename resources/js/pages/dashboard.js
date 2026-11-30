import { registerSalesTrafficChart } from "../admin/dashboard-traffic.js";

function registerComponent(Alpine) {
    if (!Alpine || window.__rnbeerTrafficRegistered) {
        return;
    }

    window.__rnbeerTrafficRegistered = true;
    registerSalesTrafficChart(Alpine);
}

if (window.Alpine) {
    registerComponent(window.Alpine);
} else {
    document.addEventListener("alpine:init", () => registerComponent(window.Alpine), {
        once: true,
    });
}
