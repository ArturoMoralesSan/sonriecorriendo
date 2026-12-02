<script setup lang="ts">
/**
 * Sección "Acerca" de Inicio: texto + collage de fotos con visor.
 */
import { ChevronLeft, ChevronRight, Hash, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

import { vReveal } from '@/lib/reveal';

const props = withDefaults(
    defineProps<{
        title?: string | null;
        text?: string | null;
        hashtag?: string | null;
        images?: { id: number; image: string }[];
        /** Nombre para el texto alternativo de las fotos. */
        altName: string;
        defaultTitle?: string;
        /** id del section (para enlaces con ancla). */
        sectionId?: string;
    }>(),
    {
        title: null,
        text: null,
        hashtag: null,
        images: () => [],
        defaultTitle: '¿Quiénes somos?',
        sectionId: 'historia',
    },
);

/** En el collage se muestran hasta 5; el resto se ve en el visor. */
const COLLAGE_MAX = 5;

const heading = computed(() => props.title?.trim() || props.defaultTitle);

const paragraphs = computed(() =>
    (props.text ?? '')
        .split(/\n\s*\n/)
        .map((paragraph) => paragraph.trim())
        .filter(Boolean),
);

const hashtag = computed(() => {
    const value = props.hashtag?.trim().replace(/^#+/, '');

    return value ? `#${value}` : null;
});

const urls = computed(() =>
    (props.images ?? []).map((item) =>
        /^(https?:)?\/\//.test(item.image) || item.image.startsWith('/')
            ? item.image
            : `/storage/${item.image}`,
    ),
);

const collage = computed(() => urls.value.slice(0, COLLAGE_MAX));
const hiddenCount = computed(() => Math.max(0, urls.value.length - COLLAGE_MAX));

const hasContent = computed(
    () => paragraphs.value.length > 0 || urls.value.length > 0,
);

/*
|--------------------------------------------------------------------------
| Visor
|--------------------------------------------------------------------------
*/

const viewerIndex = ref<number | null>(null);

const open = (index: number) => {
    viewerIndex.value = index;
};

const close = () => {
    viewerIndex.value = null;
};

const step = (offset: number) => {
    if (viewerIndex.value === null) {
        return;
    }

    const total = urls.value.length;
    viewerIndex.value = (viewerIndex.value + offset + total) % total;
};

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        close();
    } else if (event.key === 'ArrowLeft') {
        step(-1);
    } else if (event.key === 'ArrowRight') {
        step(1);
    }
};

watch(viewerIndex, (index, previous) => {
    if (index !== null && previous === null) {
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', onKeydown);
    } else if (index === null && previous !== null) {
        document.body.style.overflow = '';
        window.removeEventListener('keydown', onKeydown);
    }
});

onBeforeUnmount(() => {
    if (viewerIndex.value !== null) {
        document.body.style.overflow = '';
        window.removeEventListener('keydown', onKeydown);
    }
});
</script>

