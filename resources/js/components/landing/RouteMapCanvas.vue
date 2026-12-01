<script setup lang="ts">
/**
 * Imagen del mapa con los puntos del recorrido encima.
 *
 * - Modo público: los puntos se pueden tocar/hover y muestran su info.
 * - Modo editable (admin): clic en la imagen para ubicar el punto
 *   seleccionado, arrastrar marcadores para moverlos y flechas del
 *   teclado para ajustarlos.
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
import { computed, ref } from 'vue';

import type { RoutePointType } from '@/lib/routeDetail';
import { isPlaced } from '@/lib/routeDetail';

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
    }>(),
    {
        alt: 'Mapa del recorrido',
        editable: false,
        active: null,
    },
);

const emit = defineEmits<{
    /** Clic en una zona vacía de la imagen (solo editable). */
    place: [x: number, y: number];
    /** Un marcador se movió (arrastre o teclado; solo editable). */
    move: [index: number, x: number, y: number];
    select: [index: number | null];
}>();

const ICONS: Record<RoutePointType, Component> = {
    salida: Flag,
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

    const { x, y } = toPercent(event);
    emit('place', x, y);
};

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
        :class="{ 'is-editable': editable, 'is-dragging': dragging !== null }"
        @click="onSurfaceClick"
    >
        <img :src="image" :alt="alt" draggable="false" />

        <button
            v-for="{ point, index } in placed"
            :key="index"
            type="button"
            class="route-marker"
            :class="[
                `is-${point.type}`,
                { 'is-active': active === index },
            ]"
            :style="{ left: `${point.x}%`, top: `${point.y}%` }"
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
                <component :is="ICONS[point.type] ?? MapPin" :size="14" />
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
    .route-marker.is-active .route-marker-dot::after {
        animation: none;
    }
}
</style>
