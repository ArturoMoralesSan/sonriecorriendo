<script setup lang="ts">
/**
 * Imagen del mapa con los puntos del recorrido encima.
 *
 * - Modo público: los puntos se pueden tocar/hover y muestran su info.
 * - Modo editable (admin): clic en la imagen para ubicar el punto
 *   seleccionado, arrastrar marcadores para moverlos y flechas del
 *   teclado para ajustarlos.
 *
 * - `connect`: al entrar en pantalla dibuja una línea animada en los
 *   colores del logo: el camino guardado (`path`) o, si no hay, la que
 *   une los puntos en orden.
 *
 * - `drawing` (admin): arrastrar traza el camino a mano; un clic agrega
 *   un tramo hasta ese lugar.
 *
 * Las posiciones se guardan en % (0-100) respecto a la imagen, así se
 * conservan sin importar el tamaño de pantalla.
 */
import {
    Droplets,
    Flag,
    MapPin,
    Medal,
    RotateCcw,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';

import type { RoutePointType } from '@/lib/routeDetail';
import { isPlaced, kmShort, parsePath, simplifyLine } from '@/lib/routeDetail';

interface CanvasPoint {
    km: number | '' | null;
    type: RoutePointType;
    title: string;
    description?: string | null;
    x?: number | null;
    y?: number | null;
}

const props = withDefaults(
    defineProps<{
        image: string;
        points: CanvasPoint[];
        alt?: string;
        editable?: boolean;
        /** Punto resaltado (índice dentro de `points`). */
        active?: number | null;
        /** Unir los puntos con una línea animada. */
        connect?: boolean;
        /** Camino dibujado. */
        path?: string | null;
        /** Trazar el camino en lugar de ubicar puntos (solo editable). */
        drawing?: boolean;
    }>(),
    {
        alt: 'Mapa del recorrido',
        editable: false,
        active: null,
        connect: false,
        path: null,
        drawing: false,
    },
);

const emit = defineEmits<{
    /** Clic en una zona vacía de la imagen (solo editable). */
    place: [x: number, y: number];
    /** Un marcador se movió (arrastre o teclado; solo editable). */
    move: [index: number, x: number, y: number];
    select: [index: number | null];
    /** Tramo trazado: "x,y x,y" en % (solo `drawing`). */
    stroke: [path: string];
}>();

const ICONS: Record<RoutePointType, Component> = {
    salida: Flag,
    kilometro: MapPin,
    hidratacion: Droplets,
    retorno: RotateCcw,
    meta: Medal,
    otro: MapPin,
};

const surface = ref<HTMLElement | null>(null);

const placed = computed(() =>
    props.points
        .map((point, index) => ({ point, index }))
        .filter(({ point }) => isPlaced(point)),
);

const clamp = (value: number) => Math.min(100, Math.max(0, value));
const round = (value: number) => Math.round(value * 100) / 100;

const toPercent = (event: PointerEvent | MouseEvent) => {
    const rect = surface.value!.getBoundingClientRect();

    return {
        x: round(clamp(((event.clientX - rect.left) / rect.width) * 100)),
        y: round(clamp(((event.clientY - rect.top) / rect.height) * 100)),
    };
};

const onSurfaceClick = (event: MouseEvent) => {
    if (!props.editable) {
        emit('select', null);

        return;
    }

    if (props.drawing) {
        return;
    }

    const { x, y } = toPercent(event);
    emit('place', x, y);
};

/*
|--------------------------------------------------------------------------
| Trazo a mano (drawing)
|--------------------------------------------------------------------------
*/

/** Separación mínima entre puntos del trazo (fracción del ancho). */
const STROKE_STEP = 0.012;

const stroke = ref<{ x: number; y: number }[]>([]);
let strokePointer: number | null = null;

const onStrokeStart = (event: PointerEvent) => {
    if (!props.drawing || !event.isPrimary || event.button !== 0) {
        return;
    }

    event.preventDefault();
    surface.value!.setPointerCapture(event.pointerId);
    strokePointer = event.pointerId;
    stroke.value = [toPercent(event)];
};

const onStrokeMove = (event: PointerEvent) => {
    if (strokePointer !== event.pointerId) {
        return;
    }

    const rect = surface.value!.getBoundingClientRect();
    const point = toPercent(event);
    const last = stroke.value[stroke.value.length - 1];
    const distance = Math.hypot(
        ((point.x - last.x) / 100) * rect.width,
        ((point.y - last.y) / 100) * rect.height,
    );

    if (distance >= rect.width * STROKE_STEP) {
        stroke.value.push(point);
    }
};

const onStrokeEnd = (event: PointerEvent) => {
    if (strokePointer !== event.pointerId) {
        return;
    }

    const points = stroke.value;
    strokePointer = null;
    stroke.value = [];

    if (event.type === 'pointerup') {
        emit('stroke', points.map(({ x, y }) => `${x},${y}`).join(' '));
    }
};

/*
|--------------------------------------------------------------------------
| Línea animada (connect)
|--------------------------------------------------------------------------
*/

const DRAW_SECONDS = 4;

const gradientId = `route-line-${useId()}`;
const imageEl = ref<HTMLImageElement | null>(null);
const size = ref<{ width: number; height: number } | null>(null);
const loaded = ref(false);
const inView = ref(false);

const isDrawn = computed(() => loaded.value && inView.value);

const onImageReady = () => {
    const { naturalWidth: width, naturalHeight: height } = imageEl.value!;

    size.value = width && height ? { width, height } : null;
    loaded.value = true;
};

const toPixels = (point: { x?: number | null; y?: number | null }) => ({
    x: ((point.x as number) / 100) * size.value!.width,
    y: ((point.y as number) / 100) * size.value!.height,
});

/** Marcadores en píxeles de la imagen. */
const markerPoints = computed(() =>
    size.value ? placed.value.map(({ point }) => toPixels(point)) : [],
);

const drawnPath = computed(() => parsePath(props.path));

/** Hay camino dibujado (al editar no se une los puntos). */
const usesPath = computed(() => props.editable || drawnPath.value.length > 1);

/** Temblor del trazo a mano que se corrige solo (fracción del ancho). */
const PATH_TOLERANCE = 0.011;

/** Radio máximo de las vueltas del camino (fracción del ancho). */
const CORNER_RADIUS = 0.035;

/** Puntos por los que pasa la línea, en píxeles de la imagen. */
const linePoints = computed(() => {
    if (!size.value) {
        return [];
    }

    return usesPath.value
        ? simplifyLine(
              [...drawnPath.value, ...stroke.value].map(toPixels),
              size.value.width * PATH_TOLERANCE,
          )
        : markerPoints.value;
});

/** Tramos rectos con las vueltas redondeadas. */
const roundedPath = (line: { x: number; y: number }[], radius: number) => {
    let path = `M${line[0].x},${line[0].y}`;

    for (let i = 1; i < line.length - 1; i++) {
        const corner = line[i];
        const toward = (other: { x: number; y: number }) => {
            const length = Math.hypot(other.x - corner.x, other.y - corner.y);
            const scale = length ? Math.min(radius, length / 2) / length : 0;

            return `${corner.x + (other.x - corner.x) * scale},${corner.y + (other.y - corner.y) * scale}`;
        };

        path += ` L${toward(line[i - 1])} Q${corner.x},${corner.y} ${toward(line[i + 1])}`;
    }

    const last = line[line.length - 1];

    return `${path} L${last.x},${last.y}`;
};

/** Camino redondeado, o curva suave (Catmull-Rom) por los puntos. */
const linePath = computed(() => {
    const all = linePoints.value;

    if (!all.length || (all.length === 1 && !props.drawing)) {
        return '';
    }

    // Un solo clic: se ve como un punto de inicio.
    if (all.length === 1) {
        return `M${all[0].x},${all[0].y} l0.01,0`;
    }

    if (usesPath.value) {
        return roundedPath(all, size.value!.width * CORNER_RADIUS);
    }

    let path = `M${all[0].x},${all[0].y}`;

    for (let i = 0; i < all.length - 1; i++) {
        const from = all[i];
        const to = all[i + 1];
        const before = all[i - 1] ?? from;
        const after = all[i + 2] ?? to;

        path +=
            ` C${from.x + (to.x - before.x) / 6},${from.y + (to.y - before.y) / 6}` +
            ` ${to.x - (after.x - from.x) / 6},${to.y - (after.y - from.y) / 6}` +
            ` ${to.x},${to.y}`;
    }

    return path;
});

/** Cada marcador aparece cuando la línea llega a él. */
const pinDelays = computed(() => {
    if (!props.connect || !size.value || linePoints.value.length < 2) {
        return [];
    }

    const line = linePoints.value;
    const step = size.value.width * 0.01;
    const samples = [{ ...line[0], at: 0 }];

    for (let i = 1; i < line.length; i++) {
        const from = line[i - 1];
        const length = Math.hypot(line[i].x - from.x, line[i].y - from.y);
        const parts = Math.max(1, Math.ceil(length / step));
        const start = samples[samples.length - 1].at;

        for (let part = 1; part <= parts; part++) {
            samples.push({
                x: from.x + ((line[i].x - from.x) * part) / parts,
                y: from.y + ((line[i].y - from.y) * part) / parts,
                at: start + (length * part) / parts,
            });
        }
    }

    const total = samples[samples.length - 1].at || 1;
    let reached = 0;

    return markerPoints.value.map((marker, order) => {
        const away = samples.map((sample) =>
            Math.hypot(sample.x - marker.x, sample.y - marker.y),
        );
        const limit = Math.min(...away.slice(reached)) + step * 2;
        const isGoal = placed.value[order].point.type === 'meta';

        // Si el camino pasa dos veces por el mismo lugar, cuenta la
        // primera; la meta, la última.
        reached = isGoal
            ? away.findLastIndex((value) => value <= limit)
            : away.findIndex((value, i) => i >= reached && value <= limit);

        return (samples[reached].at / total) * DRAW_SECONDS;
    });
});

let observer: IntersectionObserver | null = null;

onMounted(() => {
    if (!props.connect) {
        if (imageEl.value?.complete) {
            onImageReady();
        }

        return;
    }

    if (!('IntersectionObserver' in window)) {
        inView.value = true;

        if (imageEl.value?.complete) {
            onImageReady();
        }

        return;
    }

    observer = new IntersectionObserver(
        (entries) => {
            if (
                entries.some(
                    (entry) =>
                        entry.isIntersecting &&
                        entry.intersectionRatio >= 0.35,
                )
            ) {
                inView.value = true;
                observer?.disconnect();
            }
        },
        { threshold: 0.35 },
    );

    // Sin imagen el alto es 0 y el observador no vuelve a avisar al
    // cargar: se observa hasta que está lista.
    watch(
        loaded,
        (ready) => {
            if (ready) {
                observer?.observe(surface.value!);
            }
        },
        { immediate: true, flush: 'post' },
    );

    if (imageEl.value?.complete) {
        onImageReady();
    }
});

onBeforeUnmount(() => observer?.disconnect());

/*
|--------------------------------------------------------------------------
| Arrastre (solo editable)
|--------------------------------------------------------------------------
*/

const dragging = ref<number | null>(null);
let startX = 0;
let startY = 0;
let moved = false;

const onMarkerPointerDown = (event: PointerEvent, index: number) => {
    if (!props.editable) {
        return;
    }

    event.preventDefault();
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
    dragging.value = index;
    startX = event.clientX;
    startY = event.clientY;
    moved = false;
};

const onMarkerPointerMove = (event: PointerEvent, index: number) => {
    if (dragging.value !== index) {
        return;
    }

    if (!moved && Math.hypot(event.clientX - startX, event.clientY - startY) < 4) {
        return;
    }

    moved = true;
    const { x, y } = toPercent(event);
    emit('move', index, x, y);
};

const onMarkerPointerUp = (index: number) => {
    if (dragging.value === index && !moved) {
        emit('select', index);
    }

    dragging.value = null;
};

const onMarkerClick = (event: MouseEvent, index: number) => {
    // En modo editable la selección se resuelve en pointerup.
    event.stopPropagation();

    if (!props.editable) {
        emit('select', props.active === index ? null : index);
    }
};

const onMarkerKeydown = (event: KeyboardEvent, index: number) => {
    if (!props.editable) {
        return;
    }

    const step = event.shiftKey ? 2 : 0.5;
    const deltas: Record<string, [number, number]> = {
        ArrowLeft: [-step, 0],
        ArrowRight: [step, 0],
        ArrowUp: [0, -step],
        ArrowDown: [0, step],
    };
    const delta = deltas[event.key];
    const point = props.points[index];

    if (!delta || !isPlaced(point)) {
        return;
    }

    event.preventDefault();
    emit(
        'move',
        index,
        round(clamp((point.x as number) + delta[0])),
        round(clamp((point.y as number) + delta[1])),
    );
};

const kmLabel = (km: CanvasPoint['km']) =>
    km === '' || km === null || km === undefined ? null : `Km ${Number(km)}`;

/** Tooltip abajo si el punto está muy arriba en la imagen. */
const tooltipBelow = (point: CanvasPoint) => (point.y ?? 0) < 18;
</script>

<template>
    <div
        ref="surface"
        class="route-canvas"
        :class="{
            'is-editable': editable,
            'is-dragging': dragging !== null,
            'is-drawing': drawing,
            'is-connect': connect,
            'is-drawn': connect && isDrawn,
        }"
        :style="connect ? { '--draw-time': `${DRAW_SECONDS}s` } : undefined"
        @click="onSurfaceClick"
        @pointerdown="onStrokeStart"
        @pointermove="onStrokeMove"
        @pointerup="onStrokeEnd"
        @pointercancel="onStrokeEnd"
    >
        <img
            ref="imageEl"
            :src="image"
            :alt="alt"
            draggable="false"
            @load="onImageReady"
            @error="loaded = true"
        />

        <svg
            v-if="(connect || editable) && size && linePath"
            class="route-line"
            :viewBox="`0 0 ${size.width} ${size.height}`"
            aria-hidden="true"
        >
            <defs>
                <linearGradient
                    :id="gradientId"
                    gradientUnits="userSpaceOnUse"
                    x1="0"
                    y1="0"
                    :x2="size.width"
                    y2="0"
                >
                    <stop offset="0.08" stop-color="#52a9df" />
                    <stop offset="0.28" stop-color="#6477b6" />
                    <stop offset="0.48" stop-color="#652283" />
                    <stop offset="0.64" stop-color="#8d276f" />
                    <stop offset="0.78" stop-color="#b02758" />
                    <stop offset="0.92" stop-color="#e02132" />
                </linearGradient>
            </defs>

            <path
                :d="linePath"
                pathLength="1"
                stroke="#fff"
                :stroke-width="size.width * 0.024"
            />
            <path
                :d="linePath"
                pathLength="1"
                :stroke="`url(#${gradientId})`"
                :stroke-width="size.width * 0.017"
            />
        </svg>

        <button
            v-for="({ point, index }, order) in placed"
            :key="index"
            type="button"
            class="route-marker"
            :class="[
                `is-${point.type}`,
                { 'is-active': active === index },
            ]"
            :style="{
                left: `${point.x}%`,
                top: `${point.y}%`,
                '--pin-delay': `${pinDelays[order] ?? 0}s`,
            }"
            :aria-label="`${index + 1}. ${point.title}${kmLabel(point.km) ? `, ${kmLabel(point.km)}` : ''}`"
            :aria-pressed="active === index"
            @pointerdown="onMarkerPointerDown($event, index)"
            @pointermove="onMarkerPointerMove($event, index)"
            @pointerup="onMarkerPointerUp(index)"
            @pointercancel="dragging = null"
            @click="onMarkerClick($event, index)"
            @keydown="onMarkerKeydown($event, index)"
            @mouseenter="!editable && emit('select', index)"
            @focus="!editable && emit('select', index)"
        >
            <span class="route-marker-dot">
                <span
                    v-if="point.type === 'kilometro' && kmShort(point.km)"
                    class="route-marker-km"
                >
                    {{ kmShort(point.km) }}
                </span>
                <component
                    :is="ICONS[point.type] ?? MapPin"
                    v-else
                    :size="14"
                />
            </span>

            <span v-if="editable" class="route-marker-number">
                {{ index + 1 }}
            </span>

            <span
                v-if="active === index"
                class="route-marker-tip"
                :class="{
                    'is-below': tooltipBelow(point),
                    'is-left': (point.x ?? 50) < 18,
                    'is-right': (point.x ?? 50) > 82,
                }"
            >
                <small v-if="kmLabel(point.km)">{{ kmLabel(point.km) }}</small>
                <strong>{{ point.title }}</strong>
                <span v-if="point.description">{{ point.description }}</span>
            </span>
        </button>
    </div>
