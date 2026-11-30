let swalPromise = null;

/**
 * Lazy-load SweetAlert2 hanya saat modal atau dialog konfirmasi benar-benar dipicu.
 */
export function getSwal() {
    if (!swalPromise) {
        swalPromise = import("sweetalert2").then((module) => module.default);
    }

    return swalPromise;
}
