import "../scss/tabler.scss";
import "../css/app.css";
import Dropdown from "bootstrap/js/dist/dropdown";
import { initializeNfcDiagnostic } from "./nfc-reader";

const terminalScanner = document.querySelector("[data-terminal-scan]");
if (terminalScanner) {
    import("./terminal-qr").then(({ initializeTerminalQr }) => initializeTerminalQr(terminalScanner));
}

const terminalBatch = document.querySelector("[data-terminal-batch-signal]");
if (terminalBatch) {
    const refreshBatch = async () => {
        try {
            if (!document.hidden && !terminalBatch.querySelector("form:focus-within")) {
                const response = await fetch(terminalBatch.dataset.terminalBatchSignal, {
                    headers: { Accept: "application/json" }, cache: "no-store", signal: AbortSignal.timeout(6000),
                });
                if (response.status === 404) {
                    window.location.reload();
                    return;
                }
                if (response.ok) {
                    const { command_id, status } = await response.json();
                    if (command_id !== terminalBatch.dataset.command || status !== terminalBatch.dataset.status) {
                        if (!terminalBatch.querySelector("form:focus-within")) {
                            window.location.reload();
                            return;
                        }
                    }
                }
            }
        } catch {
            // The page also offers manual refresh.
        }
        setTimeout(refreshBatch, 2500);
    };
    setTimeout(refreshBatch, 2500);
}

for (const element of document.querySelectorAll('[data-bs-toggle="dropdown"]'))
    Dropdown.getOrCreateInstance(element);
const menuToggle = document.querySelector("[data-menu-toggle]");
const sidebar = document.getElementById("sidebar");
function setMenu(open) {
    document.body.classList.toggle("menu-open", open);
    menuToggle?.setAttribute("aria-expanded", String(open));
    menuToggle?.setAttribute("aria-label", open ? "Cerrar menú" : "Abrir menú");
    if (open) sidebar?.querySelector("a")?.focus();
    else menuToggle?.focus();
}
menuToggle?.addEventListener("click", () =>
    setMenu(!document.body.classList.contains("menu-open")),
);
document
    .querySelector("[data-close-menu]")
    ?.addEventListener("click", () => setMenu(false));
document.addEventListener("keydown", (event) => {
    if (!document.body.classList.contains("menu-open")) return;
    if (event.key === "Escape") setMenu(false);
    if (event.key === "Tab" && sidebar) {
        const links = [...sidebar.querySelectorAll("a,button")];
        if (event.shiftKey && document.activeElement === links[0]) {
            event.preventDefault();
            links.at(-1)?.focus();
        } else if (!event.shiftKey && document.activeElement === links.at(-1)) {
            event.preventDefault();
            links[0]?.focus();
        }
    }
});
for (const button of document.querySelectorAll("[data-password-toggle]")) {
    button.addEventListener("click", () => {
        const field = document.getElementById(
            button.getAttribute("aria-controls"),
        );
        const reveal = field.type === "password";
        field.type = reveal ? "text" : "password";
        button.setAttribute(
            "aria-label",
            reveal ? "Ocultar contraseña" : "Mostrar contraseña",
        );
        button.setAttribute("aria-pressed", String(reveal));
    });
}
initializeNfcDiagnostic(document.querySelector("[data-nfc-diagnostic]"));

import { initializeAcademicForms, initializeAttendanceConsole, initializeManualAttendance, initializeCredentials, initializeCheckIn } from './attendance-live.js';
initializeAcademicForms();
initializeAttendanceConsole(document.querySelector('[data-attendance-console]'));
initializeManualAttendance();
initializeCredentials(document.querySelector('[data-credential-manager]'));
initializeCheckIn(document.querySelector('[data-checkin]'));
import { initializeSharedTag } from './shared-tag.js';
initializeSharedTag(document.querySelector('[data-shared-tag-reader]'));

// B04: recorrido por perfil; nunca solicita GPS, NFC, cámara o permisos del dispositivo.
import { initializeGuideTour } from './guide-tour.js';
initializeGuideTour();