</template>

<style scoped>
.route-canvas {
    position: relative;
    width: 100%;
    line-height: 0;
    user-select: none;
    -webkit-user-select: none;
}

.route-canvas img {
    display: block;
    width: 100%;
    height: auto;
    pointer-events: none;
}

.route-canvas.is-editable {
    cursor: crosshair;
}

.route-canvas.is-dragging {
    cursor: grabbing;
}

/* Línea animada que une los puntos */
.route-line {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
}

.is-drawing {
    touch-action: none;
}

.is-drawing .route-marker {
    pointer-events: none;
}

/* Al editar se ve el mapa debajo de la línea */
.is-editable .route-line {
    opacity: 0.8;
}

.is-editable .route-line path {
    stroke-dasharray: none;
}

.route-line path {
    fill: none;
    stroke-linecap: round;
    stroke-linejoin: round;
    stroke-dasharray: 1 2;
    stroke-dashoffset: 1;
}

.is-drawn .route-line path {
    animation: route-line-draw var(--draw-time) linear forwards;
}

.is-connect:not(.is-drawn) .route-line {
    visibility: hidden;
}

.is-connect:not(.is-drawn) .route-marker-dot {
    transform: scale(0);
}

.is-connect.is-drawn .route-marker-dot {
    animation: route-pin-pop 0.4s ease-out var(--pin-delay) backwards;
}

