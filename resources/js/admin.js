import "./inventory-mobile.js";
import "./stock-request-picker.js";
import "./searchable-select.js";
// AlpineJs ==================================================
// import Alpine from 'alpinejs'
// window.Alpine = Alpine

// Jquery ==================================================
import $ from "jquery";
window.$ = $;
window.jQuery = $;

// SwiperJs==================================================
// core version + navigation, pagination modules:
// import Swiper bundle with all modules installed
import Swiper from "swiper/bundle";

// import styles bundle
import "swiper/css/bundle";

window.Swiper = Swiper;

// SplideJs================================================

import Splide from "@splidejs/splide";
import "@splidejs/splide/css"; // default theme

//Filepond ===================================================START

import * as FilePond from "filepond";
import "filepond/dist/filepond.min.css";

import FilePondPluginImagePreview from "filepond-plugin-image-preview";
import "filepond-plugin-image-preview/dist/filepond-plugin-image-preview.css";

import FilePondPluginFileValidateType from "filepond-plugin-file-validate-type";

// expose to window for Alpine / Livewire
window.FilePond = FilePond;

// Register plugins
FilePond.registerPlugin(
    FilePondPluginImagePreview,
    FilePondPluginFileValidateType,
);

// Initialize
// document.addEventListener('DOMContentLoaded', function () {
//     console.log('Filepond');
//     console.log(FilePond);

//     document.querySelectorAll('.filepond').forEach(input => {

//         FilePond.create(input, {
//             allowMultiple: true,
//             acceptedFileTypes: ['image/*'],
//             server: {
//                 process: {
//                     url: '/admin/upload',
//                     method: 'POST',
//                     headers: {
//                         'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
//                     }
//                 },

//                 revert: {
//                     url: '/admin/upload/revert',
//                     method: 'DELETE',
//                     headers: {
//                         'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
//                     }
//                 }
//             }
//         });

//     });

// });
// Filepond ===================================================END
//-------------------------------------------------------------
//-------------------------------------------------------------
//Sweetalert2==================================================START
import Swal from "sweetalert2";

window.Swal = Swal;

const Toast = Swal.mixin({
    toast: true,
    position: "top-end",
    showConfirmButton: false,
    timer: 3000,
    timerProgressBar: true,
    didOpen: (toast) => {
        toast.addEventListener("mouseenter", Swal.stopTimer);
        toast.addEventListener("mouseleave", Swal.resumeTimer);
    },
});
window.Toast = Toast;
document.addEventListener("livewire:init", () => {
    Livewire.on("show-delete-confirmation", () => {
        Swal.fire({
            title: "Are you sure?",
            text: "You won't be able to revert this!",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Yes, delete it!",
        }).then((result) => {
            if (result.isConfirmed) {
                Livewire.dispatch("deleteConfirmed");
            }
        });
    });
});

//Sweetalert2==================================================END
//-------------------------------------------------------------
//-------------------------------------------------------------
//Notyf==================================================START
import { Notyf } from "notyf";
import "notyf/notyf.min.css";

window.notyf = new Notyf({
    duration: 3000,
    position: {
        x: "right",
        y: "top",
    },
});
document.addEventListener("livewire:init", () => {
    Livewire.on("notify", ({ type, message }) => {
        if (type === "success") {
            notyf.success(message);
        } else {
            notyf.error(message);
        }
    });
});

//Notyf==================================================END
//-------------------------------------------------------------
//-------------------------------------------------------------
//FlatPickr==================================================START
import flatpickr from "flatpickr";
import "flatpickr/dist/flatpickr.min.css";

window.flatpickr = flatpickr;

