<script setup lang="ts">
/**
 * Sección pública "Detalle de la ruta": mapa, horarios y puntos del
 * recorrido (salida, hidratación, retornos, meta) por distancia.
 */
import {
    Clock3,
    Droplets,
    ExternalLink,
    Flag,
    MapPin,
    Medal,
    RotateCcw,
    Sunrise,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed, ref, watch } from 'vue';

import RouteMapCanvas from '@/components/landing/RouteMapCanvas.vue';
import { vReveal } from '@/lib/reveal';
import type { RouteDetailFields, RoutePointType } from '@/lib/routeDetail';
import {
    formatTime,
    isPlaced,
    joinKm,
    pointTypeLabel,
} from '@/lib/routeDetail';

const props = defineProps<{
    route: RouteDetailFields & { title: string };
}>();

const POINT_ICONS: Record<RoutePointType, Component> = {
    salida: Flag,
    hidratacion: Droplets,
    retorno: RotateCcw,
    meta: Medal,
    otro: MapPin,
};

const distances = computed(() =>
    (props.route.distances ?? []).filter((distance) => distance.label),
);

const activeIndex = ref(0);

const activeDistance = computed(
    () => distances.value[activeIndex.value] ?? distances.value[0] ?? null,
);

const points = computed(() => activeDistance.value?.points ?? []);

/** Punto resaltado en el mapa y en la lista. */
const activePoint = ref<number | null>(null);

watch(activeIndex, () => {
    activePoint.value = null;
});

const hydrationKm = computed(() =>
    points.value
        .filter((point) => point.type === 'hidratacion' && point.km !== null)
        .map((point) => Number(point.km))
        .filter((km, index, all) => all.indexOf(km) === index)
        .sort((a, b) => a - b),
);

/** Tipos presentes en la distancia activa, en orden fijo (para la leyenda). */
const legend = computed(() => {
    const present = new Set(points.value.map((point) => point.type));

    return (['salida', 'hidratacion', 'retorno', 'meta'] as RoutePointType[])
        .filter((type) => present.has(type));
});

const activation = computed(() => formatTime(props.route.activation_time));
const start = computed(() => formatTime(props.route.start_time));

const mapImage = computed(() =>
    props.route.map_image ? `/storage/${props.route.map_image}` : null,
);

const hasMap = computed(() => !!props.route.map_embed_url || !!mapImage.value);

/* Imagen con puntos (interactiva) primero; Google My Maps como alternativa. */
const mapMode = ref<'image' | 'embed'>(mapImage.value ? 'image' : 'embed');

const showImageMap = computed(() => mapMode.value === 'image' && !!mapImage.value);

const hasPlacedPoints = computed(() => points.value.some((point) => isPlaced(point)));

const canLinkToMap = (point: { x?: number | null; y?: number | null }) =>
    showImageMap.value && isPlaced(point);

const highlight = (index: number) => {
    if (canLinkToMap(points.value[index])) {
        activePoint.value = index;
    }
};

const hasContent = computed(
    () =>
        hasMap.value ||
        distances.value.length > 0 ||
        !!props.route.location ||
        !!activation.value ||
        !!start.value,
);

const formatKm = (km: number | null): string =>
    km === null || km === undefined ? '—' : `${Number(km)}`;
</script>

