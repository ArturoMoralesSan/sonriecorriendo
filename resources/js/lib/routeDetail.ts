/**
 * "Detalle de la ruta": tipos y utilidades compartidas entre el
 * formulario del admin (RouteDetailEditor) y la vista pública (RouteDetail).
 */

export type RoutePointType =
    | 'salida'
    | 'hidratacion'
    | 'retorno'
    | 'meta'
    | 'otro';

export interface RoutePoint {
    km: number | null;
    type: RoutePointType;
    title: string;
    description: string | null;
    /** Posición sobre la imagen del mapa, en % (0-100). */
    x?: number | null;
    y?: number | null;
}

export interface RouteDistance {
    label: string;
    points: RoutePoint[];
}

/** Campos de detalle tal como llegan del servidor. */
export interface RouteDetailFields {
    location?: string | null;
    activation_time?: string | null;
    start_time?: string | null;
    map_image?: string | null;
    map_embed_url?: string | null;
    maps_url?: string | null;
    distances?: RouteDistance[] | null;
}

export const POINT_TYPES: { value: RoutePointType; label: string }[] = [
    { value: 'salida', label: 'Salida' },
    { value: 'hidratacion', label: 'Hidratación' },
    { value: 'retorno', label: 'Retorno' },
    { value: 'meta', label: 'Meta' },
    { value: 'otro', label: 'Otro punto' },
];

export const pointTypeLabel = (type: RoutePointType): string =>
    POINT_TYPES.find((item) => item.value === type)?.label ?? 'Punto';

/** "06:40:00" → "06:40" (para <input type="time">). */
export const toTimeInput = (value: string | null | undefined): string => {
    const match = String(value ?? '').match(/^(\d{1,2}):(\d{2})/);

    return match ? `${match[1].padStart(2, '0')}:${match[2]}` : '';
};

/** "06:40:00" → "6:40 a. m." */
export const formatTime = (value: string | null | undefined): string | null => {
    const match = String(value ?? '').match(/^(\d{1,2}):(\d{2})/);

    if (!match) {
        return null;
    }

    const hours = Number(match[1]);
    const suffix = hours < 12 ? 'a. m.' : 'p. m.';
    const hours12 = hours % 12 === 0 ? 12 : hours % 12;

    return `${hours12}:${match[2]} ${suffix}`;
};

/** [2.5, 4, 7.5] → "2.5, 4 y 7.5" */
export const joinKm = (values: number[]): string => {
    const list = values.map((value) => String(value));

    if (list.length <= 1) {
        return list.join('');
    }

    return `${list.slice(0, -1).join(', ')} y ${list[list.length - 1]}`;
};

/*
|--------------------------------------------------------------------------
| Formulario (admin)
|--------------------------------------------------------------------------
*/

export interface RouteDetailForm {
    location: string;
    activation_time: string;
    start_time: string;
    maps_url: string;
    map_embed_url: string;
    /** Ruta guardada en storage (para la vista previa). */
    current_map_image: string | null;
    map_image: File | null;
    remove_map_image: boolean;
    distances: {
        label: string;
        points: {
            km: number | '' | null;
            type: RoutePointType;
            title: string;
            description: string;
            x: number | null;
            y: number | null;
        }[];
    }[];
}

export const makeDetailForm = (
    route?: RouteDetailFields | null,
): RouteDetailForm => ({
    location: route?.location ?? '',
    activation_time: toTimeInput(route?.activation_time),
    start_time: toTimeInput(route?.start_time),
    maps_url: route?.maps_url ?? '',
    map_embed_url: route?.map_embed_url ?? '',
    current_map_image: route?.map_image ?? null,
    map_image: null,
    remove_map_image: false,
    distances: (route?.distances ?? []).map((distance) => ({
        label: distance.label,
        points: (distance.points ?? []).map((point) => ({
            km: point.km ?? '',
            type: point.type,
            title: point.title,
            description: point.description ?? '',
            x: point.x ?? null,
            y: point.y ?? null,
        })),
    })),
});

/** Datos a enviar junto con el formulario de la ruta (FormData). */
export const detailPayload = (detail: RouteDetailForm) => ({
    location: detail.location,
    activation_time: detail.activation_time,
    start_time: detail.start_time,
    maps_url: detail.maps_url,
    map_embed_url: detail.map_embed_url,
    map_image: detail.map_image,
    remove_map_image: detail.remove_map_image,
    distances: detail.distances.map((distance) => ({
        label: distance.label,
        points: distance.points.map((point) => ({
            km: point.km === null ? '' : point.km,
            type: point.type,
            title: point.title,
            description: point.description,
            x: point.x === null ? '' : point.x,
            y: point.y === null ? '' : point.y,
        })),
    })),
});

/** El punto tiene posición sobre la imagen del mapa. */
export const isPlaced = (point: { x?: number | null; y?: number | null }): boolean =>
    typeof point.x === 'number' && typeof point.y === 'number';
