/**
 * Contador de tráfico propio (sin servicios externos).
 *
 * En cada página pública envía al servidor la ruta, de dónde llegó el
 * visitante, la zona horaria e idioma del navegador; al salir de la página
 * envía cuánto tiempo estuvo en ella. Los identificadores son anónimos
 * y aleatorios: no se usa la IP ni datos personales.
 */

const VISITOR_KEY = 'sc_traffic_visitor';
const SESSION_KEY = 'sc_traffic_session';

/** 30 minutos sin actividad cierran la visita, como en otras herramientas de analítica. */
const SESSION_TIMEOUT_MS = 30 * 60 * 1000;

const TRACK_URL = '/visita';
const DURATION_URL = '/visita/duracion';

interface StoredSession {
    id: string;
    lastSeen: number;
}

interface CurrentView {
    id: string;
    url: string;
    activeMs: number;
    visibleSince: number | null;
}

let currentView: CurrentView | null = null;
let listenersReady = false;

function uuid(): string {
    if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) {
        return crypto.randomUUID();
    }

    // Respaldo para navegadores viejos o contextos sin HTTPS.
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const random = (Math.random() * 16) | 0;

        return (char === 'x' ? random : (random & 0x3) | 0x8).toString(16);
    });
}

function storage(): Storage | null {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}

function visitorId(): string {
    const store = storage();
    let id = store?.getItem(VISITOR_KEY) ?? null;

    if (!id) {
        id = uuid();
        store?.setItem(VISITOR_KEY, id);
    }

    return id;
}

/** Devuelve la sesión vigente o abre una nueva (la página es la de entrada). */
function session(forceNew: boolean): { id: string; isEntry: boolean } {
    const store = storage();
    const now = Date.now();
    let stored: StoredSession | null = null;

    try {
        stored = JSON.parse(store?.getItem(SESSION_KEY) ?? 'null');
    } catch {
        stored = null;
    }

    const isEntry = forceNew || !stored || now - stored.lastSeen > SESSION_TIMEOUT_MS;
    const id = isEntry || !stored ? uuid() : stored.id;

    store?.setItem(SESSION_KEY, JSON.stringify({ id, lastSeen: now }));

    return { id, isEntry };
}

function touchSession(): void {
    const store = storage();

    try {
        const stored: StoredSession | null = JSON.parse(store?.getItem(SESSION_KEY) ?? 'null');

        if (stored) {
            store?.setItem(SESSION_KEY, JSON.stringify({ ...stored, lastSeen: Date.now() }));
        }
    } catch {
        // Sin almacenamiento disponible no hay nada que actualizar.
    }
}

function send(url: string, data: Record<string, string | number | boolean | null>): void {
    const body = new URLSearchParams();

    Object.entries(data).forEach(([key, value]) => {
        if (value === null || value === '') {
            return;
        }

        body.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
    });

    // sendBeacon sobrevive al cierre de la pestaña; fetch es el respaldo.
    if (navigator.sendBeacon?.(url, body)) {
        return;
    }

    fetch(url, {
        method: 'POST',
        body,
        keepalive: true,
        credentials: 'same-origin',
    }).catch(() => undefined);
}

function activeSeconds(view: CurrentView): number {
    const running = view.visibleSince === null ? 0 : Date.now() - view.visibleSince;

    return Math.round((view.activeMs + running) / 1000);
}

/** Envía el tiempo acumulado en la página actual (el servidor se queda con el mayor). */
function flushDuration(): void {
    if (!currentView) {
        return;
    }

    send(DURATION_URL, {
        view_id: currentView.id,
        seconds: activeSeconds(currentView),
    });
}

function setupListeners(): void {
    if (listenersReady) {
        return;
    }

    listenersReady = true;

    // Solo cuenta el tiempo con la pestaña visible.
    document.addEventListener('visibilitychange', () => {
        if (!currentView) {
            return;
        }

        if (document.visibilityState === 'hidden') {
            if (currentView.visibleSince !== null) {
                currentView.activeMs += Date.now() - currentView.visibleSince;
                currentView.visibleSince = null;
            }

            flushDuration();
        } else {
            currentView.visibleSince = Date.now();
            touchSession();
        }
    });

    window.addEventListener('pagehide', flushDuration);
}

/**
 * Llamar en cada navegación de Inertia. `isPublic` indica si la página
 * pertenece al sitio público (el admin y la cuenta del cliente no cuentan).
 */
export function trackPageView(url: string, isPublic: boolean): void {
    if (typeof window === 'undefined' || navigator.webdriver) {
        return;
    }

    setupListeners();

    const absolute = new URL(url, window.location.origin);
    const href = absolute.pathname + absolute.search;

    if (currentView?.url === href) {
        return;
    }

    // Cierra la página anterior antes de registrar la nueva.
    flushDuration();
    currentView = null;

    if (!isPublic) {
        return;
    }

    const params = absolute.searchParams;
    const utmSource = params.get('utm_source');

    // Un enlace de campaña siempre inicia una visita nueva para atribuirla bien.
    const { id: sessionId, isEntry } = session(utmSource !== null);

    const viewId = uuid();

    currentView = {
        id: viewId,
        url: href,
        activeMs: 0,
        visibleSince: document.visibilityState === 'visible' ? Date.now() : null,
    };

    let timezone: string | null = null;

    try {
        timezone = Intl.DateTimeFormat().resolvedOptions().timeZone ?? null;
    } catch {
        timezone = null;
    }

    send(TRACK_URL, {
        view_id: viewId,
        visitor_id: visitorId(),
        session_id: sessionId,
        is_entry: isEntry,
        path: absolute.pathname,
        referrer: isEntry ? document.referrer : null,
        utm_source: isEntry ? utmSource : null,
        utm_medium: isEntry ? params.get('utm_medium') : null,
        utm_campaign: isEntry ? params.get('utm_campaign') : null,
        timezone,
        language: navigator.language ?? null,
        touch: navigator.maxTouchPoints > 1,
    });
}
