<script setup lang="ts">
import {
    ArrowRight,
    BellRing,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Maximize2,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

/*
 * Avisos del inicio. Se administran desde Admin > Banners eligiendo
 * la página "Avisos (Inicio)". Cada aviso activo es una diapositiva:
 * imagen + título + texto + botón. Con varios avisos se muestra un
 * carrusel automático (se pausa al pasar el cursor).
 *
 * Formato del texto (descripción):
 *   - Línea en blanco          → nuevo párrafo.
 *   - Línea con "- ", "* ", "• " → elemento de lista con palomita.
 *   - **texto**                → negritas.
 *   - El primer párrafo se muestra más grande (entrada del aviso).
 */
interface Promo {
    id: number;
    title: string | null;
    description: string | null;
    image: string | null;
    mobile_image: string | null;
    button_text: string | null;
    button_url: string | null;
}

interface Segment {
    text: string;
    bold: boolean;
}

type Block =
    | { type: 'p'; lines: Segment[][] }
    | { type: 'list'; items: Segment[][] };

const props = defineProps<{
    promos: Promo[];
}>();

const AUTOPLAY_MS = 9000;

const current = ref(0);
const direction = ref<'next' | 'prev'>('next');
const paused = ref(false);
const lightbox = ref<string | null>(null);

let timer: ReturnType<typeof setInterval> | null = null;
let touchStartX = 0;

const total = computed(() => props.promos?.length ?? 0);
const promo = computed(() => props.promos[current.value]);

const imageUrl = (image: string | null): string | null => {
    if (!image) {
        return null;
    }

    return /^https?:\/\//.test(image) ? image : `/storage/${image}`;
};

const isExternal = (url: string): boolean => {
    if (!/^https?:\/\//.test(url)) {
        return false;
    }

    try {
        return new URL(url).host !== window.location.host;
    } catch {
        return true;
    }
};

const isWhatsApp = (url: string | null): boolean =>
    !!url && /(wa\.me|whatsapp\.com)/i.test(url);

/* ---------- Formato del texto ---------- */

const parseInline = (line: string): Segment[] =>
    line
        .split(/(\*\*[^*]+\*\*)/g)
        .filter(Boolean)
        .map((part) =>
            part.startsWith('**') && part.endsWith('**')
                ? { text: part.slice(2, -2), bold: true }
                : { text: part, bold: false },
        );

const LIST_MARK = /^\s*(?:[-*•]|\d+[.)])\s+/;

const parseDescription = (text: string | null): Block[] => {
    if (!text) {
        return [];
    }

    const blocks: Block[] = [];

    for (const rawLine of text.replace(/\r\n?/g, '\n').split('\n')) {
        const line = rawLine.trim();
        const last = blocks[blocks.length - 1];

        if (!line) {
            blocks.push({ type: 'p', lines: [] });
            continue;
        }

        if (LIST_MARK.test(line)) {
            const item = parseInline(line.replace(LIST_MARK, ''));

            if (last?.type === 'list') {
                last.items.push(item);
            } else {
                blocks.push({ type: 'list', items: [item] });
            }

            continue;
        }

        if (last?.type === 'p') {
            last.lines.push(parseInline(line));
        } else {
            blocks.push({ type: 'p', lines: [parseInline(line)] });
        }
    }

    return blocks.filter((block) =>
        block.type === 'p' ? block.lines.length > 0 : true,
    );
};

const blocks = computed(() => parseDescription(promo.value?.description));

/* ---------- Carrusel ---------- */

const goTo = (index: number, dir?: 'next' | 'prev'): void => {
    if (!total.value) {
        return;
    }

    direction.value = dir ?? (index > current.value ? 'next' : 'prev');
    current.value = (index + total.value) % total.value;
};

const next = (): void => goTo(current.value + 1, 'next');
const prev = (): void => goTo(current.value - 1, 'prev');

const stopAutoplay = (): void => {
    if (timer) {
        clearInterval(timer);
        timer = null;
    }
};

