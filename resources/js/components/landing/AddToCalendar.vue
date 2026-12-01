<script setup lang="ts">
/**
 * Botón "Agregar al calendario" para que el participante guarde la
 * carrera en Google Calendar, Outlook o Apple Calendar (.ics).
 *
 * La fecha/hora se interpreta en horario del centro de México (UTC-6),
 * igual que RaceCountdown. El .ics lo genera el servidor
 * (RaceCalendarController) para que iOS lo abra directo en Calendario.
 */
import { CalendarPlus, ChevronDown, Download } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{
    slug: string;
    name: string;
    eventDate: string | null | undefined;
    startTime?: string | null;
    endTime?: string | null;
    location?: string | null;
    address?: string | null;
    city?: string | null;
    state?: string | null;
    status?: string | null;
}>();

const EVENT_UTC_OFFSET = '-06:00';
const DEFAULT_DURATION_MS = 4 * 60 * 60 * 1000;

const normalizeTime = (value: string | null | undefined): string | null => {
    const match = String(value ?? '').match(/^(\d{1,2}):(\d{2})/);

    return match ? `${match[1].padStart(2, '0')}:${match[2]}:00` : null;
};

const datePart = computed(() => {
    const match = String(props.eventDate ?? '').match(/^\d{4}-\d{2}-\d{2}/);

    return match ? match[0] : null;
});

const toDate = (time: string): Date | null => {
    if (!datePart.value) {
        return null;
    }

    const date = new Date(`${datePart.value}T${time}${EVENT_UTC_OFFSET}`);

    return Number.isNaN(date.getTime()) ? null : date;
};

/** Rango del evento; `allDay` cuando no hay hora de salida. */
const range = computed(() => {
    const start = normalizeTime(props.startTime);

    if (!start) {
        const day = toDate('12:00:00');

        return day ? { allDay: true as const, start: day, end: day } : null;
    }

    const startAt = toDate(start);

    if (!startAt) {
        return null;
    }

    const end = normalizeTime(props.endTime);
    let endAt = end ? toDate(end) : null;

    if (!endAt || endAt <= startAt) {
        endAt = new Date(startAt.getTime() + DEFAULT_DURATION_MS);
    }

    return { allDay: false as const, start: startAt, end: endAt };
});

/* Solo tiene sentido mientras la carrera no haya pasado. */
const isUpcoming = computed(() => {
    if (!range.value || props.status === 'finished') {
        return false;
    }

    const endOfDay = toDate('23:59:59');

    return (endOfDay ?? range.value.end).getTime() > Date.now();
});

const fullLocation = computed(() =>
    [props.location, props.address, props.city, props.state]
        .map((part) => String(part ?? '').trim())
        .filter((part, index, all) => part && all.indexOf(part) === index)
        .join(', '),
);

const pageUrl = computed(() =>
    typeof window !== 'undefined'
        ? `${window.location.origin}/carreras/${props.slug}`
        : `/carreras/${props.slug}`,
);

const details = computed(() => `Más información: ${pageUrl.value}`);

const utcStamp = (date: Date): string =>
    date.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');

const compactDate = (iso: string): string => iso.replace(/-/g, '');

const nextDay = (iso: string): string => {
    const date = new Date(`${iso}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + 1);

    return date.toISOString().slice(0, 10);
};

const googleUrl = computed(() => {
    if (!range.value || !datePart.value) {
        return '#';
    }

    const dates = range.value.allDay
        ? `${compactDate(datePart.value)}/${compactDate(nextDay(datePart.value))}`
        : `${utcStamp(range.value.start)}/${utcStamp(range.value.end)}`;

    const params = new URLSearchParams({
        action: 'TEMPLATE',
        text: props.name,
        dates,
        details: details.value,
        location: fullLocation.value,
        ctz: 'America/Mexico_City',
    });

    return `https://calendar.google.com/calendar/render?${params.toString()}`;
});

const outlookUrl = computed(() => {
    if (!range.value || !datePart.value) {
        return '#';
    }

    const params = new URLSearchParams({
        path: '/calendar/action/compose',
        rru: 'addevent',
        subject: props.name,
        body: details.value,
        location: fullLocation.value,
    });

    if (range.value.allDay) {
        params.set('startdt', datePart.value);
        params.set('enddt', nextDay(datePart.value));
        params.set('allday', 'true');
    } else {
        params.set('startdt', range.value.start.toISOString());
        params.set('enddt', range.value.end.toISOString());
    }

    return `https://outlook.live.com/calendar/0/deeplink/compose?${params.toString()}`;
});