window.initFlatpickr = (root = document) => {
    const findAll = (selector) => {
        const matches = root.matches && root.matches(selector) ? [root] : [];
        return matches.concat(Array.from(root.querySelectorAll(selector)));
    };

    findAll(".flatpickr-only-date").forEach((el) => {
        if (el._flatpickr) {
            return;
        }

        flatpickr(el, {
            enableTime: false,
            dateFormat: "Y-m-d",
            defaultDate: el.value || null,
            onChange: function (selectedDates, dateStr) {
                el.dispatchEvent(new Event("input", { bubbles: true }));
            },
        });
    });

    findAll(".flatpickr").forEach((el) => {
        if (el._flatpickr) {
            return;
        }

        let defaultDate = el.value;

        // if only date exists, append current time
        if (defaultDate && defaultDate.length === 10) {
            const now = new Date();

            const hours = String(now.getHours()).padStart(2, "0");
            const minutes = String(now.getMinutes()).padStart(2, "0");

            defaultDate += ` ${hours}:${minutes}`;
        }

        flatpickr(el, {
            enableTime: true,
            time_24hr: true,
            dateFormat: "Y-m-d H:i:S",
            enableSeconds: true,

            defaultDate: defaultDate || new Date(),

            minuteIncrement: 1,

            onChange: function () {
                el.dispatchEvent(new Event("input", { bubbles: true }));
            },
        });
    });
};

document.addEventListener("DOMContentLoaded", () => {
    window.initFlatpickr();
});

document.addEventListener("livewire:navigated", () => {
    window.initFlatpickr();
});

document.addEventListener("livewire:initialized", () => {
    Livewire.hook("morph.updated", ({ el }) => {
        if (el.nodeType === 1) {
            window.initFlatpickr(el);
        }
    });
});
//FlatPickr==================================================END
//--    ====================================================
//TomSelect=================================================START
import TomSelect from "tom-select";
import "tom-select/dist/css/tom-select.css";

window.TomSelect = TomSelect;

window.initTomSelect = () => {
    document.querySelectorAll(".tom-select").forEach((el) => {
        // Skip if already initialised and still attached to the DOM.
        if (el.tomselect) {
            return;
        }

        const control = new TomSelect(el, {
            allowEmptyOption: true,
            create: false,
            placeholder: el.dataset.placeholder || "Select...",
        });

        // Bridge to Livewire. The field lives inside wire:ignore, so wire:model
        // can't observe it directly — push the value to the property named in
        // data-wire-model (set by the <x-tom-select> component) on every change.
        const wireProperty = el.dataset.wireModel;
        if (wireProperty) {
            control.on("change", (value) => {
                const component = window.Livewire?.find(
                    el.closest("[wire\\:id]")?.getAttribute("wire:id")
                );
                component?.set(wireProperty, value);
            });
        }
    });
};

document.addEventListener("DOMContentLoaded", () => {
    window.initTomSelect();
});

document.addEventListener("livewire:navigated", () => {
    window.initTomSelect();
});

document.addEventListener("livewire:initialized", () => {
    Livewire.hook("morph.updated", () => {
        window.initTomSelect();
    });
});
//TomSelect=================================================END
//--    ====================================================
//Custom Forms Select (Alpine, no jQuery/3rd-party)=========START
import "./select-component.js";
//Custom Forms Select======================================END
//--    ====================================================
//Sortable==================================================START
import Sortable from "sortablejs";

window.Sortable = Sortable;

//Sortable==================================================END
//--    ====================================================
//Boxicons==================================================START
// import 'boxicons/css/boxicons.min.css';

//Boxicons==================================================END
// fancybox==================================================START

import { Fancybox } from "@fancyapps/ui";
import "@fancyapps/ui/dist/fancybox/fancybox.css";

function initFancybox() {
    Fancybox.unbind("[data-fancybox]");
    Fancybox.close();

    Fancybox.bind("[data-fancybox]", {
        groupAll: false,
    });
}

document.addEventListener("DOMContentLoaded", () => {
    initFancybox();
});

document.addEventListener("livewire:navigated", () => {
    initFancybox();
});

if (typeof Livewire !== 'undefined') {
    Livewire.hook("morph.updated", () => {
        initFancybox();
    });
}

// Track open state on ALL Fancybox instances (both bind() and show()) via defaults.
if (Fancybox.defaults) {
    Fancybox.defaults.on = {
        open: () => {
            window._fancyboxOpen = true;
        },
        destroy: () => {
            setTimeout(() => {
                window._fancyboxOpen = false;
            }, 50);
        },
    };
}

// Prevent Escape / clicks inside Fancybox from closing parent Alpine x-modal.
document.addEventListener(
    "keydown",
    (e) => {
        if (e.key === "Escape" && window._fancyboxOpen) {
            e.stopImmediatePropagation();
        }
    },
    true,
);

