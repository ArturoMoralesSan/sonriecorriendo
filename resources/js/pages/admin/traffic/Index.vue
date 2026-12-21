<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import type { ApexOptions } from 'apexcharts'
import {
    CalendarDays,
    Clock,
    Eye,
    MousePointerClick,
    TrendingDown,
    TrendingUp,
    Users,
} from 'lucide-vue-next'
import { computed, ref } from 'vue'
import VueApexCharts from 'vue3-apexcharts'

import admin from '@/routes/admin'

/* =========================================================
   TIPOS
========================================================= */

interface Summary {
    visits: number
    visitors: number
    views: number
    avgDuration: number
    pagesPerVisit: number
    bounceRate: number
    newVisitors: number
    growth: {
        visits: number
        visitors: number
        views: number
        avgDuration: number
    }
}

interface TimelinePoint {
    label: string
    visits: number
    visitors: number
    views: number
}

interface NamedTotal {
    name: string
    total: number
}

interface TopPage {
    path: string
    label: string
    views: number
    visitors: number
    avgDuration: number
}

interface Campaign {
    name: string
    source: string
    total: number
}

interface RecentVisit {
    id: number
    date: string
    visitor: string
    isCustomer: boolean
    isReturning: boolean
    source: string
    campaign: string | null
    country: string
    region: string | null
    device: string
    browser: string
    os: string
    duration: number
    pages: string[]
}

type Group = 'day' | 'week' | 'month'

const props = defineProps<{
    summary: Summary
    timeline: TimelinePoint[]
    schedule: {
        heatmap: { name: string; data: { x: string; y: number }[] }[]
        hours: number[]
        weekdays: number[]
    }
    sourceTypes: NamedTotal[]
    sources: NamedTotal[]
    countries: (NamedTotal & { code: string | null })[]
    regions: NamedTotal[]
    devices: NamedTotal[]
    browsers: NamedTotal[]
    systems: NamedTotal[]
    sections: NamedTotal[]
    topPages: TopPage[]
    campaigns: Campaign[]
    recentVisits: RecentVisit[]
    filters: {
        startDate: string
        endDate: string
        group: Group
        label: string
    }
}>()

/* =========================================================
   FILTROS
========================================================= */

const startDate = ref(props.filters.startDate)
const endDate = ref(props.filters.endDate)
const group = ref<Group>(props.filters.group)
const loading = ref(false)

const load = () => {
    loading.value = true

    router.get(
        admin.traffic.index().url,
        {
            start_date: startDate.value,
            end_date: endDate.value,
            group: group.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => {
                loading.value = false
            },
        },
    )
}

const toInputDate = (date: Date) => {
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const day = String(date.getDate()).padStart(2, '0')

    return `${date.getFullYear()}-${month}-${day}`
}

const presets: { label: string; key: string }[] = [
    { label: 'Hoy', key: 'today' },
    { label: '7 días', key: '7' },
    { label: '30 días', key: '30' },
    { label: 'Este mes', key: 'month' },
    { label: '12 meses', key: 'year' },
]

const applyPreset = (key: string) => {
    const today = new Date()
    let start = new Date(today)

    switch (key) {
        case 'today':
            group.value = 'day'
            break
        case '7':
            start.setDate(today.getDate() - 6)
            group.value = 'day'
            break
        case '30':
            start.setDate(today.getDate() - 29)
            group.value = 'day'
            break
        case 'month':
            start = new Date(today.getFullYear(), today.getMonth(), 1)
            group.value = 'day'
            break
        case 'year':
            start = new Date(today.getFullYear(), today.getMonth() - 11, 1)
            group.value = 'month'
            break
    }

    startDate.value = toInputDate(start)
    endDate.value = toInputDate(today)
    load()
}

const setGroup = (value: Group) => {
    group.value = value
    load()
}

/* =========================================================
   FORMATOS
========================================================= */

const number = (value: number) => value.toLocaleString('es-MX')

const formatDuration = (seconds: number) => {
    if (seconds < 60) {
        return `${seconds} s`
    }

    const minutes = Math.floor(seconds / 60)
    const rest = seconds % 60

    if (minutes < 60) {
        return rest ? `${minutes} min ${rest} s` : `${minutes} min`
    }

    return `${Math.floor(minutes / 60)} h ${minutes % 60} min`
}

