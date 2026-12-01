import type { Directive } from 'vue';

/**
 * v-reveal: muestra el elemento con fade + slide cuando entra al viewport
 * al ir bajando por la página.
 *
 * Uso:
 *   <section v-reveal>            → aparece al entrar en pantalla
 *   <div v-reveal="index * 80">   → con retraso (ms) para escalonar tarjetas
 *
 * - Sin JS / SSR el contenido se ve normal (los estilos se aplican al montar).
 * - Respeta "prefers-reduced-motion".
 * - Los elementos que ya están en pantalla al cargar aparecen de inmediato.
 * - Al terminar limpia sus estilos para no interferir con hovers/transforms.
 */

type RevealElement = HTMLElement & { __revealCleanup?: () => void };

const MAX_DELAY_MS = 600;

let observer: IntersectionObserver | null = null;
const callbacks = new WeakMap<Element, () => void>();

const getObserver = (): IntersectionObserver => {
    if (!observer) {
        observer = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting) {
                        callbacks.get(entry.target)?.();
                    }
                }
            },
            { rootMargin: '0px 0px -8% 0px', threshold: 0 },
        );
    }

    return observer;
};

const shouldAnimate = (): boolean =>
    typeof window !== 'undefined' &&
    'IntersectionObserver' in window &&
    !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export const vReveal: Directive<RevealElement, number | undefined> = {
    mounted(el, binding) {
        if (!shouldAnimate()) {
            return;
        }

        const delay = Math.min(Math.max(Number(binding.value) || 0, 0), MAX_DELAY_MS);

        el.style.opacity = '0';
        el.style.transform = 'translate3d(0, 28px, 0)';
        el.style.willChange = 'opacity, transform';

        const clear = () => {
            el.style.removeProperty('opacity');
            el.style.removeProperty('transform');
            el.style.removeProperty('transition');
            el.style.removeProperty('will-change');
        };

        const reveal = () => {
            getObserver().unobserve(el);
            callbacks.delete(el);

            el.style.transition = `opacity 0.7s ease ${delay}ms, transform 0.7s cubic-bezier(0.2, 0.7, 0.2, 1) ${delay}ms`;

            requestAnimationFrame(() => {
                el.style.opacity = '1';
                el.style.transform = 'translate3d(0, 0, 0)';
            });

            const onEnd = (event: TransitionEvent) => {
                if (event.target === el && event.propertyName === 'opacity') {
                    el.removeEventListener('transitionend', onEnd);
                    clear();
                }
            };

            el.addEventListener('transitionend', onEnd);
        };

        callbacks.set(el, reveal);
        getObserver().observe(el);

        el.__revealCleanup = () => {
            getObserver().unobserve(el);
            callbacks.delete(el);
        };
    },

    beforeUnmount(el) {
        el.__revealCleanup?.();
    },
};
