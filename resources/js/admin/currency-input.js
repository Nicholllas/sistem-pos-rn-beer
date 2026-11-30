/**
 * Global Indonesian Currency Input Formatter (`id-ID` style: 1.000.000[,00]).
 *
 * Keeps a companion hidden input carrying the clean numeric string so forms
 * (including programmatic `form.submit()`) and Laravel `numeric` validation
 * receive exact machine-readable numbers without breaking UX.
 */

const CURRENCY_SELECTOR = ".js-currency-input";

/**
 * Normalize an initial value (including DB decimals like "25000.00") into
 * canonical raw numeric string ("25000" or "25000.5").
 */
function normalizeInitialValue(value, allowDecimal = false) {
    const raw = String(value ?? "").trim();

    if (raw === "") {
        return "";
    }

    // Handle database decimal strings such as "25000.00" or "1000000.50"
    if (/^-?\d+\.\d{1,2}$/.test(raw)) {
        const [intPart, decPart] = raw.split(".");
        const cleanInt = intPart.replace(/^0+(?=\d)/, "") || "0";

        if (!allowDecimal || /^0+$/.test(decPart)) {
            return cleanInt;
        }

        const trimmedDec = decPart.replace(/0+$/, "");
        return trimmedDec !== "" ? `${cleanInt}.${trimmedDec}` : cleanInt;
    }

    return sanitizeToCanonicalRaw(raw, allowDecimal);
}

/**
 * Strip Indonesian thousand dots (.) and non-numeric characters into
 * canonical raw string ("1000000" or "1000000.5").
 */
function sanitizeToCanonicalRaw(value, allowDecimal = false) {
    const str = String(value ?? "").trim();

    if (str === "") {
        return "";
    }

    if (!allowDecimal) {
        const digits = str.replace(/\D/g, "");
        if (digits === "") {
            return "";
        }

        return digits.replace(/^0+(?=\d)/, "");
    }

    // In Indonesian entry: "." is thousand separator, "," is decimal separator.
    const commaIndex = str.indexOf(",");
    let intRaw = commaIndex >= 0 ? str.slice(0, commaIndex) : str;
    let decRaw = commaIndex >= 0 ? str.slice(commaIndex + 1) : "";

    intRaw = intRaw.replace(/\D/g, "").replace(/^0+(?=\d)/, "");
    decRaw = decRaw.replace(/\D/g, "").slice(0, 2);

    if (intRaw === "" && decRaw === "" && commaIndex < 0) {
        return "";
    }

    const safeInt = intRaw === "" ? "0" : intRaw;

    if (commaIndex >= 0) {
        return `${safeInt}.${decRaw}`;
    }

    return safeInt;
}

/**
 * Format canonical raw string ("1000000" or "1000000.5") to Indonesian display ("1.000.000" or "1.000.000,5").
 */
export function formatIndonesianCurrency(rawString, allowDecimal = false) {
    if (rawString === "" || rawString === null || rawString === undefined) {
        return "";
    }

    const str = String(rawString);
    const hasDot = str.includes(".");
    const [intPart, decPart = ""] = hasDot ? str.split(".") : [str, ""];
    const cleanInt = (intPart.replace(/\D/g, "").replace(/^0+(?=\d)/, "")) || (str !== "" ? "0" : "");

    if (cleanInt === "") {
        return "";
    }

    const groupedInt = cleanInt.replace(/\B(?=(\d{3})+(?!\d))/g, ".");

    if (allowDecimal && hasDot) {
        return `${groupedInt},${decPart.slice(0, 2)}`;
    }

    return groupedInt;
}

/**
 * Parse either a formatted Indonesian currency string ("1.000.000,50") or a raw
 * JS/DB numeric string ("1000000.50") into a finite non-negative number.
 */
export function parseCurrencyValue(value, allowDecimal = false) {
    if (typeof value === "number") {
        return Number.isFinite(value) && value >= 0 ? value : 0;
    }

    const str = String(value ?? "").trim();
    if (str === "") {
        return 0;
    }

    let canonical;

    if (/^\d+\.\d{1,2}$/.test(str)) {
        // Unambiguously standard DB float (e.g. "25000.00" or "1500.5")
        canonical = str;
    } else if (str.includes(",")) {
        // Indonesian comma decimal ("1.000.000,50")
        const [intPart, decPart] = str.split(",");
        const cleanInt = intPart.replace(/\D/g, "") || "0";
        const cleanDec = decPart.replace(/\D/g, "").slice(0, 2);
        canonical = cleanDec ? `${cleanInt}.${cleanDec}` : cleanInt;
    } else {
        // Integer with thousand dots ("1.000.000")
        canonical = str.replace(/\D/g, "");
    }

    const parsed = Number.parseFloat(canonical);
    if (!Number.isFinite(parsed) || parsed < 0) {
        return 0;
    }

    return allowDecimal ? parsed : Math.floor(parsed);
}

/**
 * Count significant input characters (digits + comma) before caret position.
 */
function countSignificantCharsBeforeCaret(text, caretPos) {
    let count = 0;

    for (let i = 0; i < Math.min(caretPos, text.length); i++) {
        const ch = text[i];
        if ((ch >= "0" && ch <= "9") || ch === ",") {
            count++;
        }
    }

    return count;
}