<template>
    <section v-if="hasContent" :id="sectionId" class="about-story">
        <div class="about-story-container">
            <h2 v-reveal class="about-story-title">{{ heading }}</h2>

            <div
                class="about-story-grid"
                :class="{
                    'is-text-only': !collage.length,
                    'is-images-only': !paragraphs.length && !hashtag,
                }"
            >
                <div
                    v-if="paragraphs.length || hashtag"
                    v-reveal
                    class="about-story-text"
                >
                    <p v-for="(paragraph, index) in paragraphs" :key="index">
                        {{ paragraph }}
                    </p>

                    <span v-if="hashtag" class="about-story-hashtag">
                        <Hash :size="16" />
                        {{ hashtag.slice(1) }}
                    </span>
                </div>

                <div
                    v-if="collage.length"
                    class="about-story-collage"
                    :class="`has-${collage.length}`"
                >
                    <button
                        v-for="(url, index) in collage"
                        :key="url"
                        v-reveal="index * 90"
                        type="button"
                        class="about-story-photo"
                        :aria-label="`Ver foto ${index + 1} de ${urls.length}`"
                        @click="open(index)"
                    >
                        <img
                            :src="url"
                            :alt="`${altName} - Historia ${index + 1}`"
                            loading="lazy"
                        />

                        <span
                            v-if="hiddenCount && index === collage.length - 1"
                            class="about-story-more"
                        >
                            +{{ hiddenCount }}
                        </span>
                    </button>
                </div>
            </div>
        </div>

        <Teleport to="body">
            <Transition name="about-story-fade">
                <div
                    v-if="viewerIndex !== null"
                    class="about-story-viewer"
                    role="dialog"
                    aria-modal="true"
                    :aria-label="`Foto ${viewerIndex + 1} de ${urls.length}`"
                    @click.self="close"
                >
                    <button
                        type="button"
                        class="about-story-viewer-close"
                        aria-label="Cerrar"
                        @click="close"
                    >
                        <X :size="22" />
                    </button>

                    <button
                        v-if="urls.length > 1"
                        type="button"
                        class="about-story-viewer-nav is-prev"
                        aria-label="Anterior"
                        @click="step(-1)"
                    >
                        <ChevronLeft :size="26" />
                    </button>

                    <img
                        :src="urls[viewerIndex]"
                        :alt="`${altName} - Historia ${viewerIndex + 1}`"
                    />

                    <button
                        v-if="urls.length > 1"
                        type="button"
                        class="about-story-viewer-nav is-next"
                        aria-label="Siguiente"
                        @click="step(1)"
                    >
                        <ChevronRight :size="26" />
                    </button>

                    <span class="about-story-viewer-count">
                        {{ viewerIndex + 1 }} / {{ urls.length }}
                    </span>
                </div>
            </Transition>
        </Teleport>
    </section>
</template>

<style scoped>
.about-story {
    scroll-margin-top: var(--landing-header-height);
    padding: 80px 0;
    background:
        radial-gradient(circle at 0% 0%, rgba(36, 158, 219, 0.08), transparent 40%),
        radial-gradient(circle at 100% 100%, rgba(217, 76, 154, 0.08), transparent 40%),
        #fff;
    color: #172b4d;
}

.about-story-container {
    width: min(1280px, calc(100% - 48px));
    margin: 0 auto;
}

.about-story-grid {
    display: grid;
    grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
    align-items: center;
    gap: 56px;
}

.about-story-grid.is-text-only {
    justify-content: center;
    grid-template-columns: minmax(0, 860px);
}

.about-story-grid.is-images-only {
    grid-template-columns: minmax(0, 1fr);
}

/* Texto */
.about-story-title {
    width: fit-content;
    max-width: 100%;
    margin: 0 auto 36px;
    padding-bottom: 0.1em;
    background: var(--landing-gradient-logo);
    background-clip: text;
    -webkit-background-clip: text;
    color: transparent;
    font-size: clamp(42px, 5vw, 60px);
    font-weight: 800;
    letter-spacing: -1.5px;
    line-height: 1.08;
    overflow-wrap: anywhere;
    text-align: center;
    text-wrap: balance;
}

/* Las palabras muy largas se parten: no invaden las fotos ni se cortan */
.about-story-text {
    min-width: 0;
    overflow-wrap: anywhere;
}

.about-story-text p {
    margin: 0 0 16px;
    color: #475569;
    font-size: 17px;
    line-height: 1.7;
    white-space: pre-line;
}