const growthClass = (value: number) => (value >= 0 ? 'positive' : 'negative')
const formatPercentage = (value: number) => `${Math.abs(value).toFixed(1)}%`

const hasData = computed(() => props.summary.views > 0)

/* =========================================================
   GRÁFICAS
========================================================= */

const PALETTE = ['#249EDB', '#6753B7', '#D94C9A', '#18B89A', '#F2A93B', '#5B8DEF', '#94A3B8', '#0E7490', '#A3A3A3']

const baseChart = {
    toolbar: { show: false },
    zoom: { enabled: false },
    fontFamily: 'Inter, sans-serif',
}

const axisLabels = {
    style: { colors: '#94A3B8', fontSize: '11px' },
}

const timelineSeries = computed(() => [
    { name: 'Visitas', data: props.timeline.map((point) => point.visits) },
    { name: 'Visitantes únicos', data: props.timeline.map((point) => point.visitors) },
    { name: 'Páginas vistas', data: props.timeline.map((point) => point.views) },
])

const timelineOptions = computed<ApexOptions>(() => ({
    chart: { ...baseChart, type: 'area' },
    colors: ['#249EDB', '#18B89A', '#6753B7'],
    stroke: { curve: 'smooth', width: [3, 2, 2] },
    fill: {
        type: 'gradient',
        gradient: { shadeIntensity: 1, opacityFrom: 0.22, opacityTo: 0.02, stops: [0, 90, 100] },
    },
    dataLabels: { enabled: false },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '12px' },
    grid: { borderColor: '#EEF3F7', strokeDashArray: 4 },
    xaxis: {
        categories: props.timeline.map((point) => point.label),
        labels: { ...axisLabels, rotate: -45, hideOverlappingLabels: true },
        axisBorder: { show: false },
        axisTicks: { show: false },
        tickAmount: Math.min(props.timeline.length, 15),
    },
    yaxis: { labels: { ...axisLabels, formatter: (value: number) => Math.round(value).toString() } },
}))

const donutOptions = (labels: string[], colors = PALETTE): ApexOptions => ({
    chart: { ...baseChart, type: 'donut' },
    labels,
    colors,
    legend: { position: 'bottom', fontSize: '12px' },
    dataLabels: { enabled: false },
    stroke: { width: 2 },
    plotOptions: {
        pie: {
            donut: {
                size: '68%',
                labels: {
                    show: true,
                    total: { show: true, label: 'Visitas', fontSize: '12px', color: '#64748B' },
                },
            },
        },
    },
})

const barOptions = (categories: string[], color: string, horizontal = true): ApexOptions => ({
    chart: { ...baseChart, type: 'bar' },
    colors: [color],
    plotOptions: {
        bar: { horizontal, borderRadius: 4, barHeight: '62%', columnWidth: '58%', distributed: false },
    },
    dataLabels: {
        enabled: horizontal,
        style: { fontSize: '11px', colors: ['#fff'] },
    },
    grid: { borderColor: '#EEF3F7', strokeDashArray: 4 },
    xaxis: {
        categories,
        labels: { ...axisLabels, formatter: (value: string) => String(value) },
        axisBorder: { show: false },
        axisTicks: { show: false },
    },
    yaxis: { labels: { ...axisLabels, maxWidth: 190 } },
    tooltip: { y: { formatter: (value: number) => `${number(value)} visitas` } },
})

const series = (items: NamedTotal[]) => [{ name: 'Visitas', data: items.map((item) => item.total) }]
const labels = (items: NamedTotal[]) => items.map((item) => item.name)

const heatmapOptions = computed<ApexOptions>(() => ({
    chart: { ...baseChart, type: 'heatmap' },
    colors: ['#249EDB'],
    dataLabels: { enabled: false },
    stroke: { width: 2, colors: ['#fff'] },
    plotOptions: {
        heatmap: {
            radius: 3,
            enableShades: true,
            shadeIntensity: 0.9,
            colorScale: { ranges: [{ from: 0, to: 0, color: '#F1F5F9', name: 'Sin visitas' }] },
        },
    },
    legend: { show: false },
    xaxis: { labels: { ...axisLabels, rotate: -45 }, axisTicks: { show: false } },
    yaxis: { labels: axisLabels },
    tooltip: { y: { formatter: (value: number) => `${number(value)} visitas` } },
}))

const hoursOptions = computed<ApexOptions>(() =>
    barOptions(
        Array.from({ length: 24 }, (_, hour) => `${String(hour).padStart(2, '0')}h`),
        '#249EDB',
        false,
    ),
)