document.addEventListener(
    "click",
    (e) => {
        if (window._fancyboxOpen && e.target.closest(".fancybox__container")) {
            e.stopPropagation();
        }
    },
    true,
);

document.addEventListener("DOMContentLoaded", () => {
    Fancybox.bind("[data-fancybox]", {});
});
// fancybox==================================================END

// ChartJs==================================================START
import Chart from "chart.js/auto";

window.Chart = Chart;

// ChartJs==================================================END

// select2==================================================START
import select2 from "select2";
import "select2/dist/css/select2.min.css";
window.select2 = select2;
$(function () {
    console.log("select2 loaded:", typeof select2);
});

// select2==================================================END

// WebPush==================================================START
function urlBase64ToUint8Array(base64String) {
    const padding = "=".repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding)
        .replace(/-/g, "+")
        .replace(/_/g, "/");
    const rawData = window.atob(base64);
    return Uint8Array.from([...rawData].map((c) => c.charCodeAt(0)));
}

// Browser notifications are a choice per browser. Turning them off here is remembered,
// so the next page load does not switch them on again.
const PUSH_OFF_KEY = "browser-push-off";

const pushOff = {
    get: () => { try { return localStorage.getItem(PUSH_OFF_KEY) === "1"; } catch { return false; } },
    set: (off) => { try { off ? localStorage.setItem(PUSH_OFF_KEY, "1") : localStorage.removeItem(PUSH_OFF_KEY); } catch { /* private window */ } },
};

const pushCapable = () => "serviceWorker" in navigator && "PushManager" in window && "Notification" in window;
// Empty when the server has no VAPID keys (php artisan webpush:vapid).
const pushConfigured = () => !!document.querySelector('meta[name="vapid-public-key"]')?.content;
const pushSupported = () => pushCapable() && pushConfigured();

async function pushRequest(method, path = "", body = null) {
    const response = await fetch(`/admin/push-subscriptions${path}`, {
        method,
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
        },
        body: body ? JSON.stringify(body) : null,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || "The server did not accept the request.");
    return data;
}

async function subscribePush() {
    await navigator.serviceWorker.register("/service-worker.js");
    const registration = await navigator.serviceWorker.ready;
    const subscription =
        (await registration.pushManager.getSubscription()) ??
        (await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(document.querySelector('meta[name="vapid-public-key"]').content),
        }));
    await pushRequest("POST", "", subscription.toJSON());
}

window.browserPush = {
    /** unsupported | not-set-up | blocked | off | on */
    async state() {
        if (!pushCapable()) return "unsupported";
        if (!pushConfigured()) return "not-set-up";
        if (Notification.permission === "denied") return "blocked";
        if (Notification.permission !== "granted" || pushOff.get()) return "off";
        const registration = await navigator.serviceWorker.getRegistration("/service-worker.js");
        return (await registration?.pushManager.getSubscription()) ? "on" : "off";
    },
    /** Must be called from a click: browsers show the permission question only then. */
    async enable() {
        if (!pushSupported() || (await Notification.requestPermission()) !== "granted") return this.state();
        await subscribePush();
        pushOff.set(false);
        return this.state();
    },
    async disable() {
        pushOff.set(true);
        const registration = await navigator.serviceWorker.getRegistration("/service-worker.js");
        const subscription = await registration?.pushManager.getSubscription();
        if (subscription) {
            const { endpoint } = subscription;
            await subscription.unsubscribe();
            await pushRequest("DELETE", "", { endpoint });
        }
        return this.state();
    },
    test: () => pushRequest("POST", "/test"),
};

window.registerWebPush = () => window.browserPush.enable().catch((e) => console.error("WebPush registration failed:", e));

document.addEventListener("DOMContentLoaded", () => {
    // Already allowed earlier: keep this browser linked to the person who is logged in now.
    if (pushSupported() && Notification.permission === "granted" && !pushOff.get()) {
        subscribePush().catch((e) => console.error("WebPush registration failed:", e));
    }
    navigator.serviceWorker?.addEventListener("message", (event) => {
        if (event.data?.type === "notification-received") window.Livewire?.dispatch("notification-received");
    });
});
// WebPush==================================================END
