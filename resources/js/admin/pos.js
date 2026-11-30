import { getSwal } from "./swal.js";
import { parseCurrencyValue, setCurrencyInputValue } from "./currency-input.js";

const cart = [];

const PAYMENT_LABELS = {
    cash: "Cash",
    qris: "QRIS",
    transfer: "Transfer",
};

const MAX_HELD_ORDERS = 5;

const productSearch = document.getElementById("productSearch");
const productSearchEmpty = document.getElementById("productSearchEmpty");
const productList = document.getElementById("productList");
const productCards = [...document.querySelectorAll(".product-card")];
const categoryPills = [...document.querySelectorAll(".pos-filter-pill")];

const cartItems = document.getElementById("cartItems");
const cartItemBadge = document.getElementById("cartItemBadge");
const cartHiddenInputs = document.getElementById("cartHiddenInputs");
const paymentHiddenInputs = document.getElementById("paymentHiddenInputs");

const holdOrderBtn = document.getElementById("holdOrderBtn");
const heldOrdersToggle = document.getElementById("heldOrdersToggle");
const heldOrdersCount = document.getElementById("heldOrdersCount");
const heldOrdersMenu = document.getElementById("heldOrdersMenu");
const clearCartBtn = document.getElementById("clearCartBtn");
const lastReceiptLink = document.getElementById("lastReceiptLink");

const grandTotalText = document.getElementById("grandTotalText");
const changeText = document.getElementById("changeText");
const changeSection = changeText?.closest(".pos-change-section");

const checkoutForm = document.getElementById("checkoutForm");
const checkoutButton = document.getElementById("checkoutButton");
const paymentHint = document.getElementById("paymentHint");

const paymentInputs = [...document.querySelectorAll(".payment-amount")];
const quickCashBtns = [...document.querySelectorAll(".pos-quick-cash-btn")];

const paymentInputsByMethod = {
    cash: document.getElementById("cash_amount"),
    qris: document.getElementById("qris_amount"),
    transfer: document.getElementById("transfer_amount"),
};

let activeCategory = "all";
let isSubmitting = false;

/* =========================================================
   FORMATTER & HELPERS
   ========================================================= */

const rupiah = (number) => {
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
    }).format(Number(number) || 0);
};

const escapeHtml = (value) => {
    return String(value ?? "")
        .replaceAll("&", "&amp;")
        .replaceAll("<", "&lt;")
        .replaceAll(">", "&gt;")
        .replaceAll('"', "&quot;")
        .replaceAll("'", "&#039;");
};

const normalizeText = (value) => {
    return String(value ?? "")
        .trim()
        .toLowerCase();
};

const parseAmount = (value) => {
    return Math.floor(parseCurrencyValue(value));
};

/* =========================================================
   LOCAL STORAGE (DRAFT RECOVERY & HOLD ORDERS)
   ========================================================= */

function getStorageScope() {
    const userId = window.POS_CONFIG?.userId;
    const shiftId = window.POS_CONFIG?.activeShiftId;

    if (!userId || !shiftId) {
        return null;
    }

    return `u${userId}_s${shiftId}`;
}

function getDraftStorageKey() {
    const scope = getStorageScope();
    return scope ? `rnbeer_pos_draft_${scope}` : null;
}

function getHeldStorageKey() {
    const scope = getStorageScope();
    return scope ? `rnbeer_pos_holds_${scope}` : null;
}

function saveDraftCart() {
    const key = getDraftStorageKey();
    if (!key) {
        return;
    }

    try {
        if (cart.length === 0) {
            localStorage.removeItem(key);
            return;
        }

        const payload = cart.map((item) => ({
            id: item.id,
            qty: item.qty,
        }));
        localStorage.setItem(key, JSON.stringify(payload));
    } catch {
        // Ignore storage quota or privacy-mode errors.
    }
}

function clearDraftCart() {
    const key = getDraftStorageKey();
    if (!key) {
        return;
    }

    try {
        localStorage.removeItem(key);
    } catch {
        // Ignore storage errors.
    }
}

