import { registerProductPricingCalculator } from "../admin/product-pricing.js";

function registerComponent(Alpine) {
    if (!Alpine || window.__rnbeerPricingRegistered) {
        return;
    }

    window.__rnbeerPricingRegistered = true;
    registerProductPricingCalculator(Alpine);
}

if (window.Alpine) {
    registerComponent(window.Alpine);
} else {
    document.addEventListener("alpine:init", () => registerComponent(window.Alpine), {
        once: true,
    });
}
