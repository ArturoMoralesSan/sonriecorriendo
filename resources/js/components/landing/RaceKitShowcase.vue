<script setup lang="ts">
/**
 * "Qué incluye tu inscripción" + "Al terminar · Kit de recuperación".
 *
 * Las inclusiones vienen por distancia; aquí se juntan: lo que está en
 * todas las distancias sale una vez y lo que no, con "Solo 10K".
 */
import { Check } from 'lucide-vue-next';
import { computed } from 'vue';

import { kitIcon } from '@/lib/kitIcons';
import { vReveal } from '@/lib/reveal';

interface ShowcaseItem {
    name: string;
    description?: string | null;
    icon?: string | null;
    image?: string | null;
}

const props = defineProps<{
    inclusions: (ShowcaseItem & { distance: string })[];
    recovery: ShowcaseItem[];
    /** Nombres de todas las distancias de la carrera. */
    distances: string[];
}>();

const normalize = (value: string) =>
    value
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();

const grouped = computed(() => {
    const map = new Map<string, ShowcaseItem & { distances: string[] }>();

    for (const inclusion of props.inclusions) {
        const key = normalize(inclusion.name);
        const current = map.get(key);

        if (current) {
            if (!current.distances.includes(inclusion.distance)) {
                current.distances.push(inclusion.distance);
            }

            current.description ||= inclusion.description;
            current.icon ||= inclusion.icon;
            current.image ||= inclusion.image;
        } else {
            map.set(key, { ...inclusion, distances: [inclusion.distance] });
        }
    }

    const total = new Set(props.distances).size;

    return [...map.values()].map((item) => ({
        ...item,
        badge:
            total > 1 && item.distances.length < total
                ? `Solo ${item.distances.join(' y ')}`
                : null,
    }));
});

const imageUrl = (path: string) =>
    /^(https?:)?\/\//.test(path) || path.startsWith('/') ? path : `/storage/${path}`;

const hasContent = computed(() => grouped.value.length > 0 || props.recovery.length > 0);
</script>

<template>
    <section v-if="hasContent" id="que-incluye" class="kit-showcase">
        <div class="kit-container">
            <!-- QUÉ INCLUYE -->
            <template v-if="grouped.length">
                <div v-reveal class="kit-heading">
                    <h2>Qué incluye tu inscripción</h2>
                </div>

                <div class="kit-cards">
                    <article
                        v-for="(item, index) in grouped"
                        :key="item.name"
                        v-reveal="(index % 4) * 80"
                        class="kit-card"
                        :class="{ 'has-photo': item.image }"
                    >
                        <div v-if="item.image" class="kit-card-photo">
                            <img :src="imageUrl(item.image)" :alt="item.name" loading="lazy" />
                        </div>

                        <span v-else class="kit-card-icon">
                            <component :is="kitIcon(item.icon) ?? Check" :size="36" />
                        </span>

                        <component
                            :is="kitIcon(item.icon) ?? Check"
                            v-if="!item.image"
                            class="kit-card-mark"
                            aria-hidden="true"
                        />

                        <div class="kit-card-body">
                            <span v-if="item.badge" class="kit-badge">{{ item.badge }}</span>
                            <h3>{{ item.name }}</h3>
                            <p v-if="item.description">{{ item.description }}</p>
                        </div>
                    </article>
                </div>
            </template>

            <!-- KIT DE RECUPERACIÓN -->
            <div
                v-if="recovery.length"
                v-reveal
                class="kit-recovery"
                :class="{ 'is-first': !grouped.length }"
            >
                <div class="kit-recovery-text">
                    <span class="kit-kicker">Al terminar</span>
                    <h2>Kit de recuperación</h2>
                    <p>Recarga energía en la meta con todo esto.</p>
                </div>

                <ul class="kit-recovery-list">
                    <li v-for="item in recovery" :key="item.name">
                        <span class="kit-recovery-visual">
                            <img
                                v-if="item.image"
                                :src="imageUrl(item.image)"
                                :alt="item.name"
                                loading="lazy"
                            />
                            <component
                                :is="kitIcon(item.icon) ?? Check"
                                v-else
                                :size="32"
                            />
                        </span>

                        <span class="kit-recovery-name">
                            <strong>{{ item.name }}</strong>
                            <small v-if="item.description">{{ item.description }}</small>
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>