function readHeldOrders() {
    const key = getHeldStorageKey();
    if (!key) {
        return [];
    }

    try {
        const raw = localStorage.getItem(key);
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function writeHeldOrders(orders) {
    const key = getHeldStorageKey();
    if (!key) {
        return;
    }

    try {
        if (!orders || orders.length === 0) {
            localStorage.removeItem(key);
            return;
        }

        localStorage.setItem(key, JSON.stringify(orders));
    } catch {
        // Ignore storage errors.
    }
}

function findCardByProductId(productId) {
    return productCards.find(
        (card) => Number.parseInt(card.dataset.id, 10) === Number(productId),
    );
}

function hydrateItemsIntoCart(rawItems) {
    cart.length = 0;
    let adjustedCount = 0;

    rawItems.forEach((entry) => {
        const card = findCardByProductId(entry.id);
        const button = card?.querySelector(".add-to-cart");
        if (!card || !button) {
            adjustedCount++;
            return;
        }

        const stock = Number.parseInt(card.dataset.stock, 10) || 0;
        if (stock <= 0) {
            adjustedCount++;
            return;
        }

        const requestedQty = Math.max(1, Number.parseInt(entry.qty, 10) || 1);
        const clampedQty = Math.min(requestedQty, stock);
        if (clampedQty !== requestedQty) {
            adjustedCount++;
        }

        cart.push({
            id: Number.parseInt(button.dataset.id, 10),
            name: button.dataset.name ?? "-",
            price: Number.parseFloat(button.dataset.price) || 0,
            stock,
            qty: clampedQty,
        });
    });

    return adjustedCount;
}

function restoreDraftCart() {
    const key = getDraftStorageKey();
    if (!key) {
        return;
    }

    try {
        const raw = localStorage.getItem(key);
        if (!raw) {
            return;
        }

        const parsed = JSON.parse(raw);
        if (!Array.isArray(parsed) || parsed.length === 0) {
            return;
        }

        hydrateItemsIntoCart(parsed);
    } catch {
        // Ignore corrupted draft data.
    }
}

/* =========================================================
   SWEETALERT HELPERS
   ========================================================= */

async function showWarning(title, message) {
    const Swal = await getSwal();
    return Swal.fire({
        icon: "warning",
        title,
        text: message,
        confirmButtonText: "Mengerti",
        focusConfirm: true,
        customClass: {
            popup: "pos-alert-popup",
            confirmButton: "btn btn-primary px-4",
        },
        buttonsStyling: false,
    });
}

async function showError(title, message) {
    const Swal = await getSwal();
    return Swal.fire({
        icon: "error",
        title,
        text: message,
        confirmButtonText: "Tutup",
        focusConfirm: true,
        customClass: {
            popup: "pos-alert-popup",
            confirmButton: "btn btn-danger px-4",
        },
        buttonsStyling: false,
    });
}

/* =========================================================
   CART DATA
   ========================================================= */

function getCartTotal() {
    return cart.reduce((total, item) => {
        return total + item.qty * item.price;
    }, 0);
}

function getCartItemCount() {
    return cart.reduce((count, item) => count + item.qty, 0);
}

function createProductFromButton(button) {
    return {
        id: Number.parseInt(button.dataset.id, 10),
        name: button.dataset.name ?? "-",
        price: Number.parseFloat(button.dataset.price) || 0,
        stock: Number.parseInt(button.dataset.stock, 10) || 0,
        qty: 1,
    };
}

async function addProductToCart(button) {
    if (!button) {
        return;
    }

    const product = createProductFromButton(button);

    if (!product.id || product.stock <= 0) {
        await showWarning(
            "Stok tidak tersedia",
            "Produk ini tidak memiliki stok yang dapat dijual.",
        );

        return;
    }

    const existingItem = cart.find((item) => {
        return item.id === product.id;
    });

    if (existingItem) {
        existingItem.stock = product.stock;

        if (existingItem.qty >= existingItem.stock) {
            await showWarning(
                "Stok tidak mencukupi",
                `Jumlah ${product.name} tidak boleh melebihi stok tersedia sebanyak ${existingItem.stock}.`,
            );

            return;
        }

        existingItem.qty++;
    } else {
        cart.push(product);
    }

    renderCart();
}

/* =========================================================
   PAYMENT DATA & QUICK PRESETS
   ========================================================= */

function getPayments() {
    return paymentInputs
        .map((input) => {
            return {
                payment_method: input.dataset.method,
                amount: parseAmount(input.value),
            };
        })
        .filter((payment) => {
            return payment.amount > 0;
        });
}

function getPaymentSummary() {
    const payments = getPayments();

    const totalPaid = payments.reduce((total, payment) => {
        return total + payment.amount;
    }, 0);

    const cashPaid = payments
        .filter((payment) => {
            return payment.payment_method === "cash";
        })
        .reduce((total, payment) => {
            return total + payment.amount;
        }, 0);

    const nonCashPaid = payments
        .filter((payment) => {
            return ["qris", "transfer"].includes(payment.payment_method);
        })
        .reduce((total, payment) => {
            return total + payment.amount;
        }, 0);

    return {
        payments,
        totalPaid,
        cashPaid,
        nonCashPaid,
    };
}

function resetPayments() {
    paymentInputs.forEach((input) => {
        setCurrencyInputValue(input, 0);
    });
}

function applyQuickPayment(method, preset) {
    const targetInput = paymentInputsByMethod[method];
    if (!targetInput) {
        return;
    }

    let targetAmount = 0;

    if (preset === "pas") {
        targetAmount = Math.floor(getCartTotal());

        Object.entries(paymentInputsByMethod).forEach(([key, input]) => {
            if (key !== method && input) {
                setCurrencyInputValue(input, 0);
            }
        });
    } else {
        targetAmount = Number.parseInt(preset, 10) || 0;
    }

    setCurrencyInputValue(targetInput, targetAmount);
    calculatePaymentInfo();
}

function renderPaymentHiddenInputs() {
    if (!paymentHiddenInputs) {
        return;
    }

    const payments = getPayments();

    paymentHiddenInputs.innerHTML = payments
        .map((payment, index) => {
            return `
                <input
                    type="hidden"
                    name="payments[${index}][payment_method]"
                    value="${escapeHtml(payment.payment_method)}"
                >

                <input
                    type="hidden"
                    name="payments[${index}][amount]"
                    value="${payment.amount}"
                >
            `;
        })
        .join("");
}

/* =========================================================
   PAYMENT UI
   ========================================================= */

function setPaymentHint(status, message) {
    if (!paymentHint) {
        return;
    }

    paymentHint.className = `pos-payment-hint is-${status}`;
    paymentHint.textContent = message;
}

function updatePaymentMethodBoxes() {
    paymentInputs.forEach((input) => {
        const paymentBox = input.closest(".payment-method-box");
        const amount = parseAmount(input.value);

        paymentBox?.classList.toggle("is-active", amount > 0);
    });
}

function updateCheckoutButton(isValid) {
    if (!checkoutButton || isSubmitting) {
        return;
    }

    checkoutButton.disabled = !isValid;

    if (cart.length === 0) {
        checkoutButton.textContent = "Keranjang Kosong";
        return;
    }

    if (!isValid) {
        checkoutButton.textContent = "Lengkapi Pembayaran";
        return;
    }

    checkoutButton.textContent = "Proses Checkout";
}

function calculatePaymentInfo() {
    const total = getCartTotal();

    const { totalPaid, cashPaid, nonCashPaid } = getPaymentSummary();

    const shortage = Math.max(total - totalPaid, 0);
    const change = Math.max(totalPaid - total, 0);

    if (changeText) {
        changeText.textContent = rupiah(change);
    }

    changeSection?.classList.toggle("has-change", change > 0);

    updatePaymentMethodBoxes();
    renderPaymentHiddenInputs();

    if (total <= 0) {
        setPaymentHint(
            "neutral",
            "Tambahkan produk ke keranjang terlebih dahulu.",
        );

        updateCheckoutButton(false);

        return false;
    }

    if (totalPaid <= 0) {
        setPaymentHint(
            "danger",
            `Masukkan pembayaran sebesar ${rupiah(total)}.`,
        );

        updateCheckoutButton(false);

        return false;
    }

    if (nonCashPaid > total) {
        setPaymentHint(
            "danger",
            "Total pembayaran QRIS dan transfer tidak boleh melebihi total transaksi.",
        );

        updateCheckoutButton(false);

        return false;
    }

    if (nonCashPaid >= total && cashPaid > 0) {
        setPaymentHint(
            "danger",
            "Pembayaran QRIS/transfer sudah melunasi total transaksi. Kosongkan nominal cash.",
        );

        updateCheckoutButton(false);

        return false;
    }

    if (totalPaid < total) {
        setPaymentHint(
            "danger",
            `Pembayaran masih kurang ${rupiah(shortage)}.`,
        );

        updateCheckoutButton(false);

        return false;
    }

    if (change > 0 && cashPaid <= 0) {
        setPaymentHint(
            "danger",
            "Kelebihan pembayaran hanya diperbolehkan jika terdapat pembayaran cash.",
        );

        updateCheckoutButton(false);

        return false;
    }

    if (change > 0) {
        setPaymentHint(
            "success",
            `Pembayaran cukup. Kembalian pelanggan ${rupiah(change)}.`,
        );

        updateCheckoutButton(true);

        return true;
    }

    setPaymentHint(
        "success",
        "Pembayaran sudah sesuai dengan total transaksi.",
    );

    updateCheckoutButton(true);

    return true;
}

/* =========================================================
   HOLD ORDERS UI
   ========================================================= */

function renderHeldOrdersMenu() {
    const orders = readHeldOrders();
    const canHold = Boolean(getStorageScope());

    if (heldOrdersCount) {
        heldOrdersCount.textContent = String(orders.length);
    }

    if (heldOrdersToggle) {
        heldOrdersToggle.disabled = !canHold || orders.length === 0;
    }

    if (!heldOrdersMenu) {
        return;
    }

    if (orders.length === 0) {
        heldOrdersMenu.innerHTML =
            '<div class="pos-held-empty">Belum ada pesanan tertahan.</div>';
        return;
    }

    heldOrdersMenu.innerHTML = orders
        .map((order) => {
            const firstItemName = order.previewName ?? "Pesanan";
            return `
                <div class="pos-held-item">
                    <button type="button" class="pos-held-resume" data-hold-action="resume" data-hold-id="${escapeHtml(order.id)}">
                        <strong>${escapeHtml(firstItemName)}</strong>
                        <small class="tnum">${order.heldAt} &middot; ${order.itemCount} item &middot; ${rupiah(order.total)}</small>
                    </button>
                    <button type="button" class="pos-held-delete" data-hold-action="delete" data-hold-id="${escapeHtml(order.id)}" aria-label="Hapus pesanan tertahan">&times;</button>
                </div>
            `;
        })
        .join("");
}

async function holdCurrentCart() {
    if (cart.length === 0) {
        return;
    }

    if (!getStorageScope()) {
        await showWarning(
            "Shift Belum Dibuka",
            "Buka shift kasir terlebih dahulu untuk menahan pesanan.",
        );
        return;
    }

    const orders = readHeldOrders();
    if (orders.length >= MAX_HELD_ORDERS) {
        await showWarning(
            "Batas pesanan tertahan penuh",
            `Maksimal ${MAX_HELD_ORDERS} pesanan dapat ditahan bersamaan. Selesaikan atau hapus salah satu pesanan tertahan terlebih dahulu.`,
        );
        return;
    }

    const now = new Date();
    const heldAt = `${String(now.getHours()).padStart(2, "0")}:${String(now.getMinutes()).padStart(2, "0")}`;
    const previewName =
        cart.length === 1
            ? cart[0].name
            : `${cart[0].name} (+${cart.length - 1} lain)`;

    orders.unshift({
        id: `H${Date.now()}`,
        heldAt,
        previewName,
        itemCount: getCartItemCount(),
        total: getCartTotal(),
        items: cart.map((item) => ({
            id: item.id,
            qty: item.qty,
        })),
    });

    writeHeldOrders(orders);
    cart.length = 0;
    resetPayments();
    renderCart();
    renderHeldOrdersMenu();
    productSearch?.focus();
}

async function resumeHeldOrder(holdId) {
    const orders = readHeldOrders();
    const index = orders.findIndex((order) => order.id === holdId);
    if (index === -1) {
        return;
    }

    const targetOrder = orders[index];

    if (cart.length > 0) {
        if (orders.length >= MAX_HELD_ORDERS) {
            const Swal = await getSwal();
            const confirmReplace = await Swal.fire({
                icon: "question",
                title: "Ganti keranjang aktif?",
                text: "Keranjang saat ini masih berisi item dan daftar pesanan tertahan sudah penuh. Ganti isi keranjang?",
                showCancelButton: true,
                confirmButtonText: "Ya, Panggil Pesanan",
                cancelButtonText: "Batal",
                reverseButtons: true,
                customClass: {
                    popup: "pos-alert-popup",
                    confirmButton: "btn btn-primary",
                    cancelButton: "btn btn-outline-secondary",
                },
                buttonsStyling: false,
            });

            if (!confirmReplace.isConfirmed) {
                return;
            }
        } else {
            // Auto-park current cart before restoring held order so no scan is lost.
            const now = new Date();
            const heldAt = `${String(now.getHours()).padStart(2, "0")}:${String(now.getMinutes()).padStart(2, "0")}`;
            const previewName =
                cart.length === 1
                    ? cart[0].name
                    : `${cart[0].name} (+${cart.length - 1} lain)`;

            orders.splice(index, 1);
            orders.unshift({
                id: `H${Date.now()}`,
                heldAt,
                previewName,
                itemCount: getCartItemCount(),
                total: getCartTotal(),
                items: cart.map((item) => ({ id: item.id, qty: item.qty })),
            });

            writeHeldOrders(orders);
            const adjusted = hydrateItemsIntoCart(targetOrder.items || []);
            resetPayments();
            renderCart();
            renderHeldOrdersMenu();

            if (adjusted > 0) {
                await showWarning(
                    "Stok disesuaikan",
                    "Sebagian jumlah item disesuaikan dengan stok terbaru.",
                );
            }
            return;
        }
    }

    orders.splice(index, 1);
    writeHeldOrders(orders);

    const adjusted = hydrateItemsIntoCart(targetOrder.items || []);
    resetPayments();
    renderCart();
    renderHeldOrdersMenu();

    if (adjusted > 0) {
        await showWarning(
            "Stok disesuaikan",
            "Sebagian jumlah item disesuaikan dengan stok terbaru.",
        );
    }
}

function deleteHeldOrder(holdId) {
    const orders = readHeldOrders().filter((order) => order.id !== holdId);
    writeHeldOrders(orders);
    renderHeldOrdersMenu();
}

/* =========================================================
   CART RENDER
   ========================================================= */

function renderCart() {
    if (!cartItems || !cartHiddenInputs) {
        return;
    }

    const totalItems = getCartItemCount();
    const hasItems = cart.length > 0;

    if (cartItemBadge) {
        cartItemBadge.textContent = hasItems
            ? `${totalItems} item`
            : "Transaksi Baru";
    }

    if (holdOrderBtn) {
        holdOrderBtn.disabled = !hasItems || !getStorageScope();
    }

    if (clearCartBtn) {
        clearCartBtn.disabled = !hasItems;
    }

    if (!hasItems) {
        cartItems.innerHTML = `
            <div class="pos-cart-empty">
                <div class="pos-cart-empty-title">
                    Keranjang masih kosong
                </div>

                <p>
                    Pilih produk dari katalog untuk memulai transaksi.
                </p>
            </div>
        `;

        cartHiddenInputs.innerHTML = "";

        if (grandTotalText) {
            grandTotalText.textContent = rupiah(0);
        }

        clearDraftCart();
        resetPayments();
        calculatePaymentInfo();

        return;
    }

    cartItems.innerHTML = cart
        .map((item) => {
            const subtotal = item.qty * item.price;

            return `
                <div class="pos-cart-item">
                    <div class="pos-cart-item-header">
                        <div class="pos-cart-item-info">
                            <strong>
                                ${escapeHtml(item.name)}
                            </strong>

                            <small>
                                ${rupiah(item.price)} per item
                            </small>
                        </div>

                        <button
                            type="button"
                            class="pos-cart-remove"
                            data-action="remove"
                            data-id="${item.id}"
                            aria-label="Hapus ${escapeHtml(item.name)}"
                            title="Hapus produk"
                        >
                            &times;
                        </button>
                    </div>

                    <div class="pos-cart-item-footer">
                        <div class="pos-quantity-control">
                            <button
                                type="button"
                                class="pos-quantity-button"
                                data-action="decrease"
                                data-id="${item.id}"
                                aria-label="Kurangi jumlah"
                            >
                                &minus;
                            </button>

                            <input
                                type="number"
                                class="pos-quantity-input"
                                data-action="set-qty"
                                data-id="${item.id}"
                                value="${item.qty}"
                                min="1"
                                max="${item.stock}"
                                inputmode="numeric"
                                aria-label="Jumlah ${escapeHtml(item.name)}"
                            >

                            <button
                                type="button"
                                class="pos-quantity-button"
                                data-action="increase"
                                data-id="${item.id}"
                                aria-label="Tambah jumlah"
                            >
                                &plus;
                            </button>
                        </div>

                        <div class="pos-cart-subtotal">
                            <small>Subtotal</small>

                            <strong>
                                ${rupiah(subtotal)}
                            </strong>
                        </div>
                    </div>
                </div>
            `;
        })
        .join("");

    cartHiddenInputs.innerHTML = cart
        .map((item, index) => {
            return `
                <input
                    type="hidden"
                    name="items[${index}][product_id]"
                    value="${item.id}"
                >

                <input
                    type="hidden"
                    name="items[${index}][qty]"
                    value="${item.qty}"
                >
            `;
        })
        .join("");

    if (grandTotalText) {
        grandTotalText.textContent = rupiah(getCartTotal());
    }

    saveDraftCart();
    calculatePaymentInfo();
}

/* =========================================================
   CART ACTIONS
   ========================================================= */

async function increaseQty(id) {
    const item = cart.find((cartItem) => {
        return cartItem.id === id;
    });

    if (!item) {
        return;
    }

    if (item.qty >= item.stock) {
        await showWarning(
            "Stok tidak mencukupi",
            `Jumlah ${item.name} tidak boleh melebihi stok tersedia sebanyak ${item.stock}.`,
        );

        return;
    }

    item.qty++;
    renderCart();
}

function decreaseQty(id) {
    const item = cart.find((cartItem) => {
        return cartItem.id === id;
    });

    if (!item) {
        return;
    }

    item.qty--;

    if (item.qty <= 0) {
        removeItem(id);
        return;
    }

    renderCart();
}

async function setItemQty(id, rawQty) {
    const item = cart.find((cartItem) => cartItem.id === id);
    if (!item) {
        return;
    }

    const parsed = Number.parseInt(rawQty, 10);
    if (Number.isNaN(parsed) || parsed < 1) {
        item.qty = 1;
        renderCart();
        return;
    }

    if (parsed > item.stock) {
        item.qty = item.stock;
        renderCart();
        await showWarning(
            "Stok tidak mencukupi",
            `Jumlah ${item.name} disesuaikan ke stok maksimum tersedia (${item.stock}).`,
        );
        return;
    }

    item.qty = parsed;
    renderCart();
}

function removeItem(id) {
    const index = cart.findIndex((item) => {
        return item.id === id;
    });

    if (index === -1) {
        return;
    }

    cart.splice(index, 1);
    renderCart();
}

async function clearCart() {
    if (cart.length === 0) {
        return;
    }

    if (cart.length >= 2) {
        const Swal = await getSwal();
        const result = await Swal.fire({
            icon: "warning",
            title: "Kosongkan keranjang?",
            text: `Seluruh ${getCartItemCount()} item dalam keranjang akan dihapus.`,
            showCancelButton: true,
            confirmButtonText: "Ya, Kosongkan",
            cancelButtonText: "Batal",
            reverseButtons: true,
            focusCancel: true,
            customClass: {
                popup: "pos-alert-popup",
                confirmButton: "btn btn-danger",
                cancelButton: "btn btn-outline-secondary",
            },
            buttonsStyling: false,
        });

        if (!result.isConfirmed) {
            return;
        }
    }

    cart.length = 0;
    resetPayments();
    renderCart();
    productSearch?.focus();
}

/* =========================================================
   CATALOG STOCK UPDATE AFTER CHECKOUT
   ========================================================= */

function applyUpdatedStocks(updatedStocks) {
    if (!updatedStocks || typeof updatedStocks !== "object") {
        return;
    }

    Object.entries(updatedStocks).forEach(([productId, info]) => {
        const card = findCardByProductId(productId);
        if (!card) {
            return;
        }

        const nextStock = Math.max(0, Number.parseInt(info.stock, 10) || 0);
        const nextDisplay = Math.max(
            0,
            Number.parseInt(info.display_stock, 10) || 0,
        );
        const nextWarehouse = Math.max(
            0,
            Number.parseInt(info.warehouse_stock, 10) || 0,
        );
        const minStock = Number.parseInt(card.dataset.minimumStock, 10) || 0;

        card.dataset.stock = String(nextStock);
        card.dataset.displayStock = String(nextDisplay);
        card.dataset.warehouseStock = String(nextWarehouse);

        const addBtn = card.querySelector(".add-to-cart");
        if (addBtn) {
            addBtn.dataset.stock = String(nextStock);
            addBtn.disabled = nextStock <= 0;
            if (nextStock <= 0) {
                addBtn.textContent = "Habis";
            }
        }

        const stockBadge = card.querySelector(".pos-stock-badge");
        if (stockBadge) {
            stockBadge.textContent =
                nextStock > 0 ? `Stok ${nextStock}` : "Habis";
            stockBadge.classList.remove(
                "pos-stock-available",
                "pos-stock-low",
                "pos-stock-out",
            );

            if (nextStock <= 0) {
                stockBadge.classList.add("pos-stock-out");
            } else if (nextStock <= minStock) {
                stockBadge.classList.add("pos-stock-low");
            } else {
                stockBadge.classList.add("pos-stock-available");
            }
        }

        const splitEl = card.querySelector(".pos-stock-split");
        if (splitEl) {
            const needsDisplay = nextDisplay === 0 && nextWarehouse > 0;
            splitEl.classList.toggle("is-needs-display", needsDisplay);
            splitEl.textContent = needsDisplay
                ? `Display ${nextDisplay} \u00B7 Gudang ${nextWarehouse} \u00B7 Perlu isi display`
                : `Display ${nextDisplay} \u00B7 Gudang ${nextWarehouse}`;
        }

        const productCardBox = card.querySelector(".pos-product-card");
        if (productCardBox) {
            productCardBox.classList.toggle("is-out-of-stock", nextStock <= 0);
        }
    });
}

/* =========================================================
   UNIFIED PRODUCT FILTER & SEARCH
   ========================================================= */

function applyProductFilters() {
    if (!productSearch) {
        return [];
    }

    const keyword = normalizeText(productSearch.value);
    const visibleCards = [];

    productCards.forEach((card) => {
        const name = normalizeText(card.dataset.name);
        const sku = normalizeText(card.dataset.sku);
        const barcode = normalizeText(card.dataset.barcode);
        const category = card.dataset.category || "";

        const matchesCategory =
            activeCategory === "all" || category === activeCategory;
        const matchesKeyword =
            keyword === "" ||
            name.includes(keyword) ||
            sku.includes(keyword) ||
            barcode.includes(keyword);

        const isVisible = matchesCategory && matchesKeyword;
        card.classList.toggle("d-none", !isVisible);

        if (isVisible) {
            visibleCards.push(card);
        }
    });

    productSearchEmpty?.classList.toggle(
        "d-none",
        visibleCards.length > 0 || (keyword === "" && activeCategory === "all"),
    );

    return visibleCards;
}

function resetProductSearch() {
    if (!productSearch) {
        return;
    }

    productSearch.value = "";
    applyProductFilters();
    productSearch.focus();
}

async function addProductFromSearch() {
    if (!productSearch) {
        return;
    }

    const keyword = normalizeText(productSearch.value);

    if (keyword === "") {
        return;
    }

    const exactMatch = productCards.find((card) => {
        const sku = normalizeText(card.dataset.sku);
        const barcode = normalizeText(card.dataset.barcode);

        return sku === keyword || barcode === keyword;
    });

    const visibleCards = applyProductFilters();

    const targetCard =
        exactMatch ?? (visibleCards.length === 1 ? visibleCards[0] : null);

    if (!targetCard) {
        await showWarning(
            "Produk belum dipilih",
            "Gunakan SKU atau barcode yang tepat, atau pilih produk dari hasil pencarian.",
        );

        return;
    }

    const button = targetCard.querySelector(".add-to-cart");

    await addProductToCart(button);
    resetProductSearch();
}

/* =========================================================
   POST-CHECKOUT SUCCESS MODAL
   ========================================================= */

async function showCheckoutSuccessModal(sale) {
    const change = Number(sale.change_amount || 0);
    const methodLabel =
        sale.payment_method === "split"
            ? "SPLIT"
            : String(sale.payment_method || "-").toUpperCase();

    const openPrintTab = () => {
        const printUrl = sale.print_url || sale.receipt_url;
        if (printUrl) {
            window.open(printUrl, "_blank", "noopener");
        }
    };

    let modalOpenedAt = 0;
    let keyHandler = null;
    const Swal = await getSwal();

    await Swal.fire({
        icon: "success",
        title: "Transaksi Berhasil",
        html: `
            <div class="pos-confirmation">
                <div class="pos-confirmation-row">
                    <span>No. Invoice</span>
                    <strong class="tnum">${escapeHtml(sale.invoice_number)}</strong>
                </div>
                <div class="pos-confirmation-row">
                    <span>Metode Bayar</span>
                    <strong>${escapeHtml(methodLabel)}</strong>
                </div>
                <div class="pos-confirmation-row">
                    <span>Total Belanja</span>
                    <strong class="tnum">${rupiah(sale.total)}</strong>
                </div>
                <div class="pos-confirmation-row">
                    <span>Dibayar</span>
                    <strong class="tnum">${rupiah(sale.paid_amount)}</strong>
                </div>
                <div class="pos-confirmation-divider"></div>
                <div class="pos-success-change-box ${change > 0 ? "has-change" : ""}">
                    <span>${change > 0 ? "Kembalian Pelanggan" : "Pembayaran Pas"}</span>
                    <strong class="tnum">${rupiah(change)}</strong>
                </div>
                <small class="pos-success-shortcut-hint">
                    Tekan <strong>P</strong> untuk cetak struk &middot; <strong>Enter</strong> / <strong>Esc</strong> transaksi berikutnya
                </small>
            </div>
        `,
        showDenyButton: true,
        confirmButtonText: "Transaksi Berikutnya",
        denyButtonText: "Cetak Struk (P)",
        reverseButtons: true,
        focusConfirm: true,
        allowOutsideClick: false,
        customClass: {
            popup: "pos-alert-popup",
            confirmButton: "btn btn-primary",
            denyButton: "btn btn-outline-primary",
        },
        buttonsStyling: false,
        didOpen: () => {
            modalOpenedAt = performance.now();
            const confirmBtn = Swal.getConfirmButton();
            if (confirmBtn) {
                confirmBtn.focus();
            }

            keyHandler = (event) => {
                if (
                    event.key &&
                    event.key.toLowerCase() === "p" &&
                    !event.ctrlKey &&
                    !event.metaKey &&
                    !event.altKey
                ) {
                    event.preventDefault();
                    openPrintTab();
                }
            };

            document.addEventListener("keydown", keyHandler);
        },
        preConfirm: () => {
            return performance.now() - modalOpenedAt >= 200;
        },
        preDeny: () => {
            openPrintTab();
            return false;
        },
        willClose: () => {
            if (keyHandler) {
                document.removeEventListener("keydown", keyHandler);
                keyHandler = null;
            }
        },
    });
}

/* =========================================================
   EVENT LISTENERS
   ========================================================= */

categoryPills.forEach((pill) => {
    pill.addEventListener("click", function () {
        categoryPills.forEach((p) => p.classList.remove("is-active"));
        this.classList.add("is-active");
        activeCategory = this.dataset.category || "all";
        applyProductFilters();
    });
});

productList?.addEventListener("click", async function (event) {
    const productCardBox = event.target.closest(".pos-product-card");
    if (!productCardBox || !productList.contains(productCardBox)) {
        return;
    }

    const button = productCardBox.querySelector(".add-to-cart");
    await addProductToCart(button);
});

quickCashBtns.forEach((btn) => {
    btn.addEventListener("click", function () {
        const method = this.dataset.method || "cash";
        const preset = this.dataset.preset || "0";
        applyQuickPayment(method, preset);
    });
});

holdOrderBtn?.addEventListener("click", async function () {
    await holdCurrentCart();
});

clearCartBtn?.addEventListener("click", async function () {
    await clearCart();
});

heldOrdersMenu?.addEventListener("click", async function (event) {
    const trigger = event.target.closest("[data-hold-action]");
    if (!trigger) {
        return;
    }

    const action = trigger.dataset.holdAction;
    const holdId = trigger.dataset.holdId;
    if (!holdId) {
        return;
    }

    if (action === "resume") {
        await resumeHeldOrder(holdId);
    } else if (action === "delete") {
        event.stopPropagation();
        deleteHeldOrder(holdId);
    }
});

cartItems?.addEventListener("click", async function (event) {
    const button = event.target.closest("[data-action]");

    if (!button || !cartItems.contains(button)) {
        return;
    }

    const id = Number.parseInt(button.dataset.id, 10);
    const action = button.dataset.action;

    if (!id || action === "set-qty") {
        return;
    }

    switch (action) {
        case "increase":
            await increaseQty(id);
            break;

        case "decrease":
            decreaseQty(id);
            break;

        case "remove":
            removeItem(id);
            break;
    }
});

cartItems?.addEventListener("change", async function (event) {
    const input = event.target.closest('input[data-action="set-qty"]');
    if (!input || !cartItems.contains(input)) {
        return;
    }

    const id = Number.parseInt(input.dataset.id, 10);
    if (!id) {
        return;
    }

    await setItemQty(id, input.value);
});

cartItems?.addEventListener("keydown", function (event) {
    const input = event.target.closest('input[data-action="set-qty"]');
    if (!input || event.key !== "Enter") {
        return;
    }

    event.preventDefault();
    input.blur();
});

paymentInputs.forEach((input) => {
    input.addEventListener("focus", function () {
        if (parseAmount(this.value) === 0) {
            this.select();
        }
    });

    input.addEventListener("input", function () {
        calculatePaymentInfo();
    });

    input.addEventListener("keydown", function (event) {
        if (event.key === "Enter") {
            event.preventDefault();
            this.blur();
        }
    });

    input.addEventListener("blur", function () {
        if (this.value === "") {
            setCurrencyInputValue(this, 0);
        }

        calculatePaymentInfo();
    });
});

productSearch?.addEventListener("input", applyProductFilters);

productSearch?.addEventListener("keydown", async function (event) {
    if (event.key !== "Enter") {
        return;
    }

    event.preventDefault();

    await addProductFromSearch();
});

document.addEventListener("keydown", function (event) {
    if (
        document.querySelector(".swal2-container") ||
        document.querySelector(".modal.show")
    ) {
        return;
    }

    const tag = document.activeElement?.tagName ?? "";
    const isTypingField = ["INPUT", "TEXTAREA", "SELECT"].includes(tag);

    if (event.key === "/" && !isTypingField) {
        event.preventDefault();
        if (productSearch) {
            productSearch.focus();
            productSearch.select();
        }
        return;
    }

    if (event.key === "F8") {
        event.preventDefault();
        applyQuickPayment("cash", "pas");
        return;
    }

    if (event.key === "F9" || (event.ctrlKey && event.key === "Enter")) {
        event.preventDefault();
        if (checkoutButton && !checkoutButton.disabled && !isSubmitting) {
            checkoutForm?.requestSubmit();
        }
    }
});

/* =========================================================
   CHECKOUT (AJAX FAST FLOW + SCANNER ENTER GUARD)
   ========================================================= */

checkoutForm?.addEventListener("submit", async function (event) {
    event.preventDefault();

    if (isSubmitting) {
        return;
    }

    if (window.POS_CONFIG && !window.POS_CONFIG.hasActiveShift) {
        await showWarning(
            "Shift Belum Dibuka",
            "Silakan buka shift kasir dan masukkan modal awal sebelum memproses transaksi.",
        );

        const openShiftModalEl = document.getElementById("openShiftModal");
        if (openShiftModalEl && typeof bootstrap !== "undefined") {
            const modal = new bootstrap.Modal(openShiftModalEl);
            modal.show();
        }

        return;
    }

    if (cart.length === 0) {
        await showWarning(
            "Keranjang masih kosong",
            "Tambahkan minimal satu produk sebelum melakukan checkout.",
        );

        productSearch?.focus();

        return;
    }

    const total = getCartTotal();

    const { payments, totalPaid, cashPaid, nonCashPaid } = getPaymentSummary();

    if (payments.length === 0) {
        await showWarning(
            "Pembayaran belum diisi",
            "Minimal satu metode pembayaran harus diisi.",
        );

        paymentInputs[0]?.focus();

        return;
    }

    if (nonCashPaid > total) {
        await showError(
            "Pembayaran tidak valid",
            "Total pembayaran QRIS dan transfer tidak boleh melebihi total transaksi.",
        );

        return;
    }

    if (nonCashPaid >= total && cashPaid > 0) {
        await showError(
            "Pembayaran tidak valid",
            "Pembayaran QRIS/transfer sudah melunasi total transaksi. Kosongkan nominal cash jika tidak ada sisa tagihan tunai.",
        );

        return;
    }

    if (totalPaid < total) {
        await showWarning(
            "Pembayaran belum cukup",
            `Pembayaran masih kurang ${rupiah(total - totalPaid)}.`,
        );

        return;
    }

    if (totalPaid > total && cashPaid <= 0) {
        await showError(
            "Kelebihan pembayaran tidak valid",
            "Kelebihan pembayaran hanya diperbolehkan jika terdapat pembayaran cash.",
        );

        return;
    }

    renderPaymentHiddenInputs();

    const paymentDetailsHtml = payments
        .map((payment) => {
            const label =
                PAYMENT_LABELS[payment.payment_method] ??
                payment.payment_method;

            return `
                <div class="pos-confirmation-row pos-confirmation-method">
                    <span>${escapeHtml(label)}</span>

                    <strong>
                        ${rupiah(payment.amount)}
                    </strong>
                </div>
            `;
        })
        .join("");

    const change = Math.max(totalPaid - total, 0);

    document.activeElement?.blur();
    let confirmReady = false;
    let confirmTimer = null;
    const Swal = await getSwal();

    const result = await Swal.fire({
        icon: "question",
        title: "Konfirmasi Checkout",
        html: `
            <div class="pos-confirmation">
                <div class="pos-confirmation-row pos-confirmation-total">
                    <span>Total Belanja</span>

                    <strong>
                        ${rupiah(total)}
                    </strong>
                </div>

                <div class="pos-confirmation-divider"></div>

                <div class="pos-confirmation-label">
                    Rincian Pembayaran
                </div>

                ${paymentDetailsHtml}

                <div class="pos-confirmation-divider"></div>

                <div class="pos-confirmation-row pos-confirmation-paid">
                    <span>Total Pembayaran</span>

                    <strong>
                        ${rupiah(totalPaid)}
                    </strong>
                </div>

                <div class="pos-confirmation-row pos-confirmation-change ${change === 0 ? "is-zero" : ""}">
                    <span>Kembalian</span>

                    <strong>
                        ${rupiah(change)}
                    </strong>
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: "Ya, Proses Checkout",
        cancelButtonText: "Periksa Kembali",
        reverseButtons: true,
        focusConfirm: true,
        allowOutsideClick: false,
        customClass: {
            popup: "pos-alert-popup",
            confirmButton: "btn btn-success",
            cancelButton: "btn btn-outline-secondary",
        },
        buttonsStyling: false,
        didOpen: () => {
            const confirmBtn = Swal.getConfirmButton();
            if (confirmBtn) {
                confirmBtn.disabled = true;
                confirmTimer = setTimeout(() => {
                    confirmBtn.disabled = false;
                    confirmReady = true;
                    confirmBtn.focus();
                }, 350);
            } else {
                confirmReady = true;
            }
        },
        preConfirm: () => {
            return confirmReady;
        },
        willClose: () => {
            if (confirmTimer) {
                clearTimeout(confirmTimer);
                confirmTimer = null;
            }
        },
    });

    if (!result.isConfirmed) {
        return;
    }

    isSubmitting = true;

    if (checkoutButton) {
        checkoutButton.disabled = true;
        checkoutButton.textContent = "Memproses transaksi...";
    }

    const checkoutUrl =
        window.POS_CONFIG?.checkoutUrl || checkoutForm.getAttribute("action");
    const csrfToken = window.POS_CONFIG?.csrfToken || "";

    try {
        const response = await fetch(checkoutUrl, {
            method: "POST",
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
                "X-CSRF-TOKEN": csrfToken,
            },
            body: new FormData(checkoutForm),
        });

        if (response.redirected) {
            window.location.href = response.url;
            return;
        }

        const payload = await response.json().catch(() => null);

        if (!response.ok || !payload || !payload.sale) {
            const firstValidationError = payload?.errors
                ? Object.values(payload.errors).flat()[0]
                : null;
            const errorMessage =
                firstValidationError ||
                payload?.message ||
                "Terjadi kesalahan saat memproses checkout. Silakan coba lagi.";

            isSubmitting = false;
            calculatePaymentInfo();
            await showError("Checkout Gagal", errorMessage);
            return;
        }

        applyUpdatedStocks(payload.updated_stocks);

        if (lastReceiptLink && payload.sale.receipt_url) {
            lastReceiptLink.href = payload.sale.receipt_url;
            lastReceiptLink.textContent = `Struk: ${payload.sale.invoice_number}`;
            lastReceiptLink.classList.remove("d-none");
        }

        cart.length = 0;
        clearDraftCart();
        resetPayments();
        isSubmitting = false;
        renderCart();

        await showCheckoutSuccessModal(payload.sale);
        productSearch?.focus();
    } catch {
        isSubmitting = false;
        calculatePaymentInfo();
        await showError(
            "Koneksi Bermasalah",
            "Tidak dapat terhubung ke server untuk memproses checkout. Keranjang Anda tetap aman.",
        );
    }
});

/* =========================================================
   INITIAL STATE
   ========================================================= */

restoreDraftCart();
applyProductFilters();
renderCart();
renderHeldOrdersMenu();
productSearch?.focus();