for (const form of document.querySelectorAll("[data-spanish-validation]")) {
    if (!(form instanceof HTMLFormElement)) continue;
    form.noValidate = true;
    form.addEventListener("submit", (event) => {
        const field = Array.from(form.elements).find((item) => item.willValidate && !item.validity.valid);
        if (!field) return;
        event.preventDefault();
        const feedback = document.getElementById(`${field.id}-validation`);
        if (!feedback) {
            field.reportValidity();
            return;
        }
        if (!feedback.hidden) {
            field.focus();
            return;
        }
        feedback.textContent = field.validity.valueMissing
            ? "Completa este campo."
            : field.validity.tooShort
              ? `Escribe al menos ${field.minLength} caracteres.`
              : "Revisa el valor de este campo.";
        feedback.hidden = false;
        feedback.classList.add("d-block");
        field.setAttribute("aria-invalid", "true");
        const description = field.getAttribute("aria-describedby");
        field.setAttribute("aria-describedby", [description, feedback.id].filter(Boolean).join(" "));
        field.focus();
        field.addEventListener("input", () => {
            feedback.hidden = true;
            feedback.classList.remove("d-block");
            field.removeAttribute("aria-invalid");
            if (description) field.setAttribute("aria-describedby", description);
            else field.removeAttribute("aria-describedby");
        }, { once: true });
    });
}

const draftStorageKey = "smartaulaues.permission-draft";
function readPermissionDraft() {
    try {
        const draft = JSON.parse(sessionStorage.getItem(draftStorageKey));
        if (draft && typeof draft.text === "string" && draft.expiresAt > Date.now()) return draft;
        sessionStorage.removeItem(draftStorageKey);
    } catch {
        // Storage may be unavailable in this browser.
    }
    return null;
}

function clearPermissionDraft() {
    try {
        sessionStorage.removeItem(draftStorageKey);
    } catch {
        // Storage may be unavailable in this browser.
    }
}

const existingDraft = readPermissionDraft();
const submittedDraftKey = document.querySelector("[data-submitted-permission-draft]")?.dataset.submittedPermissionDraft;
if (existingDraft && existingDraft.key === submittedDraftKey) clearPermissionDraft();
document.querySelector('[data-logout]')?.addEventListener("submit", clearPermissionDraft);

const permissionForm = document.querySelector("[data-permission-form]");
if (permissionForm instanceof HTMLFormElement) {
    const notice = permissionForm.querySelector("[data-connection-notice]");
    const evidence = permissionForm.querySelector('input[type="file"]');
    const fileStatus = permissionForm.querySelector("[data-file-status]");
    const reason = permissionForm.elements.namedItem("reason");
    const draftKey = permissionForm.dataset.permissionForm;
    let hasDraft = existingDraft?.key === draftKey;
    if (hasDraft && !reason.value && !reason.matches(":disabled")) {
        reason.value = existingDraft.text;
        permissionForm.querySelector("[data-draft-recovered]").hidden = false;
    }
    const saveDraft = () => {
        if (reason.matches(":disabled")) return;
        if (!reason.value.trim()) {
            if (hasDraft) clearPermissionDraft();
            hasDraft = false;
            return;
        }
        try {
            sessionStorage.setItem(draftStorageKey, JSON.stringify({
                key: draftKey,
                text: reason.value.slice(0, 2000),
                expiresAt: Date.now() + 15 * 60 * 1000,
            }));
            hasDraft = true;
        } catch {
            // The original text remains in the open form.
        }
    };
    const updateConnection = () => {
        notice.hidden = navigator.onLine;
        if (!navigator.onLine) saveDraft();
    };
    reason.addEventListener("input", () => {
        if (hasDraft || !navigator.onLine) saveDraft();
    });
    window.addEventListener("offline", updateConnection);
    window.addEventListener("online", updateConnection);
    updateConnection();
    permissionForm.addEventListener("submit", (event) => {
        if (!navigator.onLine) {
            event.preventDefault();
            saveDraft();
            notice.focus();
        }
    });
    evidence.addEventListener("change", () => {
        fileStatus.textContent = evidence.files[0]?.name ?? "Ningún archivo seleccionado.";
    });
}

const preview = document.getElementById("csv-preview");
if (preview && new URLSearchParams(location.search).has("preview")) preview.focus();

const offlineWarning = document.querySelector("[data-offline-warning]");
if (offlineWarning) {
    const updateOfflineWarning = () => { offlineWarning.hidden = navigator.onLine; };
    window.addEventListener("offline", updateOfflineWarning);
    window.addEventListener("online", updateOfflineWarning);
    updateOfflineWarning();
    document.addEventListener("submit", (event) => {
        if (navigator.onLine || event.target.matches("[data-permission-form]")) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        offlineWarning.focus();
    }, true);
}
