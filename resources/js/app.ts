import { createInertiaApp, router } from '@inertiajs/vue3';

import { initializeTheme } from '@/composables/useAppearance';
// Registra desde el inicio la detección de regreso con el historial.
import '@/composables/useReloadOnHistoryBack';

import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';

import { initializeFlashToast } from '@/lib/flashToast';
import { autoReveal } from '@/lib/reveal';
import { trackPageView } from '@/lib/traffic';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

/** Páginas públicas del sitio (sin layout del admin). */
const PUBLIC_PAGES = new Set([
    'Welcome',
    'Races',
    'Gallery',
    'Shop',
    'RaceShow',
    'GalleryShow',
    'Clubs',
    'Cart',
    'ProductShow',
    'SaleShow',
    'ClubShow',
    'Routes',
    'RouteShow',
    'Discounts',
]);

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),

    layout: (name) => {
        switch (true) {
            // ==========================================
            // PÁGINAS PÚBLICAS
            // ==========================================
            case PUBLIC_PAGES.has(name):
                return null;

            // ==========================================
            // AUTENTICACIÓN
            // ==========================================
            case name.startsWith('auth/'):
                return AuthLayout;

            // ==========================================
            // CONFIGURACIÓN
            // ==========================================
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];

            // ==========================================
            // ADMIN
            // ==========================================
            default:
                return AppLayout;
        }
    },

    progress: {
        color: '#249edb',
    },
});

initializeTheme();

initializeFlashToast();

/*
 * Animación de aparición al hacer scroll en todas las páginas públicas
 * (no en el admin, login ni cuenta del cliente).
 */
router.on('navigate', (event) => {
    // Contador de tráfico: solo registra las páginas públicas.
    trackPageView(
        event.detail.page.url,
        PUBLIC_PAGES.has(event.detail.page.component),
    );

    if (!PUBLIC_PAGES.has(event.detail.page.component)) {
        return;
    }

    // SEO: el título y la descripción vienen del servidor en la prop "seo".
    const seo = event.detail.page.props.seo as
        | { title?: string | null; description?: string }
        | undefined;

    if (seo) {
        document.title = seo.title ? `${seo.title} - ${appName}` : appName;
        document
            .querySelector('meta[name="description"]')
            ?.setAttribute('content', seo.description ?? '');
    }

    // Esperar a que Vue pinte la página nueva.
    requestAnimationFrame(() => requestAnimationFrame(() => autoReveal()));
});