<style scoped>
.kit-showcase {
    position: relative;
    overflow: hidden;
    padding: 90px 0;
    background: linear-gradient(115deg, #f5fbff 0%, #ffffff 52%, #fff6fb 100%);
    color: #172b4d;
}

.kit-showcase::after {
    position: absolute;
    right: -220px;
    bottom: -260px;
    width: 900px;
    height: 900px;
    content: '';
    background: url('/images/diseno-diagonal.svg') center / contain no-repeat;
    opacity: 0.07;
    pointer-events: none;
}

.kit-container {
    position: relative;
    z-index: 1;
    width: min(1280px, calc(100% - 48px));
    margin: 0 auto;
}

.kit-heading {
    margin-bottom: 34px;
    text-align: center;
}

.kit-kicker {
    display: inline-block;
    margin-bottom: 10px;
    color: #d94c9a;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.12em;
    text-transform: uppercase;
}

.kit-heading h2,
.kit-recovery-text h2 {
    margin: 0;
    font-size: clamp(38px, 4.6vw, 56px);
    font-weight: 800;
    letter-spacing: -1.5px;
    line-height: 1.05;
}

.kit-heading h2 {
    width: fit-content;
    font-size: clamp(42px, 5vw, 60px);
    margin: 0 auto;
    padding-bottom: 0.12em;
    background: var(--landing-gradient-logo);
    background-clip: text;
    -webkit-background-clip: text;
    color: transparent;
}

/* Tarjetas "Qué incluye": mismos colores que la card de eventos */
.kit-cards {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 20px;
}

.kit-card {
    position: relative;
    display: flex;
    flex: 1 1 260px;
    flex-direction: column;
    justify-content: space-between;
    gap: 28px;
    max-width: 410px;
    min-height: 270px;
    overflow: hidden;
    padding: 28px 26px;
    border-radius: 20px;
    background: linear-gradient(#123d72 0%, #12558c 65%, #1769a8 100%);
    box-shadow: 0 10px 25px rgba(18, 61, 114, 0.1);
    color: #fff;
    isolation: isolate;
    transition:
        transform 0.35s ease,
        box-shadow 0.35s ease;
}

/* Degradado del hover, en una capa para poder animarlo */
.kit-card::before {
    position: absolute;
    inset: 0;
    z-index: -1;
    content: '';
    background: linear-gradient(180deg, #249edb 0%, #1769a8 25%, #6753b7 57%, #d94c9a 100%);
    opacity: 0;
    transition: opacity 0.45s ease;
}

.kit-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 22px 42px rgba(18, 61, 114, 0.19);
}

.kit-card:hover::before {
    opacity: 1;
}

/* Foto a sangre con el velo de la card de eventos */
.kit-card.has-photo {
    justify-content: flex-end;
    min-height: 340px;
}

.kit-card-photo {
    position: absolute;
    inset: 0;
    z-index: -2;
}

.kit-card-photo img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.65s cubic-bezier(0.2, 0.7, 0.2, 1);
}

.kit-card:hover .kit-card-photo img {
    transform: scale(1.1);
}

.kit-card.has-photo::after {
    position: absolute;
    inset: 0;
    z-index: -1;
    content: '';
    background: linear-gradient(#123d7214 0%, #123d7240 30%, #123d72cc 62%, #1769a8 100%);
    pointer-events: none;
    transition: opacity 0.45s ease;
}

.kit-card.has-photo::before {
    background: linear-gradient(
        180deg,
        rgba(36, 158, 219, 0.1) 0%,
        rgba(23, 105, 168, 0.2) 25%,
        rgba(103, 83, 183, 0.7) 57%,
        rgba(217, 76, 154, 0.94) 100%
    );
}

.kit-card.has-photo:hover::after {
    opacity: 0;
}

.kit-card-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 76px;
    height: 76px;
    border: 1px solid rgba(255, 255, 255, 0.28);
    border-radius: 22px;
    background: rgba(255, 255, 255, 0.16);
    box-shadow: 0 12px 24px rgba(7, 35, 65, 0.2);
    backdrop-filter: blur(8px);
    transition: transform 0.35s ease;
}

.kit-card:hover .kit-card-icon {
    transform: rotate(-6deg) scale(1.08);
}

/* Ícono gigante de fondo */
.kit-card-mark {
    position: absolute;
    right: -34px;
    bottom: -34px;
    z-index: -1;
    width: 210px;
    height: 210px;
    opacity: 0.1;
    stroke-width: 1.4;
}

.kit-badge {
    display: inline-block;
    margin-bottom: 10px;
    padding: 5px 12px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.93);
    color: #1769a8;
    font-size: 11px;
    font-weight: 800;
}

