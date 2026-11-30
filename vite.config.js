import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";

export default defineConfig({
    plugins: [
        laravel({
            input: [
                "resources/css/app.css",
                "resources/js/admin-core.js",
                "resources/js/pages/pos.js",
                "resources/js/pages/dashboard.js",
                "resources/js/pages/pricing-analytics.js",
                "resources/js/pages/purchases.js",
                "resources/js/pages/inventory.js",
            ],
            refresh: true,
        }),
    ],
});