<template>
    <section v-if="hasContent" id="ruta" class="route-detail">
        <div class="route-detail-container">
            <div v-reveal class="route-detail-heading">
                <span class="route-detail-kicker">Ruta</span>

                <h2>Detalle de la ruta</h2>

                <p v-if="route.location" class="route-detail-location">
                    <MapPin :size="17" />
                    {{ route.location }}
                </p>
            </div>

            <div
                class="route-detail-grid"
                :class="{ 'is-single': !hasMap }"
            >
                <!-- MAPA -->
                <div v-if="hasMap" v-reveal class="route-map-card">
                    <div
                        v-if="mapImage && route.map_embed_url"
                        class="route-map-switch"
                        role="tablist"
                        aria-label="Tipo de mapa"
                    >
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="mapMode === 'image'"
                            :class="{ 'is-active': mapMode === 'image' }"
                            @click="mapMode = 'image'"
                        >
                            Recorrido
                        </button>

                        <button
                            type="button"
                            role="tab"
                            :aria-selected="mapMode === 'embed'"
                            :class="{ 'is-active': mapMode === 'embed' }"
                            @click="mapMode = 'embed'"
                        >
                            Google Maps
                        </button>
                    </div>

                    <RouteMapCanvas
                        v-if="showImageMap"
                        :image="mapImage!"
                        :points="points"
                        :alt="`Mapa del recorrido de ${route.title}`"
                        :active="activePoint"
                        @select="activePoint = $event"
                    />

                    <div v-else class="route-map-frame">
                        <iframe
                            v-if="route.map_embed_url"
                            :src="route.map_embed_url"
                            :title="`Mapa de ${route.title}`"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            allowfullscreen
                        ></iframe>
                    </div>

                    <div class="route-map-footer">
                        <ul v-if="legend.length" class="route-legend">
                            <li
                                v-for="type in legend"
                                :key="type"
                                :class="`is-${type}`"
                            >
                                <span class="route-legend-dot"></span>
                                {{ pointTypeLabel(type) }}
                            </li>
                        </ul>

                        <a
                            v-if="route.maps_url"
                            :href="route.maps_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="route-maps-button"
                        >
                            <MapPin :size="16" />
                            Abrir en Maps
                            <ExternalLink :size="14" />
                        </a>
                    </div>
                </div>

                <!-- INFORMACIÓN -->
                <div class="route-info">
                    <div
                        v-if="activation || start"
                        v-reveal
                        class="route-schedule"
                    >
                        <div v-if="activation" class="route-schedule-item">
                            <Sunrise :size="22" />
                            <div>
                                <span>Activación</span>
                                <strong>{{ activation }}</strong>
                            </div>
                        </div>

                        <div v-if="start" class="route-schedule-item">
                            <Clock3 :size="22" />
                            <div>
                                <span>Salida</span>
                                <strong>{{ start }}</strong>
                            </div>
                        </div>
                    </div>

                    <a
                        v-if="route.maps_url && !hasMap"
                        :href="route.maps_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="route-maps-button is-inline"
                    >
                        <MapPin :size="16" />
                        Abrir en Maps
                        <ExternalLink :size="14" />
                    </a>

                    <div v-if="distances.length" v-reveal class="route-points-card">
                        <div
                            v-if="distances.length > 1"
                            class="route-tabs"
                            role="tablist"
                            aria-label="Distancias"
                        >
                            <button
                                v-for="(distance, index) in distances"
                                :key="distance.label + index"
                                type="button"
                                role="tab"
                                class="route-tab"
                                :class="{ 'is-active': index === activeIndex }"
                                :aria-selected="index === activeIndex"
                                @click="activeIndex = index"
                            >
                                {{ distance.label }}
                            </button>
                        </div>

                        <h3 v-else class="route-points-title">
                            {{ activeDistance?.label }}
                        </h3>

                        <p v-if="hydrationKm.length" class="route-hydration">
                            <Droplets :size="16" />
                            Hidratación en
                            {{ hydrationKm.length === 1 ? 'el km' : 'los km' }}
                            {{ joinKm(hydrationKm) }}
                        </p>

                        <p
                            v-if="showImageMap && hasPlacedPoints"
                            class="route-points-hint"
                        >
                            Toca un punto para verlo en el mapa.
                        </p>

                        <ol class="route-timeline">
                            <li
                                v-for="(point, index) in points"
                                :key="`${activeIndex}-${index}`"
                                :class="[
                                    `is-${point.type}`,
                                    {
                                        'is-linked': canLinkToMap(point),
                                        'is-active': activePoint === index,
                                    },
                                ]"
                                :tabindex="canLinkToMap(point) ? 0 : undefined"
                                @click="highlight(index)"
                                @mouseenter="highlight(index)"
                                @focus="highlight(index)"
                            >
                                <span class="route-timeline-km">
                                    <strong>{{ formatKm(point.km) }}</strong>
                                    <small v-if="point.km !== null">km</small>
                                </span>

                                <span class="route-timeline-icon">
                                    <component
                                        :is="POINT_ICONS[point.type] ?? MapPin"
                                        :size="16"
                                    />
                                </span>

                                <div class="route-timeline-text">
                                    <strong>{{ point.title }}</strong>
                                    <p v-if="point.description">
                                        {{ point.description }}
                                    </p>
                                </div>
                            </li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.route-detail {
    --rd-blue-deep: #12558c;
    --rd-blue: #1769a8;
    --rd-blue-light: #249edb;
    --rd-purple: #6753b7;
    --rd-pink: #d94c9a;
    --rd-text: #172b4d;
    --rd-muted: #64748b;
    --rd-border: #e2ebf2;

    padding: 80px 0 30px;
    background: #f8fafc;
    color: var(--rd-text);
}