const startAutoplay = (): void => {
    stopAutoplay();

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    if (total.value > 1 && !reduceMotion) {
        timer = setInterval(() => {
            if (!paused.value && !lightbox.value) {
                next();
            }
        }, AUTOPLAY_MS);
    }
};

// Reinicia el conteo cuando el usuario cambia de aviso manualmente.
watch(current, startAutoplay);

const onTouchStart = (event: TouchEvent): void => {
    touchStartX = event.touches[0]?.clientX ?? 0;
};

const onTouchEnd = (event: TouchEvent): void => {
    const deltaX = (event.changedTouches[0]?.clientX ?? 0) - touchStartX;

    if (Math.abs(deltaX) > 50) {
        if (deltaX < 0) {
            next();
        } else {
            prev();
        }
    }
};

const onKeydown = (event: KeyboardEvent): void => {
    if (lightbox.value && event.key === 'Escape') {
        lightbox.value = null;
    }
};

onMounted(() => {
    startAutoplay();
    window.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
    stopAutoplay();
    window.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <section
        v-if="total"
        id="avisos"
        class="landing-promos-section"
        aria-roledescription="carrusel"
        aria-label="Avisos"
        @mouseenter="paused = true"
        @mouseleave="paused = false"
        @focusin="paused = true"
        @focusout="paused = false"
    >
        <span class="landing-promos-blob landing-promos-blob--one" />
        <span class="landing-promos-blob landing-promos-blob--two" />

        <div class="landing-container">
            <div class="landing-promos-top">
                <span class="landing-promos-badge">
                    <span class="landing-promos-pulse" />
                    <BellRing :size="15" />
                    Avisos importantes
                </span>

                <div
                    v-if="total > 1"
                    class="landing-promos-nav"
                >
                    <button
                        type="button"
                        aria-label="Aviso anterior"
                        @click="prev"
                    >
                        <ChevronLeft :size="20" />
                    </button>

                    <span class="landing-promos-counter">
                        {{ current + 1 }} / {{ total }}
                    </span>

                    <button
                        type="button"
                        aria-label="Siguiente aviso"
                        @click="next"
                    >
                        <ChevronRight :size="20" />
                    </button>
                </div>
            </div>

            <div
                class="landing-promos-stage"
                @touchstart.passive="onTouchStart"
                @touchend.passive="onTouchEnd"
            >
                <Transition
                    :name="`landing-promo-${direction}`"
                    mode="out-in"
                >
                    <article
                        v-if="promo"
                        :key="promo.id"
                        class="landing-promo-slide"
                        :class="{ 'landing-promo-slide--no-image': !promo.image }"
                        aria-roledescription="diapositiva"
                        :aria-label="`${current + 1} de ${total}`"
                    >
                        <div
                            v-if="promo.image"
                            class="landing-promo-media"
                        >
                            <button
                                type="button"
                                class="landing-promo-image"
                                aria-label="Ver imagen completa"
                                @click="lightbox = imageUrl(promo.image)"
                            >
                                <picture>
                                    <source
                                        v-if="promo.mobile_image"
                                        media="(max-width: 640px)"
                                        :srcset="imageUrl(promo.mobile_image) ?? undefined"
                                    />

                                    <img
                                        :src="imageUrl(promo.image) ?? undefined"
                                        :alt="promo.title ?? 'Aviso Sonríe Corriendo'"
                                        loading="lazy"
                                    />
                                </picture>

                                <span class="landing-promo-zoom">
                                    <Maximize2 :size="16" />
                                </span>
                            </button>
                        </div>

                        <div class="landing-promo-body">
                            <h2 v-if="promo.title">
                                {{ promo.title }}
                            </h2>

                            <div class="landing-promo-text">
                                <template
                                    v-for="(block, blockIndex) in blocks"
                                    :key="blockIndex"
                                >
                                    <p
                                        v-if="block.type === 'p'"
                                        :class="{ 'landing-promo-lead': blockIndex === 0 }"
                                    >
                                        <template
                                            v-for="(line, lineIndex) in block.lines"
                                            :key="lineIndex"
                                        >
                                            <br v-if="lineIndex > 0" />
                                            <template
                                                v-for="(segment, segmentIndex) in line"
                                                :key="segmentIndex"
                                            >
                                                <strong v-if="segment.bold">{{ segment.text }}</strong>
                                                <template v-else>{{ segment.text }}</template>
                                            </template>
                                        </template>
                                    </p>

                                    <ul v-else>
                                        <li
                                            v-for="(item, itemIndex) in block.items"
                                            :key="itemIndex"
                                        >
                                            <CheckCircle2 :size="18" />
                                            <span>
                                                <template
                                                    v-for="(segment, segmentIndex) in item"
                                                    :key="segmentIndex"
                                                >
                                                    <strong v-if="segment.bold">{{ segment.text }}</strong>
                                                    <template v-else>{{ segment.text }}</template>
                                                </template>
                                            </span>
                                        </li>
                                    </ul>
                                </template>
                            </div>

                            <a
                                v-if="promo.button_url"
                                :href="promo.button_url"
                                class="landing-promo-button"
                                :class="{ 'landing-promo-button--whatsapp': isWhatsApp(promo.button_url) }"
                                :target="isExternal(promo.button_url) ? '_blank' : undefined"
                                :rel="isExternal(promo.button_url) ? 'noopener noreferrer' : undefined"
                            >
                                <svg
                                    v-if="isWhatsApp(promo.button_url)"
                                    viewBox="0 0 24 24"
                                    width="20"
                                    height="20"
                                    fill="currentColor"
                                    aria-hidden="true"
                                >
                                    <path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.79-1.47-1.76-1.65-2.05-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.6-.92-2.2-.24-.58-.49-.5-.67-.5h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.3 1.27.49 1.7.62.71.23 1.36.2 1.88.12.57-.09 1.75-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35zM12.05 21.5h-.01a9.43 9.43 0 0 1-4.8-1.31l-.35-.2-3.57.93.95-3.48-.22-.36a9.4 9.4 0 0 1-1.44-5.02c0-5.2 4.24-9.44 9.45-9.44 2.52 0 4.9.99 6.68 2.77a9.38 9.38 0 0 1 2.76 6.68c0 5.21-4.24 9.43-9.45 9.43zm8.04-17.47A11.3 11.3 0 0 0 12.05.7C5.78.7.68 5.8.68 12.06c0 2 .52 3.96 1.52 5.68L.58 23.3l5.7-1.5a11.33 11.33 0 0 0 5.76 1.47h.01c6.27 0 11.37-5.1 11.37-11.36 0-3.04-1.18-5.89-3.33-8.04z" />
                                </svg>

                                {{ promo.button_text || 'Ver más' }}

                                <ArrowRight
                                    v-if="!isWhatsApp(promo.button_url)"
                                    :size="18"
                                />
                            </a>
                        </div>
                    </article>
                </Transition>
            </div>

            <div
                v-if="total > 1"
                class="landing-promos-dots"
                role="tablist"
            >
                <button
                    v-for="(item, index) in promos"
                    :key="item.id"
                    type="button"
                    role="tab"
                    :aria-selected="index === current"
                    :aria-label="`Ver aviso ${index + 1}`"
                    :class="{
                        'is-active': index === current,
                        'is-paused': paused,
                    }"
                    :style="{ '--promo-autoplay': `${AUTOPLAY_MS}ms` }"
                    @click="goTo(index)"
                >
                    <span />
                </button>
            </div>
        </div>

        <Teleport to="body">
            <Transition name="landing-promo-lightbox">
                <div
                    v-if="lightbox"
                    class="landing-promo-lightbox"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Imagen del aviso"
                    @click.self="lightbox = null"
                >
                    <button
                        type="button"
                        class="landing-promo-lightbox-close"
                        aria-label="Cerrar"
                        @click="lightbox = null"
                    >
                        <X :size="22" />
                    </button>

                    <img
                        :src="lightbox"
                        alt="Imagen del aviso"
                    />
                </div>
            </Transition>
        </Teleport>
    </section>
</template>