.about-story-hashtag {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-top: 10px;
    padding: 10px 18px;
    border-radius: 999px;
    background: linear-gradient(110deg, #1769a8, #249edb 55%, #d94c9a);
    box-shadow: 0 12px 26px rgba(23, 105, 168, 0.22);
    color: #fff;
    font-size: 16px;
    font-weight: 800;
    letter-spacing: -0.2px;
}

/* Collage */
.about-story-collage {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    grid-auto-rows: 120px;
    gap: 12px;
}

.about-story-photo {
    position: relative;
    overflow: hidden;
    padding: 0;
    border: 0;
    border-radius: 20px;
    background: #e8eff5;
    box-shadow: 0 16px 34px rgba(18, 85, 140, 0.12);
    cursor: zoom-in;
}

.about-story-photo img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.5s ease;
}

.about-story-photo:hover img {
    transform: scale(1.05);
}

.about-story-photo:focus-visible {
    outline: 3px solid #249edb;
    outline-offset: 3px;
}

.about-story-more {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(18, 85, 140, 0.6);
    color: #fff;
    font-size: 30px;
    font-weight: 800;
}

/* Distribuciones según cuántas fotos hay (la primera, más grande) */
.has-1 .about-story-photo {
    grid-column: span 6;
    grid-row: span 3;
}

.has-2 .about-story-photo {
    grid-column: span 3;
    grid-row: span 3;
}

.has-3 .about-story-photo:first-child {
    grid-column: span 6;
    grid-row: span 2;
}

.has-3 .about-story-photo:not(:first-child) {
    grid-column: span 3;
    grid-row: span 2;
}

.has-4 .about-story-photo:first-child {
    grid-column: span 6;
    grid-row: span 2;
}

.has-4 .about-story-photo:not(:first-child) {
    grid-column: span 2;
    grid-row: span 1;
}

.has-5 .about-story-photo:first-child {
    grid-column: span 4;
    grid-row: span 2;
}

.has-5 .about-story-photo:nth-child(2) {
    grid-column: span 2;
    grid-row: span 2;
}

.has-5 .about-story-photo:nth-child(n + 3) {
    grid-column: span 2;
    grid-row: span 1;
}

/* Visor */
.about-story-viewer {
    position: fixed;
    z-index: 1000;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 60px 70px;
    background: rgba(7, 20, 36, 0.92);
}

.about-story-viewer img {
    max-width: 100%;
    max-height: 100%;
    border-radius: 14px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.4);
    object-fit: contain;
}

.about-story-viewer button {
    position: absolute;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 46px;
    height: 46px;
    border: 0;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.14);
    color: #fff;
    cursor: pointer;
}

.about-story-viewer button:hover {
    background: rgba(255, 255, 255, 0.26);
}

.about-story-viewer-close {
    top: 16px;
    right: 16px;
}

.about-story-viewer-nav.is-prev {
    left: 14px;
}

.about-story-viewer-nav.is-next {
    right: 14px;
}

.about-story-viewer-count {
    position: absolute;
    bottom: 18px;
    left: 50%;
    color: rgba(255, 255, 255, 0.8);
    font-size: 13px;
    font-weight: 700;
    transform: translateX(-50%);
}

.about-story-fade-enter-active,
.about-story-fade-leave-active {
    transition: opacity 0.2s ease;
}

.about-story-fade-enter-from,
.about-story-fade-leave-to {
    opacity: 0;
}

@media (max-width: 960px) {
    .about-story {
        padding: 64px 0;
    }

    .about-story-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 34px;
    }

    .about-story-collage {
        grid-auto-rows: 90px;
    }
}

@media (max-width: 520px) {
    .about-story-container {
        width: calc(100% - 32px);
    }

    .about-story-text p {
        font-size: 16px;
    }

    .about-story-collage {
        gap: 8px;
        grid-auto-rows: 70px;
    }

    .about-story-photo {
        border-radius: 14px;
    }

    .about-story-viewer {
        padding: 60px 12px;
    }

    .about-story-viewer-nav {
        top: auto;
        bottom: 8px;
    }

    .about-story-viewer-nav.is-prev {
        left: calc(50% - 110px);
    }

    .about-story-viewer-nav.is-next {
        right: calc(50% - 110px);
    }
}
</style>