.kit-card h3 {
    margin: 0;
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -0.5px;
    line-height: 1.12;
    text-shadow: 0 2px 10px rgba(0, 0, 0, 0.18);
}

.kit-card p {
    margin: 8px 0 0;
    color: rgba(255, 255, 255, 0.9);
    font-size: 15px;
    line-height: 1.5;
}

/* Kit de recuperación: misma cintilla que Resultados / Próximamente */
.kit-recovery {
    position: relative;
    display: grid;
    grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
    align-items: center;
    gap: 48px;
    margin-top: 48px;
    overflow: hidden;
    padding: 56px;
    border-radius: 24px;
    background: linear-gradient(110deg, #249edb 0%, #1769a8 28%, #6753b7 62%, #d94c9a 100%);
    box-shadow: 0 16px 35px rgba(23, 43, 77, 0.15);
    color: #fff;
}

.kit-recovery::before,
.kit-recovery::after {
    position: absolute;
    content: '';
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.07);
    pointer-events: none;
}

.kit-recovery::before {
    top: -150px;
    right: 22%;
    width: 360px;
    height: 360px;
}

.kit-recovery::after {
    right: -100px;
    bottom: -180px;
    width: 420px;
    height: 420px;
}

.kit-recovery.is-first {
    margin-top: 0;
}

.kit-recovery-text,
.kit-recovery-list {
    position: relative;
    z-index: 1;
}

.kit-recovery .kit-kicker {
    color: rgba(255, 255, 255, 0.82);
}

.kit-recovery-text p {
    margin: 14px 0 0;
    font-size: 17px;
    opacity: 0.92;
}

.kit-recovery-list {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 16px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.kit-recovery-list li {
    display: flex;
    flex: 1 1 150px;
    flex-direction: column;
    align-items: center;
    gap: 14px;
    max-width: 210px;
    padding: 24px 16px 20px;
    border: 1px solid rgba(255, 255, 255, 0.28);
    border-radius: 20px;
    background: rgba(255, 255, 255, 0.14);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.12);
    text-align: center;
    backdrop-filter: blur(8px);
    transition:
        transform 0.3s ease,
        background 0.3s ease;
}

.kit-recovery-list li:hover {
    transform: translateY(-6px);
    background: rgba(255, 255, 255, 0.24);
}

.kit-recovery-visual {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 78px;
    height: 78px;
    overflow: hidden;
    border-radius: 22px;
    background: #fff;
    box-shadow: 0 12px 26px rgba(7, 35, 65, 0.22);
    color: #1769a8;
}

.kit-recovery-visual img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.kit-recovery-name {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}

.kit-recovery-name strong {
    font-size: 18px;
    font-weight: 800;
}

.kit-recovery-name small {
    font-size: 13px;
    opacity: 0.9;
}

@media (max-width: 900px) {
    .kit-showcase {
        padding: 64px 0;
    }

    .kit-recovery {
        grid-template-columns: minmax(0, 1fr);
        gap: 28px;
        padding: 36px 24px;
        text-align: center;
    }
}

@media (max-width: 520px) {
    .kit-container {
        width: calc(100% - 32px);
    }

    .kit-card {
        flex-basis: 100%;
        max-width: none;
        min-height: 220px;
    }

    .kit-recovery-list li {
        flex-basis: 120px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .kit-card,
    .kit-card::before,
    .kit-card::after,
    .kit-card-icon,
    .kit-card-photo img,
    .kit-recovery-list li {
        transition: none;
    }
}
</style>