/**
 * Find caret offset in formatted string matching the N-th significant char.
 */
function caretOffsetForSignificantCount(formatted, targetCount) {
    if (targetCount <= 0) {
        return 0;
    }

    let seen = 0;
    for (let i = 0; i < formatted.length; i++) {
        const ch = formatted[i];
        if ((ch >= "0" && ch <= "9") || ch === ",") {
            seen++;
            if (seen === targetCount) {
                return i + 1;
            }
        }
    }

    return formatted.length;
}

function getMirrorInput(displayInput) {
    return displayInput._currencyMirrorInput || null;
}

function applyCanonicalToInputs(displayInput, canonicalRaw, preserveCaret = false) {
    const allowDecimal = displayInput.dataset.currencyDecimal === "true";
    const oldVal = displayInput.value;
    const oldCaret = displayInput.selectionStart ?? oldVal.length;
    const sigCount = preserveCaret ? countSignificantCharsBeforeCaret(oldVal, oldCaret) : 0;

    const formatted = formatIndonesianCurrency(canonicalRaw, allowDecimal);

    if (displayInput.value !== formatted) {
        displayInput.value = formatted;
    }

    // Backend numeric mirror strips trailing dot if comma has no decimals yet ("1000.")
    const backendRaw = canonicalRaw.endsWith(".")
        ? canonicalRaw.slice(0, -1)
        : canonicalRaw;

    displayInput.dataset.currencyRaw = backendRaw;

    const mirror = getMirrorInput(displayInput);
    if (mirror) {
        mirror.value = backendRaw;
    }

    if (preserveCaret && document.activeElement === displayInput) {
        const nextCaret = caretOffsetForSignificantCount(formatted, sigCount);
        try {
            displayInput.setSelectionRange(nextCaret, nextCaret);
        } catch {
            // Ignore selection errors on non-focusable states
        }
    }
}

export function attachCurrencyInput(input) {
    if (!input || input.dataset.currencyBound === "true") {
        return;
    }

    const allowDecimal = input.dataset.currencyDecimal === "true";
    const initialRaw = normalizeInitialValue(input.value, allowDecimal);

    // Move field name to companion hidden mirror so server receives clean number
    const fieldName = input.getAttribute("name");
    if (fieldName) {
        const mirror = document.createElement("input");
        mirror.type = "hidden";
        mirror.name = fieldName;
        mirror.value = initialRaw;
        mirror.dataset.currencyMirror = "true";

        input.removeAttribute("name");
        input.dataset.currencyName = fieldName;
        input.insertAdjacentElement("afterend", mirror);
        input._currencyMirrorInput = mirror;
    }

    // Upgrade number input to text so "." thousand separators render reliably
    if (input.type === "number") {
        input.type = "text";
    }

    input.removeAttribute("step");
    input.removeAttribute("min");
    input.setAttribute("inputmode", allowDecimal ? "decimal" : "numeric");
    input.setAttribute("autocomplete", "off");
    input.dataset.currencyBound = "true";

    applyCanonicalToInputs(input, initialRaw, false);

    input.addEventListener("input", () => {
        if (input.dataset.currencySyncing === "true") {
            return;
        }

        const canonical = sanitizeToCanonicalRaw(input.value, allowDecimal);
        applyCanonicalToInputs(input, canonical, true);
    });

    input.addEventListener("blur", () => {
        const defaultZero = input.dataset.currencyDefaultZero === "true";
        let canonical = sanitizeToCanonicalRaw(input.value, allowDecimal);

        if (canonical === "" && defaultZero) {
            canonical = "0";
        } else if (canonical.endsWith(".")) {
            canonical = canonical.slice(0, -1);
        }

        applyCanonicalToInputs(input, canonical, false);
    });
}

export function setCurrencyInputValue(input, value, { dispatchInput = false } = {}) {
    if (!input) {
        return;
    }

    if (input.dataset.currencyBound !== "true") {
        attachCurrencyInput(input);
    }

    const allowDecimal = input.dataset.currencyDecimal === "true";
    const canonical =
        value === "" || value === null || value === undefined
            ? ""
            : normalizeInitialValue(value, allowDecimal);

    input.dataset.currencySyncing = "true";
    applyCanonicalToInputs(input, canonical, false);
    delete input.dataset.currencySyncing;

    if (dispatchInput) {
        input.dispatchEvent(new Event("input", { bubbles: true }));
    }
}

export function initCurrencyInputs(root = document) {
    root.querySelectorAll(CURRENCY_SELECTOR).forEach((input) => {
        attachCurrencyInput(input);
    });
}

function startObserver() {
    initCurrencyInputs(document);

    if (typeof MutationObserver === "undefined" || !document.body) {
        return;
    }

    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
                if (!(node instanceof Element)) {
                    return;
                }

                if (node.matches(CURRENCY_SELECTOR)) {
                    attachCurrencyInput(node);
                }

                if (node.querySelectorAll) {
                    initCurrencyInputs(node);
                }
            });
        });
    });

    observer.observe(document.body, {
        childList: true,
        subtree: true,
    });
}

window.CurrencyInput = {
    parse: parseCurrencyValue,
    format: formatIndonesianCurrency,
    set: setCurrencyInputValue,
    init: initCurrencyInputs,
};

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", startObserver);
} else {
    startObserver();
}
