const HEALTH_COOLDOWN_MS = 120_000;
const KEY_CHECKED_AT = "rnbeer_health_checked_at";
const KEY_LABEL_TIME = "rnbeer_health_label_time";

/**
 * Memantau koneksi ke server & database dari footer sidebar tanpa membebani setiap pindah menu.
 */
function initSidebarSystemStatus() {
    const container = document.querySelector("[data-sidebar-status]");
    if (!container) {
        return;
    }

    const healthUrl = container.dataset.healthUrl;
    if (!healthUrl) {
        return;
    }

    const trigger = container.querySelector("[data-status-refresh]");
    const labelEl = container.querySelector("[data-status-label]");
    const metaEl = container.querySelector("[data-status-meta]");

    let inFlight = false;
    let pollTimerId = null;

    function readStorage(key) {
        try {
            return window.sessionStorage.getItem(key);
        } catch {
            return null;
        }
    }

    function writeStorage(key, value) {
        try {
            window.sessionStorage.setItem(key, value);
        } catch {
            // Abaikan error storage pada mode privasi ketat.
        }
    }

    function setState(state, label, meta) {
        container.classList.remove("is-online", "is-checking", "is-offline");
        container.classList.add(state);

        if (labelEl) {
            labelEl.textContent = label;
        }
        if (metaEl) {
            metaEl.textContent = meta;
        }
    }

    function markHealthy(timeLabel) {
        const cleanTime = timeLabel || "";
        const nowTs = String(Date.now());
        writeStorage(KEY_CHECKED_AT, nowTs);
        if (cleanTime) {
            writeStorage(KEY_LABEL_TIME, cleanTime);
        }

        setState(
            "is-online",
            "Server terhubung",
            cleanTime ? `DB aktif · ${cleanTime}` : "Database & sesi aktif",
        );
    }

    function isCooldownActive() {
        const lastChecked = Number.parseInt(
            readStorage(KEY_CHECKED_AT) || "0",
            10,
        );

        return Number.isFinite(lastChecked) && lastChecked > 0
            ? Date.now() - lastChecked < HEALTH_COOLDOWN_MS
            : false;
    }

    async function checkConnection({ force = false } = {}) {
        if (inFlight) {
            return;
        }

        if (typeof navigator !== "undefined" && navigator.onLine === false) {
            setState(
                "is-offline",
                "Jaringan terputus",
                "Periksa Wi-Fi / LAN kasir",
            );
            return;
        }

        if (!force && isCooldownActive()) {
            return;
        }

        inFlight = true;
        if (force || !container.classList.contains("is-online")) {
            setState(
                "is-checking",
                "Memeriksa server...",
                "Menghubungi sistem POS",
            );
        }

        const controller = new AbortController();
        const timeoutId = window.setTimeout(() => controller.abort(), 5000);

        try {
            const response = await fetch(healthUrl, {
                method: "GET",
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
                credentials: "same-origin",
                cache: "no-store",
                signal: controller.signal,
            });

            if (response.status === 401 || response.status === 419) {
                setState(
                    "is-offline",
                    "Sesi berakhir",
                    "Muat ulang & login kembali",
                );
                return;
            }

            if (!response.ok) {
                setState(
                    "is-offline",
                    "Gangguan server",
                    "Klik untuk cek ulang koneksi",
                );
                return;
            }

            const payload = await response.json();
            if (payload && payload.status === "ok" && payload.database === true) {
                markHealthy(payload.checked_at || "");
            } else {
                setState(
                    "is-offline",
                    "Gangguan database",
                    "Klik untuk cek ulang koneksi",
                );
            }
        } catch {
            setState(
                "is-offline",
                "Koneksi terputus",
                "Klik untuk cek ulang server",
            );
        } finally {
            window.clearTimeout(timeoutId);
            inFlight = false;
        }
    }

    // Halaman yang baru dirender server sudah membuktikan auth + koneksi DB aktif.
    const initialTime = container.dataset.initialTime || "";
    markHealthy(initialTime);

    if (trigger) {
        trigger.addEventListener("click", () => {
            checkConnection({ force: true });
        });
    }

    window.addEventListener("online", () => {
        checkConnection({ force: true });
    });

    window.addEventListener("offline", () => {
        setState(
            "is-offline",
            "Jaringan terputus",
            "Periksa Wi-Fi / LAN kasir",
        );
    });

    document.addEventListener("visibilitychange", () => {
        if (!document.hidden && !isCooldownActive()) {
            checkConnection();
        }
    });

    window.addEventListener("pageshow", (event) => {
        if (!event.persisted) {
            return;
        }

        const cachedTime = readStorage(KEY_LABEL_TIME);
        if (cachedTime && typeof navigator !== "undefined" && navigator.onLine !== false) {
            setState("is-online", "Server terhubung", `DB aktif · ${cachedTime}`);
        }

        if (!isCooldownActive()) {
            checkConnection();
        }
    });

    pollTimerId = window.setInterval(() => {
        if (!document.hidden && !isCooldownActive()) {
            checkConnection();
        }
    }, 60_000);

    window.addEventListener("beforeunload", () => {
        if (pollTimerId !== null) {
            window.clearInterval(pollTimerId);
        }
    });
}

document.addEventListener("DOMContentLoaded", initSidebarSystemStatus);