const icsUrl = computed(() => `/carreras/${props.slug}/calendario.ics`);

/*
|--------------------------------------------------------------------------
| Menú
|--------------------------------------------------------------------------
*/

const open = ref(false);
const root = ref<HTMLElement | null>(null);

const close = () => {
    open.value = false;
};

const onDocumentClick = (event: MouseEvent) => {
    if (root.value && !root.value.contains(event.target as Node)) {
        close();
    }
};

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        close();
    }
};

onMounted(() => {
    document.addEventListener('click', onDocumentClick);
    document.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <div v-if="isUpcoming" ref="root" class="add-calendar">
        <button
            type="button"
            class="add-calendar-trigger"
            :aria-expanded="open"
            aria-haspopup="menu"
            @click="open = !open"
        >
            <CalendarPlus :size="18" />
            Agregar a mi calendario
            <ChevronDown
                :size="16"
                class="add-calendar-chevron"
                :class="{ 'is-open': open }"
            />
        </button>

        <Transition name="add-calendar-menu">
            <div v-if="open" class="add-calendar-menu" role="menu">
                <a
                    :href="googleUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    role="menuitem"
                    @click="close"
                >
                    <span class="add-calendar-dot is-google"></span>
                    Google Calendar
                </a>

                <a
                    :href="outlookUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    role="menuitem"
                    @click="close"
                >
                    <span class="add-calendar-dot is-outlook"></span>
                    Outlook
                </a>

                <a :href="icsUrl" role="menuitem" @click="close">
                    <Download :size="15" />
                    Apple / iPhone (.ics)
                </a>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.add-calendar {
    position: relative;
    z-index: 5;

    display: flex;
    justify-content: center;

    margin: -12px 0 8px;
}

.add-calendar-trigger {
    display: inline-flex;
    align-items: center;
    gap: 9px;

    padding: 12px 20px;

    border: 0;
    border-radius: 999px;

    background: #fff;

    box-shadow: 0 10px 24px rgba(7, 35, 65, 0.2);

    color: #1769a8;

    font: inherit;
    font-size: 14px;
    font-weight: 800;

    cursor: pointer;

    transition:
        transform 0.2s ease,
        box-shadow 0.2s ease;
}

.add-calendar-trigger:hover {
    transform: translateY(-1px);

    box-shadow: 0 14px 30px rgba(7, 35, 65, 0.26);
}

.add-calendar-trigger:focus-visible {
    outline: 3px solid rgba(255, 255, 255, 0.7);
    outline-offset: 3px;
}

.add-calendar-chevron {
    transition: transform 0.2s ease;
}

.add-calendar-chevron.is-open {
    transform: rotate(180deg);
}

.add-calendar-menu {
    position: absolute;
    top: calc(100% + 8px);
    left: 50%;

    display: flex;
    flex-direction: column;

    min-width: 230px;
    padding: 6px;

    border-radius: 14px;

    background: #fff;

    box-shadow: 0 18px 40px rgba(7, 35, 65, 0.25);

    transform: translateX(-50%);
}

.add-calendar-menu a {
    display: flex;
    align-items: center;
    gap: 10px;

    padding: 11px 14px;

    border-radius: 10px;

    color: #12395c;

    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
}

.add-calendar-menu a:hover,
.add-calendar-menu a:focus-visible {
    background: #eef6fc;

    outline: none;
}

.add-calendar-dot {
    width: 10px;
    height: 10px;

    border-radius: 50%;
}

.add-calendar-dot.is-google {
    background: #34a853;
}

.add-calendar-dot.is-outlook {
    background: #0078d4;
}

.add-calendar-menu-enter-active,
.add-calendar-menu-leave-active {
    transition:
        opacity 0.15s ease,
        transform 0.15s ease;
}

.add-calendar-menu-enter-from,
.add-calendar-menu-leave-to {
    opacity: 0;

    transform: translate(-50%, -6px);
}
</style>