@keyframes route-line-draw {
    to {
        stroke-dashoffset: 0;
    }
}

@keyframes route-pin-pop {
    from {
        transform: scale(0);
    }

    65% {
        transform: scale(1.25);
    }
}

/* Marcador */
.route-marker {
    position: absolute;
    z-index: 1;
    padding: 0;
    border: 0;
    background: transparent;
    line-height: 1;
    cursor: pointer;
    transform: translate(-50%, -50%);
    touch-action: none;
}

.route-marker.is-active {
    z-index: 3;
}

.is-editable .route-marker {
    cursor: grab;
}

.route-marker-dot {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    border: 2.5px solid #fff;
    border-radius: 50%;
    background: var(--point-color);
    box-shadow: 0 4px 12px rgba(7, 35, 65, 0.35);
    color: #fff;
    transition: transform 0.18s ease;
}

.route-marker:hover .route-marker-dot,
.route-marker.is-active .route-marker-dot {
    transform: scale(1.18);
}

.route-marker.is-active .route-marker-dot::after {
    content: '';
    position: absolute;
    inset: -7px;
    border-radius: 50%;
    border: 2px solid var(--point-color);
    animation: route-marker-pulse 1.6s ease-out infinite;
}

.route-marker:focus-visible {
    outline: none;
}

