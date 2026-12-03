import { acquireLocation } from "./geographic-access.js";

export const isTerminalToken = (value) => typeof value === "string" && value.length === 20 && !/[^A-Z2-7]/.test(value);

export function initializeTerminalQr(root) {
    const video = root.querySelector("video");
    const camera = root.querySelector("[data-camera]");
    const confirmAction = root.querySelector("[data-confirm-action]");
    const confirm = root.querySelector("[data-confirm]");
    const status = root.querySelector("[data-status]");
    const title = status.querySelector("[data-status-title]");
    const detail = status.querySelector("[data-status-detail]");
    const manual = root.querySelector("[data-manual]");
    const input = manual.querySelector("input");
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let stream, timer, context, packet, operation;

    function showStatus(state, heading, message) {
        status.dataset.state = state;
        title.textContent = heading;
        detail.textContent = message;
    }

    function stopCamera() {
        clearTimeout(timer);
        stream?.getTracks().forEach((track) => track.stop());
        stream = undefined;
        video.srcObject = null;
        video.hidden = true;
    }

    function reset() {
        operation?.abort();
        operation = undefined;
        stopCamera();
        context = packet = undefined;
        input.value = "";
        confirmAction.hidden = true;
        confirm.disabled = false;
        confirm.textContent = "Confirmar asistencia";
        camera.disabled = false;
    }

    function startOperation() {
        operation?.abort();
        operation = new AbortController();
        camera.disabled = true;
        return operation.signal;
    }

    async function send(url, body, signal) {
        const requestSignal = typeof AbortSignal.any === "function"
            ? AbortSignal.any([signal, AbortSignal.timeout(12000)])
            : signal;
        const response = await fetch(url, {
            method: "POST", credentials: "same-origin", cache: "no-store", signal: requestSignal,
            headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf },
            body: JSON.stringify(body),
        });
        const data = await response.json().catch(() => null);
        if (response.status === 401 || response.status === 419 || response.redirected) {
            throw Object.assign(new Error("Tu sesión en SmartAulaUES venció. Vuelve a iniciar sesión y escanea el QR vigente."), { status: 401 });
        }
        if (!response.ok) {
            throw Object.assign(new Error(data?.message || "No se pudo completar la solicitud."), { status: response.status, code: data?.code });
        }
        return data;
    }

    async function resolve(token) {
        if (!isTerminalToken(token)) return;
        reset();
        const signal = startOperation();
        showStatus("pending", "Consultando el QR…", "Estamos buscando la sesión asociada a la terminal.");
        try {
            const data = await send(root.dataset.resolve, { short_token: token }, signal);
            if (signal.aborted) return;
            context = { ...data, short_token: token };
            showStatus("ready", data.subject, data.requires_location
                ? "Confirma tu asistencia y permite el acceso a tu ubicación si se solicita."
                : "Este QR permite confirmar tu asistencia sin solicitar tu ubicación.");
            confirmAction.hidden = false;
        } catch (error) {
            if (signal.aborted) return;
            const rejected = error.status >= 400 && error.status < 500 && error.status !== 429;
            showStatus("error", "No se pudo consultar el QR", rejected ? error.message : "Comprueba tu conexión y vuelve a escanear el código vigente.");
        } finally {
            if (!signal.aborted) camera.disabled = false;
        }
    }

    async function decoder() {
        if ("BarcodeDetector" in window) {
            try {
                if ((await window.BarcodeDetector.getSupportedFormats()).includes("qr_code")) {
                    const detector = new window.BarcodeDetector({ formats: ["qr_code"] });
                    return async () => (await detector.detect(video)).map(({ rawValue }) => rawValue);
                }
            } catch {
                // Fall back to local pixel decoding.
            }
        }
        const { default: jsQR } = await import("jsqr");
        const canvas = document.createElement("canvas");
        const canvasContext = canvas.getContext("2d", { willReadFrequently: true });
        return () => {
            const scale = Math.min(1, 800 / video.videoWidth);
            canvas.width = Math.round(video.videoWidth * scale);
            canvas.height = Math.round(video.videoHeight * scale);
            canvasContext.drawImage(video, 0, 0, canvas.width, canvas.height);
            const image = canvasContext.getImageData(0, 0, canvas.width, canvas.height);
            const result = jsQR(image.data, image.width, image.height);
            return result ? [result.data] : [];
        };
    }

    camera.addEventListener("click", async () => {
        reset();
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            showStatus("error", "Cámara no disponible", "La cámara requiere HTTPS y un navegador compatible.");
            return;
        }
        const signal = startOperation();
        showStatus("pending", "Abriendo cámara…", "Autoriza el acceso a la cámara si el navegador lo solicita.");
        try {
            const receivedStream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: "environment" } } });
            if (signal.aborted) {
                receivedStream.getTracks().forEach((track) => track.stop());
                return;
            }
            stream = receivedStream;
            video.srcObject = stream;
            video.hidden = false;
            await video.play();
            const decode = await decoder();
            if (signal.aborted) return;
            showStatus("ready", "Apunta al QR", "Enfoca el código que aparece en la pantalla de la terminal.");
            async function frame() {
                if (signal.aborted) return;
                try {
                    const values = video.readyState >= 2 ? await decode() : [];
                    if (signal.aborted) return;
                    const token = values.find(isTerminalToken);
                    if (token) {
                        void resolve(token);
                        return;
                    }
                    if (values.length && status.dataset.state !== "error") {
                        showStatus("error", "Código no reconocido", "Apunta al QR de la pantalla de la terminal.");
                    }
                    timer = setTimeout(frame, 180);
                } catch {
                    if (signal.aborted) return;
                    reset();
                    showStatus("error", "No se pudo leer el vídeo", "Activa la cámara de nuevo o introduce el código.");
                }
            }
            void frame();
        } catch {
            if (signal.aborted) return;
            reset();
            showStatus("error", "No se pudo abrir la cámara", "Comprueba el permiso e inténtalo de nuevo.");
        }
    });

    manual.addEventListener("submit", (event) => {
        event.preventDefault();
        void resolve(input.value);
    });
    confirm.addEventListener("click", async () => {
        if (!context) return;
        const signal = startOperation();
        confirm.disabled = true;
        try {
            if (!packet) {
                const { portal_id, challenge_id, short_token, requires_location } = context;
                let location;
                if (requires_location) {
                    showStatus("pending", "Verificando tu ubicación…", "Mantén abierta esta pantalla mientras obtenemos una lectura reciente.");
                    location = { ...(await acquireLocation(JSON.parse(root.dataset.geoOptions), globalThis, { signal })), portal_id };
                }
                if (signal.aborted) return;
                packet = { event_id: crypto.randomUUID(), portal_id, challenge_id, short_token, ...(location && { location }) };
            }
            showStatus("pending", "Enviando asistencia…", "Espera la confirmación de SmartAulaUES.");
            const result = await send(root.dataset.store, packet, signal);
            if (signal.aborted) return;
            if (!["recorded", "already_recorded"].includes(result?.status)) {
                throw new Error("Respuesta de confirmación inesperada.");
            }
            const subject = context.subject;
            reset();
            showStatus("success", result.status === "already_recorded" ? "Asistencia ya registrada" : "Asistencia confirmada",
                subject + " · Tu asistencia figura como presente.");
        } catch (error) {
            if (signal.aborted) return;
            if (error.geographic || error.code?.startsWith("geo_")) {
                packet = undefined;
                if (Date.parse(context.expires_at) > Date.now()) {
                    confirm.textContent = "Volver a verificar ubicación";
                } else {
                    reset();
                    showStatus("error", "Asistencia no registrada", error.message + " Escanea el QR vigente para reintentar.");
                    return;
                }
                showStatus("error", "Asistencia no registrada", error.message);
                return;
            }
            if (error.status && error.status < 500 && error.status !== 429) {
                reset();
                showStatus("error", "Asistencia no registrada", error.message);
                return;
            }
            confirm.textContent = "Reintentar confirmación";
            showStatus("pending", "Asistencia sin confirmar", "Comprueba tu conexión y toca Reintentar confirmación.");
        } finally {
            if (!signal.aborted) {
                confirm.disabled = false;
                camera.disabled = false;
            }
        }
    });

    root.querySelector("[data-reset]").addEventListener("click", () => {
        const sent = Boolean(packet);
        reset();
        if (sent) showStatus("pending", "Asistencia sin confirmar", "Escanea el QR vigente para consultar el resultado con un nuevo intento.");
        else showStatus("ready", "Escaneo cancelado", "Puedes volver a activar la cámara.");
    });
    document.addEventListener("visibilitychange", () => {
        if (!document.hidden || !operation) return;
        const sent = Boolean(packet);
        reset();
        if (sent) showStatus("pending", "Asistencia sin confirmar", "Escanea el QR vigente para consultar el resultado con un nuevo intento.");
        else showStatus("ready", "Escaneo pausado", "Vuelve a escanear el QR cuando estés listo.");
    });
    window.addEventListener("pagehide", reset);
}
