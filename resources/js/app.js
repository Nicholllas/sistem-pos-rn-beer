import "bootstrap/dist/js/bootstrap.bundle.min.js";
import "admin-lte/dist/js/adminlte.min.js";
import "./admin/currency-input.js";
import "./admin/combobox.js";
import "./admin/crud.js";
import "./admin/purchases.js";
import "./admin/inventory.js";
import "./admin/sidebar.js";
import "./admin/sidebar-status.js";
import { registerSalesTrafficChart } from "./admin/dashboard-traffic.js";
import { registerProductPricingCalculator } from "./admin/product-pricing.js";

import Alpine from "alpinejs";

window.Alpine = Alpine;
registerSalesTrafficChart(Alpine);
registerProductPricingCalculator(Alpine);

Alpine.start();