.route-detail-container {
    width: min(1180px, calc(100% - 40px));
    margin: 0 auto;
}

/* Encabezado */
.route-detail-heading {
    margin-bottom: 34px;
}

.route-detail-kicker {
    display: inline-block;
    margin-bottom: 10px;
    color: var(--rd-pink);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.12em;
    text-transform: uppercase;
}

.route-detail-heading h2 {
    margin: 0;
    font-size: clamp(30px, 4vw, 44px);
    font-weight: 800;
    letter-spacing: -1.5px;
    line-height: 1.05;
}

.route-detail-location {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 14px 0 0;
    color: var(--rd-muted);
    font-size: 16px;
    font-weight: 600;
}

.route-detail-location svg {
    flex: 0 0 auto;
    color: var(--rd-blue-light);
}

/* Grid */
.route-detail-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
    align-items: start;
    gap: 28px;
}

.route-detail-grid.is-single {
    grid-template-columns: minmax(0, 720px);
}

/* Mapa */
.route-map-card {
    overflow: hidden;
    border: 1px solid var(--rd-border);
    border-radius: 22px;
    background: #fff;
    box-shadow: 0 20px 45px rgba(18, 85, 140, 0.08);
}

.route-map-frame {
    position: relative;
    aspect-ratio: 4 / 3;
    background: #eef4f8;
}

.route-map-frame iframe {
    display: block;
    width: 100%;
    height: 100%;
    border: 0;
}

.route-map-switch {
    display: flex;
    gap: 4px;
    padding: 10px 12px;
    border-bottom: 1px solid var(--rd-border);
}

.route-map-switch button {
    padding: 7px 14px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: var(--rd-muted);
    font: inherit;
    font-size: 13px;
    font-weight: 800;
    cursor: pointer;
}

.route-map-switch button.is-active {
    background: #eef4f8;
    color: var(--rd-blue);
}

.route-points-hint {
    margin: -6px 0 12px;
    color: var(--rd-muted);
    font-size: 12px;
}

.route-timeline li.is-linked {
    margin: 0 -10px;
    padding: 8px 10px;
    border-radius: 14px;
    cursor: pointer;
    transition: background 0.18s ease;
}

.route-timeline li.is-linked:hover,
.route-timeline li.is-active {
    background: #f1f7fb;
}

.route-timeline li.is-linked:focus-visible {
    outline: 2px solid var(--rd-blue-light);
    outline-offset: 1px;
}

.route-timeline li.is-active .route-timeline-icon {
    transform: scale(1.12);
}

.route-timeline-icon {
    transition: transform 0.18s ease;
}

/* Con padding extra, la línea vertical se recorre 10px */
.route-timeline li.is-linked:not(:last-child)::after {
    left: calc(54px + 12px + 16px + 10px);
}

@media (max-width: 520px) {
    .route-timeline li.is-linked:not(:last-child)::after {
        left: calc(44px + 10px + 14px + 10px);
    }
}

.route-map-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 16px 20px;
}

.route-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.route-legend li {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: var(--rd-muted);
    font-size: 13px;
    font-weight: 700;
}

.route-legend-dot {
    width: 11px;
    height: 11px;
    border-radius: 50%;
    background: var(--point-color);
}

.route-maps-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 11px 18px;
    border-radius: 999px;
    background: var(--rd-blue);
    box-shadow: 0 10px 22px rgba(23, 105, 168, 0.22);
    color: #fff;
    font-size: 14px;
    font-weight: 800;
    text-decoration: none;
    transition:
        transform 0.2s ease,
        background 0.2s ease;
}

.route-maps-button:hover {
    background: var(--rd-blue-deep);
    transform: translateY(-1px);
}