const weekdayOptions = computed<ApexOptions>(() =>
    barOptions(['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'], '#6753B7', false),
)

const bestHour = computed(() => {
    const max = Math.max(...props.schedule.hours)

    return max > 0 ? props.schedule.hours.indexOf(max) : null
})

const bestDay = computed(() => {
    const names = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo']
    const max = Math.max(...props.schedule.weekdays)

    return max > 0 ? names[props.schedule.weekdays.indexOf(max)] : null
})

const maxPageViews = computed(() => Math.max(1, ...props.topPages.map((page) => page.views)))

const chartHeight = (items: unknown[], min = 220) => Math.max(min, items.length * 34 + 40)
</script>

<template>
    <Head title="Tráfico del sitio" />

    <div class="dashboard-page traffic-page">
        <!-- =================================================
             HEADER
        ================================================== -->

        <header class="dashboard-header">
            <div>
                <p class="dashboard-eyebrow">Panel administrativo</p>

                <h1 class="dashboard-title">Tráfico del sitio</h1>

                <p class="dashboard-subtitle">
                    Quién visita Sonríe Corriendo, de dónde, cómo llega y qué páginas ve.
                </p>
            </div>

            <div class="dashboard-header-actions traffic-filters">
                <label class="dashboard-date">
                    <CalendarDays :size="17" />
                    <span>Desde</span>
                    <input v-model="startDate" type="date" aria-label="Fecha inicial" />
                </label>

                <label class="dashboard-date">
                    <CalendarDays :size="17" />
                    <span>Hasta</span>
                    <input v-model="endDate" type="date" aria-label="Fecha final" />
                </label>

                <button type="button" class="card-filter" :disabled="loading" @click="load">
                    {{ loading ? 'Buscando...' : 'Aplicar' }}
                </button>
            </div>
        </header>

        <div class="traffic-toolbar">
            <div class="traffic-chips">
                <button
                    v-for="preset in presets"
                    :key="preset.key"
                    type="button"
                    class="traffic-chip"
                    :disabled="loading"
                    @click="applyPreset(preset.key)"
                >
                    {{ preset.label }}
                </button>
            </div>

            <span class="traffic-period">
                Mostrando <strong>{{ filters.label }}</strong>
            </span>
        </div>

        <!-- =================================================
             STATS
        ================================================== -->

        <section class="stats-grid">
            <article class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon stat-icon-blue"><MousePointerClick :size="21" /></div>
                    <span class="stat-growth" :class="growthClass(summary.growth.visits)">
                        <TrendingUp v-if="summary.growth.visits >= 0" :size="14" />
                        <TrendingDown v-else :size="14" />
                        {{ formatPercentage(summary.growth.visits) }}
                    </span>
                </div>
                <div class="stat-content">
                    <span class="stat-label">Visitas</span>
                    <strong class="stat-value">{{ number(summary.visits) }}</strong>
                    <span class="stat-description">{{ summary.bounceRate }}% vio solo una página</span>
                </div>
            </article>

            <article class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon stat-icon-green"><Users :size="21" /></div>
                    <span class="stat-growth" :class="growthClass(summary.growth.visitors)">
                        <TrendingUp v-if="summary.growth.visitors >= 0" :size="14" />
                        <TrendingDown v-else :size="14" />
                        {{ formatPercentage(summary.growth.visitors) }}
                    </span>
                </div>
                <div class="stat-content">
                    <span class="stat-label">Visitantes únicos</span>
                    <strong class="stat-value">{{ number(summary.visitors) }}</strong>
                    <span class="stat-description">
                        {{ number(summary.newVisitors) }} nuevos ·
                        {{ number(Math.max(0, summary.visitors - summary.newVisitors)) }} regresaron
                    </span>
                </div>
            </article>

            <article class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon stat-icon-purple"><Eye :size="21" /></div>
                    <span class="stat-growth" :class="growthClass(summary.growth.views)">
                        <TrendingUp v-if="summary.growth.views >= 0" :size="14" />
                        <TrendingDown v-else :size="14" />
                        {{ formatPercentage(summary.growth.views) }}
                    </span>
                </div>
                <div class="stat-content">
                    <span class="stat-label">Páginas vistas</span>
                    <strong class="stat-value">{{ number(summary.views) }}</strong>
                    <span class="stat-description">{{ summary.pagesPerVisit }} páginas por visita</span>
                </div>
            </article>

            <article class="stat-card">
                <div class="stat-card-top">
                    <div class="stat-icon stat-icon-pink"><Clock :size="21" /></div>
                    <span class="stat-growth" :class="growthClass(summary.growth.avgDuration)">
                        <TrendingUp v-if="summary.growth.avgDuration >= 0" :size="14" />
                        <TrendingDown v-else :size="14" />
                        {{ formatPercentage(summary.growth.avgDuration) }}
                    </span>
                </div>
                <div class="stat-content">
                    <span class="stat-label">Tiempo promedio</span>
                    <strong class="stat-value">{{ formatDuration(summary.avgDuration) }}</strong>
                    <span class="stat-description">por visita</span>
                </div>
            </article>
        </section>

        <div v-if="!hasData" class="dashboard-card traffic-empty">
            <h2 class="dashboard-card-title">Aún no hay visitas en este periodo</h2>
            <p class="dashboard-card-subtitle">
                El contador empieza a registrar en cuanto alguien abre una página pública del sitio.
                Las visitas del personal del panel no se cuentan.
            </p>
        </div>

        <template v-else>
            <!-- =================================================
                 EVOLUCIÓN + CÓMO LLEGAN
            ================================================== -->

            <section class="dashboard-grid dashboard-grid-main">
                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Visitas en el tiempo</h2>
                            <p class="dashboard-card-subtitle">Visitas, visitantes únicos y páginas vistas</p>
                        </div>

                        <div class="traffic-segmented">
                            <button
                                v-for="option in ([['day', 'Día'], ['week', 'Semana'], ['month', 'Mes']] as const)"
                                :key="option[0]"
                                type="button"
                                :class="{ active: group === option[0] }"
                                :disabled="loading"
                                @click="setGroup(option[0])"
                            >
                                {{ option[1] }}
                            </button>
                        </div>
                    </div>

                    <div class="traffic-chart">
                        <VueApexCharts type="area" height="320" :options="timelineOptions" :series="timelineSeries" />
                    </div>
                </article>

                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">¿Cómo llegan?</h2>
                            <p class="dashboard-card-subtitle">Tipo de origen de cada visita</p>
                        </div>
                    </div>

                    <div class="traffic-chart">
                        <VueApexCharts
                            type="donut"
                            height="320"
                            :options="donutOptions(labels(sourceTypes))"
                            :series="sourceTypes.map((item) => item.total)"
                        />
                    </div>
                </article>
            </section>

            <!-- =================================================
                 DE DÓNDE
            ================================================== -->

            <section class="dashboard-grid traffic-grid-3">
                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Sitios y redes de origen</h2>
                            <p class="dashboard-card-subtitle">Google, Facebook, Instagram, WhatsApp…</p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts
                            type="bar"
                            :height="chartHeight(sources)"
                            :options="barOptions(labels(sources), '#249EDB')"
                            :series="series(sources)"
                        />
                    </div>
                </article>

                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Países</h2>
                            <p class="dashboard-card-subtitle">Según la zona horaria del dispositivo</p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts
                            type="bar"
                            :height="chartHeight(countries)"
                            :options="barOptions(labels(countries), '#18B89A')"
                            :series="series(countries)"
                        />
                    </div>
                </article>

                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Estados y regiones</h2>
                            <p class="dashboard-card-subtitle">Aproximado por zona horaria</p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts
                            v-if="regions.length"
                            type="bar"
                            :height="chartHeight(regions)"
                            :options="barOptions(labels(regions), '#6753B7')"
                            :series="series(regions)"
                        />
                        <p v-else class="dashboard-empty">Sin datos de ubicación.</p>
                    </div>
                </article>
            </section>

            <!-- =================================================
                 CUÁNDO
            ================================================== -->

            <section class="dashboard-grid dashboard-grid-main">
                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">¿Qué día y a qué hora entran?</h2>
                            <p class="dashboard-card-subtitle">
                                Más oscuro = más visitas
                                <template v-if="bestDay && bestHour !== null">
                                    · Lo más fuerte: los <strong>{{ bestDay }}</strong> y a las
                                    <strong>{{ String(bestHour).padStart(2, '0') }}:00 h</strong>
                                </template>
                            </p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts type="heatmap" height="300" :options="heatmapOptions" :series="schedule.heatmap" />
                    </div>
                </article>

                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Visitas por día de la semana</h2>
                            <p class="dashboard-card-subtitle">Total del periodo</p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts
                            type="bar"
                            height="300"
                            :options="weekdayOptions"
                            :series="[{ name: 'Visitas', data: schedule.weekdays }]"
                        />
                    </div>
                </article>
            </section>

            <section class="dashboard-grid">
                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Visitas por hora del día</h2>
                            <p class="dashboard-card-subtitle">Hora del centro de México</p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts
                            type="bar"
                            height="240"
                            :options="hoursOptions"
                            :series="[{ name: 'Visitas', data: schedule.hours }]"
                        />
                    </div>
                </article>
            </section>

            <!-- =================================================
                 CON QUÉ
            ================================================== -->

            <section class="dashboard-grid traffic-grid-3">
                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Dispositivo</h2>
                            <p class="dashboard-card-subtitle">Celular, computadora o tablet</p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts
                            type="donut"
                            height="280"
                            :options="donutOptions(labels(devices), ['#249EDB', '#6753B7', '#F2A93B', '#94A3B8'])"
                            :series="devices.map((item) => item.total)"
                        />
                    </div>
                </article>

                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Navegador</h2>
                            <p class="dashboard-card-subtitle">Incluye los navegadores internos de apps</p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts
                            type="donut"
                            height="280"
                            :options="donutOptions(labels(browsers))"
                            :series="browsers.map((item) => item.total)"
                        />
                    </div>
                </article>

                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Sistema operativo</h2>
                            <p class="dashboard-card-subtitle">Android, iOS, Windows…</p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts
                            type="donut"
                            height="280"
                            :options="donutOptions(labels(systems), ['#18B89A', '#172B4D', '#249EDB', '#6753B7', '#F2A93B', '#94A3B8', '#D94C9A'])"
                            :series="systems.map((item) => item.total)"
                        />
                    </div>
                </article>
            </section>

            <!-- =================================================
                 QUÉ VEN
            ================================================== -->

            <section class="dashboard-grid dashboard-grid-main">
                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Páginas más vistas</h2>
                            <p class="dashboard-card-subtitle">Con el tiempo promedio que pasan en cada una</p>
                        </div>
                    </div>

                    <div class="orders-table-wrapper">
                        <table class="orders-table">
                            <thead>
                                <tr>
                                    <th>Página</th>
                                    <th>Vistas</th>
                                    <th>Visitantes</th>
                                    <th>Tiempo prom.</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="page in topPages" :key="page.path">
                                    <td>
                                        <div class="traffic-page-cell">
                                            <strong>{{ page.label }}</strong>
                                            <span>{{ page.path }}</span>
                                            <div class="traffic-bar">
                                                <div :style="{ width: `${(page.views / maxPageViews) * 100}%` }" />
                                            </div>
                                        </div>
                                    </td>
                                    <td class="order-amount">{{ number(page.views) }}</td>
                                    <td>{{ number(page.visitors) }}</td>
                                    <td>{{ formatDuration(page.avgDuration) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Secciones</h2>
                            <p class="dashboard-card-subtitle">Páginas vistas por sección del sitio</p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts
                            type="bar"
                            :height="chartHeight(sections, 300)"
                            :options="{
                                ...barOptions(labels(sections), '#D94C9A'),
                                tooltip: { y: { formatter: (value: number) => `${number(value)} páginas vistas` } },
                            }"
                            :series="[{ name: 'Páginas vistas', data: sections.map((item) => item.total) }]"
                        />
                    </div>
                </article>
            </section>

            <!-- =================================================
                 CAMPAÑAS
            ================================================== -->

            <section v-if="campaigns.length" class="dashboard-grid">
                <article class="dashboard-card">
                    <div class="dashboard-card-header">
                        <div>
                            <h2 class="dashboard-card-title">Campañas (enlaces con utm_campaign)</h2>
                            <p class="dashboard-card-subtitle">Visitas que llegaron por un enlace de campaña</p>
                        </div>
                    </div>
                    <div class="traffic-chart">
                        <VueApexCharts
                            type="bar"
                            :height="chartHeight(campaigns, 160)"
                            :options="barOptions(campaigns.map((item) => `${item.name} (${item.source})`), '#F2A93B')"
                            :series="[{ name: 'Visitas', data: campaigns.map((item) => item.total) }]"
                        />
                    </div>
                </article>
            </section>

            <!-- =================================================
                 ÚLTIMAS VISITAS
            ================================================== -->

            <section class="dashboard-card orders-card">
                <div class="dashboard-card-header">
                    <div>
                        <h2 class="dashboard-card-title">Últimas visitas</h2>
                        <p class="dashboard-card-subtitle">Quién entró, de dónde, con qué y qué recorrió</p>
                    </div>
                </div>

                <div class="orders-table-wrapper">
                    <table class="orders-table">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Visitante</th>
                                <th>Llegó desde</th>
                                <th>Ubicación</th>
                                <th>Dispositivo</th>
                                <th>Recorrido</th>
                                <th>Tiempo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="visit in recentVisits" :key="visit.id">
                                <td class="order-date">{{ visit.date }}</td>
                                <td>
                                    <div class="customer-cell">
                                        <div class="customer-avatar">{{ visit.visitor.charAt(0) }}</div>
                                        <div>
                                            <strong>{{ visit.visitor }}</strong>
                                            <span>
                                                {{ visit.isCustomer ? 'Cliente registrado' : visit.isReturning ? 'Regresó' : 'Nuevo' }}
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <strong class="product-name">{{ visit.source }}</strong>
                                    <div v-if="visit.campaign" class="order-date">Campaña: {{ visit.campaign }}</div>
                                </td>
                                <td>
                                    <div class="product-name">{{ visit.region ?? '—' }}</div>
                                    <div class="order-date">{{ visit.country }}</div>
                                </td>
                                <td>
                                    <div class="product-name">{{ visit.device }}</div>
                                    <div class="order-date">{{ visit.browser }} · {{ visit.os }}</div>
                                </td>
                                <td>
                                    <div class="traffic-path">
                                        <span v-for="(page, index) in visit.pages.slice(0, 4)" :key="index">{{ page }}</span>
                                        <em v-if="visit.pages.length > 4">+{{ visit.pages.length - 4 }}</em>
                                    </div>
                                </td>
                                <td class="order-amount">{{ formatDuration(visit.duration) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>
    </div>
</template>

<style scoped>
.traffic-filters {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.traffic-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 18px;
}

.traffic-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.traffic-chip {
    padding: 6px 12px;
    border: 1px solid var(--sc-dashboard-border);
    border-radius: 999px;
    background: #fff;
    color: var(--sc-dashboard-text-secondary);
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.traffic-chip:hover {
    border-color: var(--sc-dashboard-blue);
    color: var(--sc-dashboard-blue);
}

.traffic-period {
    color: var(--sc-dashboard-text-secondary);
    font-size: 13px;
}

.traffic-period strong {
    color: var(--sc-dashboard-text);
}

.traffic-segmented {
    display: inline-flex;
    padding: 3px;
    border-radius: 9px;
    background: var(--sc-dashboard-background);
}

.traffic-segmented button {
    padding: 5px 11px;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: var(--sc-dashboard-text-secondary);
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}

.traffic-segmented button.active {
    background: #fff;
    color: var(--sc-dashboard-blue);
    box-shadow: 0 1px 3px rgba(27, 62, 90, 0.12);
}

.traffic-chart {
    padding: 8px 12px 12px;
}

.traffic-grid-3 {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.traffic-empty {
    padding: 22px;
}

.traffic-page-cell {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 220px;
}

.traffic-page-cell strong {
    color: var(--sc-dashboard-text);
    font-size: 12px;
}

.traffic-page-cell span {
    color: var(--sc-dashboard-muted);
    font-size: 10px;
}

.traffic-bar {
    height: 4px;
    margin-top: 4px;
    border-radius: 4px;
    background: var(--sc-dashboard-border-soft);
}

.traffic-bar div {
    height: 100%;
    border-radius: 4px;
    background: var(--sc-dashboard-blue);
}

.traffic-path {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    max-width: 340px;
    white-space: normal;
}

.traffic-path span {
    padding: 3px 7px;
    border-radius: 6px;
    background: var(--sc-dashboard-blue-light);
    color: var(--sc-dashboard-blue-dark);
    font-size: 10px;
    font-weight: 600;
}

.traffic-path em {
    color: var(--sc-dashboard-muted);
    font-size: 10px;
    font-style: normal;
}

@media (max-width: 1280px) {
    .traffic-grid-3 {
        grid-template-columns: 1fr;
    }
}
</style>
