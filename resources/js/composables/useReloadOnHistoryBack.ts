import { router } from '@inertiajs/vue3';
import { onMounted } from 'vue';

/*
 * Al regresar con el historial (botón "Volver" o atrás del navegador),
 * Inertia restaura la página con las props guardadas, sin pedirlas al
 * servidor. Este composable vuelve a pedirlas para mostrar datos al día
 * (por ejemplo, pagos de patrocinadores registrados en otra página).
 */

let restoredFromHistory = false;

if (typeof window !== 'undefined') {
    window.addEventListener('popstate', () => {
        restoredFromHistory = true;
    });

    // Cualquier visita normal (no de historial) limpia la bandera.
    router.on('start', () => {
        restoredFromHistory = false;
    });
}

export function useReloadOnHistoryBack(only?: string[]): void {
    onMounted(() => {
        if (!restoredFromHistory) {
            return;
        }

        restoredFromHistory = false;

        router.reload({
            ...(only ? { only } : {}),
        });
    });
}