.route-maps-button.is-inline {
    align-self: flex-start;
}

/* Información */
.route-info {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.route-schedule {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 12px;
}

.route-schedule-item {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 18px 20px;
    border-radius: 18px;
    background: linear-gradient(120deg, var(--rd-blue) 0%, var(--rd-blue-light) 100%);
    box-shadow: 0 14px 30px rgba(23, 105, 168, 0.18);
    color: #fff;
}

.route-schedule-item:nth-child(2) {
    background: linear-gradient(120deg, var(--rd-purple) 0%, var(--rd-pink) 100%);
    box-shadow: 0 14px 30px rgba(217, 76, 154, 0.18);
}

.route-schedule-item span {
    display: block;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    opacity: 0.85;
}

.route-schedule-item strong {
    display: block;
    margin-top: 2px;
    font-size: 24px;
    font-weight: 800;
    letter-spacing: -0.5px;
}

.route-points-card {
    padding: 22px;
    border: 1px solid var(--rd-border);
    border-radius: 22px;
    background: #fff;
    box-shadow: 0 20px 45px rgba(18, 85, 140, 0.06);
}

.route-tabs {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-bottom: 16px;
    padding: 4px;
    border-radius: 999px;
    background: #eef4f8;
}

.route-tab {
    padding: 8px 18px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: var(--rd-muted);
    font: inherit;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
    transition:
        background 0.2s ease,
        color 0.2s ease;
}

.route-tab.is-active {
    background: #fff;
    box-shadow: 0 4px 12px rgba(18, 85, 140, 0.12);
    color: var(--rd-blue);
}

.route-points-title {
    margin: 0 0 14px;
    font-size: 18px;
    font-weight: 800;
}

.route-hydration {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 18px;
    padding: 10px 14px;
    border-radius: 12px;
    background: #e9f6fd;
    color: #0f6b9c;
    font-size: 14px;
    font-weight: 700;
}

/* Línea de tiempo */
.route-timeline {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.route-timeline li {
    position: relative;
    display: grid;
    grid-template-columns: 54px 34px minmax(0, 1fr);
    align-items: start;
    gap: 12px;
    padding: 8px 0;
}

/* Línea vertical que une los íconos */
.route-timeline li:not(:last-child)::after {
    content: '';
    position: absolute;
    top: 44px;
    bottom: -10px;
    left: calc(54px + 12px + 16px);
    width: 2px;
    background: #e5edf3;
}

.route-timeline-km {
    display: flex;
    align-items: baseline;
    justify-content: flex-end;
    gap: 3px;
    padding-top: 6px;
    color: var(--rd-text);
}

.route-timeline-km strong {
    font-size: 18px;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.route-timeline-km small {
    color: var(--rd-muted);
    font-size: 11px;
    font-weight: 700;
}

.route-timeline-icon {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: var(--point-color);
    box-shadow: 0 6px 14px color-mix(in srgb, var(--point-color) 35%, transparent);
    color: #fff;
}

.route-timeline-text {
    padding-top: 6px;
}

.route-timeline-text strong {
    display: block;
    font-size: 15px;
    font-weight: 800;
}

.route-timeline-text p {
    margin: 3px 0 0;
    color: var(--rd-muted);
    font-size: 13px;
    line-height: 1.45;
}

/* Colores por tipo de punto */
.is-salida {
    --point-color: #1769a8;
}

.is-hidratacion {
    --point-color: #249edb;
}

.is-retorno {
    --point-color: #d94c9a;
}

.is-meta {
    --point-color: #6753b7;
}

.is-otro {
    --point-color: #64748b;
}

@media (max-width: 900px) {
    .route-detail {
        padding-top: 56px;
    }

    .route-detail-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 520px) {
    .route-detail-container {
        width: calc(100% - 32px);
    }

    .route-points-card {
        padding: 18px 14px;
    }

    .route-timeline li {
        grid-template-columns: 44px 30px minmax(0, 1fr);
        gap: 10px;
    }

    .route-timeline li:not(:last-child)::after {
        left: calc(44px + 10px + 14px);
    }

    .route-timeline-icon {
        width: 30px;
        height: 30px;
    }

    .route-schedule-item strong {
        font-size: 20px;
    }
}
</style>