.route-marker:focus-visible .route-marker-dot {
    outline: 3px solid #fff;
    outline-offset: 2px;
}

@keyframes route-marker-pulse {
    from {
        opacity: 0.9;
        transform: scale(0.85);
    }

    to {
        opacity: 0;
        transform: scale(1.5);
    }
}

.route-marker-km {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: -0.03em;
}

.route-marker-number {
    position: absolute;
    top: -8px;
    right: -9px;
    min-width: 17px;
    height: 17px;
    padding: 0 4px;
    border-radius: 999px;
    background: #172b4d;
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    line-height: 17px;
    text-align: center;
}

/* Tooltip */
.route-marker-tip {
    position: absolute;
    bottom: calc(100% + 10px);
    left: 50%;
    display: flex;
    flex-direction: column;
    gap: 2px;
    width: max-content;
    max-width: 220px;
    padding: 9px 12px;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 12px 28px rgba(7, 35, 65, 0.25);
    color: #172b4d;
    font-size: 12px;
    line-height: 1.35;
    text-align: left;
    transform: translateX(-50%);
    pointer-events: none;
}

.route-marker-tip.is-left {
    left: -6px;
    transform: none;
}

.route-marker-tip.is-right {
    right: -6px;
    left: auto;
    transform: none;
}

.route-marker-tip.is-below {
    top: calc(100% + 10px);
    bottom: auto;
}

.route-marker-tip small {
    color: var(--point-color);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.route-marker-tip strong {
    font-size: 13px;
    font-weight: 800;
}

.route-marker-tip span {
    color: #64748b;
}

/* Colores por tipo */
.is-salida {
    --point-color: #1769a8;
}

.is-kilometro {
    --point-color: #d11f2f;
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

@media (max-width: 520px) {
    .route-marker-dot {
        width: 26px;
        height: 26px;
    }

    .route-marker-tip {
        max-width: 170px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .is-drawn .route-line path {
        stroke-dashoffset: 0;
        animation: none;
    }

    .is-connect.is-drawn .route-marker-dot {
        animation: none;
    }

    .route-marker.is-active .route-marker-dot::after {
        animation: none;
    }
}
</style>
