import { parseCurrencyValue } from "./currency-input.js";

/**
 * Register the Alpine component for the live pricing & margin simulator on Edit Product.
 */
export function registerProductPricingCalculator(Alpine) {
    Alpine.data("productPricingCalculator", (config) => ({
        masterCost: Number(config.masterCost || 0),
        fifoCost: Number(config.fifoCost || 0),
        fifoQty: Number(config.fifoQty || 0),
        latestPurchaseCost:
            config.latestPurchaseCost !== null &&
            config.latestPurchaseCost !== undefined
                ? Number(config.latestPurchaseCost)
                : null,
        currentPrice: Number(config.currentPrice || 0),
        initialPrice: Number(config.currentPrice || 0),
        sold30d: Number(config.sold30d || 0),
        thinMarginThreshold: Number(config.thinMarginThreshold ?? 15),
        healthyMarginThreshold: Number(config.healthyMarginThreshold ?? 25),
        costBasis:
            config.latestPurchaseCost !== null &&
            Number(config.latestPurchaseCost) >
                Number(config.fifoQty > 0 ? config.fifoCost : config.masterCost)
                ? "latest_purchase"
                : "effective",
        targetMargin: Number(config.defaultTargetMargin ?? 25),

        init() {
            const priceInput = document.getElementById("price");
            const costInput = document.getElementById("cost_price");

            const syncFromDom = () => {
                if (priceInput) {
                    this.currentPrice = parseCurrencyValue(priceInput.value);
                }
                if (costInput) {
                    this.masterCost = parseCurrencyValue(costInput.value);
                }
            };

            priceInput?.addEventListener("input", syncFromDom);
            costInput?.addEventListener("input", syncFromDom);
            syncFromDom();
        },

        effectiveCost() {
            return this.fifoQty > 0 ? this.fifoCost : this.masterCost;
        },

        basisCost() {
            if (
                this.costBasis === "latest_purchase" &&
                this.latestPurchaseCost !== null
            ) {
                return this.latestPurchaseCost;
            }

            return this.effectiveCost();
        },

        clampedTargetMargin() {
            const val = Number(this.targetMargin);
            if (!Number.isFinite(val)) {
                return 25;
            }

            return Math.min(85, Math.max(1, val));
        },

        suggestedPrice() {
            const base = this.basisCost();
            const marginRatio = this.clampedTargetMargin() / 100;
            if (base <= 0 || marginRatio >= 1) {
                return 0;
            }

            const raw = base / (1 - marginRatio);
            return Math.ceil(raw / 1000) * 1000;
        },

        suggestedMarginPct() {
            const price = this.suggestedPrice();
            const cost = this.basisCost();
            if (price <= 0) {
                return 0;
            }

            return Math.round(((price - cost) / price) * 1000) / 10;
        },

        liveMarginAmount() {
            return this.currentPrice - this.effectiveCost();
        },

        liveMarginPct() {
            if (this.currentPrice <= 0) {
                return 0;
            }

            return (
                Math.round(
                    ((this.currentPrice - this.effectiveCost()) /
                        this.currentPrice) *
                        1000,
                ) / 10
            );
        },

        projectedMonthlyDelta() {
            if (this.sold30d <= 0) {
                return 0;
            }

            return Math.round(
                (this.suggestedPrice() - this.initialPrice) * this.sold30d,
            );
        },

        applySuggestedPrice() {
            const nextPrice = this.suggestedPrice();
            const priceInput = document.getElementById("price");
            if (!priceInput || nextPrice <= 0) {
                return;
            }

            if (window.CurrencyInput) {
                window.CurrencyInput.set(priceInput, nextPrice, {
                    dispatchInput: true,
                });
            } else {
                priceInput.value = String(nextPrice);
                priceInput.dispatchEvent(new Event("input", { bubbles: true }));
            }

            this.currentPrice = nextPrice;
        },

        formatRupiah(amount) {
            const rounded = Math.round(Number(amount || 0));
            const prefix = rounded < 0 ? "-Rp " : "Rp ";
            return (
                prefix +
                new Intl.NumberFormat("id-ID", {
                    maximumFractionDigits: 0,
                }).format(Math.abs(rounded))
            );
        },

        formatNumber(val, decimals = 1) {
            return new Intl.NumberFormat("id-ID", {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            }).format(Number(val || 0));
        },
    }));
}
