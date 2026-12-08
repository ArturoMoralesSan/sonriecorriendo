<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    BadgePercent,
    CalendarDays,
    Camera,
    Check,
    ChevronLeft,
    ChevronRight,
    Clock3,
    ExternalLink,
    MapPin,
    Medal,
    Tag,
    Ticket,
    Trophy,
    Users,
    X,
} from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';

import AddToCalendar from '@/components/landing/AddToCalendar.vue';
import LandingFooter from '@/components/landing/LandingFooter.vue';
import LandingHeader from '@/components/landing/LandingHeader.vue';
import RaceCountdown from '@/components/landing/RaceCountdown.vue';
import RaceDiscountCheck from '@/components/landing/RaceDiscountCheck.vue';
import RaceKitShowcase from '@/components/landing/RaceKitShowcase.vue';
import { formatDiscountAmount } from '@/lib/discountAmount';
import { vReveal } from '@/lib/reveal';

const {
    race,
    hasDiscount = false,
    discountAmount = null,
} = defineProps<{
    race: any;
    hasDiscount?: boolean;
    discountAmount?: number | null;
}>();

const discountAmountLabel = computed(() =>
    formatDiscountAmount(discountAmount),
);

/*
 * "Qué incluye tu inscripción" (inclusiones de todas las distancias)
 * y "Kit de recuperación".
 */
const kitInclusions = computed(() =>
    (race.distances ?? []).flatMap((distance: any) =>
        (distance.inclusions ?? [])
            .filter((inclusion: any) => inclusion.included !== false)
            .map((inclusion: any) => ({
                name: inclusion.name,
                description: inclusion.description,
                icon: inclusion.icon,
                image: inclusion.image,
                distance: distance.name,
            })),
    ),
);

const kitDistances = computed(() =>
    (race.distances ?? []).map((distance: any) => distance.name),
);

const scrollToDiscount = () => {
    document
        .getElementById('descuento')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

/*
|--------------------------------------------------------------------------
| FECHAS
|--------------------------------------------------------------------------
*/

const safeDate = (
    value: string | null | undefined,
): Date | null => {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return null;
    }

    return date;
};

const formatDate = (
    value: string | null | undefined,
) => {
    const date = safeDate(value);

    if (!date) {
        return 'Por confirmar';
    }

    return new Intl.DateTimeFormat('es-MX', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(date);
};

const formatDateTime = (
    value: string | null | undefined,
) => {
    const date = safeDate(value);

    if (!date) {
        return 'Por confirmar';
    }

    return new Intl.DateTimeFormat('es-MX', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    }).format(date);
};

const formatTime = (
    value: string | null | undefined,
) => {
    if (!value) {
        return 'Por confirmar';
    }

    const normalized = String(value).trim();

    if (!normalized) {
        return 'Por confirmar';
    }

    const match = normalized.match(
        /^(\d{1,2}):(\d{2})(?::(\d{2}))?/,
    );

    if (!match) {
        return normalized;
    }

    const hours = Number(match[1]);
    const minutes = Number(match[2]);

    if (
        Number.isNaN(hours) ||
        Number.isNaN(minutes) ||
        hours < 0 ||
        hours > 23 ||
        minutes < 0 ||
        minutes > 59
    ) {
        return normalized;
    }

    const date = new Date(
        1970,
        0,
        1,
        hours,
        minutes,
    );

    return new Intl.DateTimeFormat('es-MX', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    }).format(date);
};

const formatPrice = (
    price: string | number | null | undefined,
) => {
    if (
        price === null ||
        price === undefined ||
        price === ''
    ) {
        return 'Consultar';
    }

    const numericPrice = Number(price);

    if (Number.isNaN(numericPrice)) {
        return 'Consultar';
    }

    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
    }).format(numericPrice);
};

/*
|--------------------------------------------------------------------------
| DISTANCIAS
|--------------------------------------------------------------------------
*/

const getDistanceTitle = (
    distance: any,
): string => {
    if (
        distance?.name &&
        String(distance.name).trim()
    ) {
        return String(distance.name).trim();
    }

    const value = Number(distance?.distance);

    if (!Number.isNaN(value)) {
        return `${value}${distance?.unit || 'KM'}`;
    }

    return 'Distancia';
};

/*
 * Un precio está vigente si está dentro de su rango de fechas
 * (el backend ya filtra solo los precios activos).
 */
const isPriceCurrent = (price: any): boolean => {
    const now = Date.now();

    if (
        price?.starts_at &&
        new Date(price.starts_at).getTime() > now
    ) {
        return false;
    }

    if (
        price?.ends_at &&
        new Date(price.ends_at).getTime() < now
    ) {
        return false;
    }

    return true;
};

/*
 * Enlace de inscripción del primer precio vigente que tenga enlace.
 */
const getRegistrationUrl = (
    distance: any,
): string | null => {
    const price = (distance?.prices ?? []).find(
        (price: any) =>
            price?.registration_url &&
            isPriceCurrent(price),
    );

    return price?.registration_url ?? null;
};

/*
 * Cualquier precio cuyo nombre contenga "preventa" (p. ej.
 * "Preventa especial") cuenta como preventa para el candado.
 */
const isPresalePrice = (
    price: any,
): boolean =>
    /pre[\s-]?venta/.test(
        String(price?.name || '').toLowerCase(),
    );

const getPriceLabel = (
    price: any,
): string => {
    const name = String(
        price?.name || '',
    ).trim();

    if (!name) {
        return 'Inscripción';
    }

    const normalized = name
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');

    // Solo se normaliza cuando el nombre es exactamente "preventa";
    // variantes como "Preventa especial" conservan su nombre.
    if (/^pre[\s-]?venta$/.test(normalized)) {
        return 'Preventa';
    }

    // Igual con la venta: solo nombres exactos se muestran como
    // "Venta"; cualquier otro (p. ej. "Venta regular día del
    // evento") conserva su nombre.
    if (
        /^(venta( regular| normal)?|regular|normal)$/.test(
            normalized,
        )
    ) {
        return 'Venta';
    }

    return name;
};

/*
|--------------------------------------------------------------------------
| ESTATUS
|--------------------------------------------------------------------------
*/

const statusLabel = (
    status: string,
) => {
    const labels: Record<string, string> = {
        published: 'Próximamente',
        registration_open: 'Inscripciones abiertas',
        registration_closed: 'Inscripciones cerradas',
        finished: 'Evento realizado',
        cancelled: 'Carrera cancelada',
        draft: 'Borrador',
    };

    return labels[status] ?? status;
};

/*
 * Candado de inscripción: los botones de "Inscribirme" y el
 * "¿Ya has participado?" solo se muestran cuando la carrera tiene
 * inscripciones abiertas o alguna preventa ya está vigente.
 */
const isRegistrationOpen = computed(
    () =>
        race?.status === 'registration_open' ||
        (race?.distances ?? []).some((distance: any) =>
            (distance?.prices ?? []).some(
                (price: any) =>
                    isPresalePrice(price) &&
                    isPriceCurrent(price),
            ),
        ),
);

/*
|--------------------------------------------------------------------------
| CATEGORÍAS
|--------------------------------------------------------------------------
*/

const genderLabel = (
    gender: string | null | undefined,
) => {
    if (!gender) {
        return '';
    }

    const labels: Record<string, string> = {
        male: 'Varonil',
        female: 'Femenil',
        mixed: 'Mixta',
        both: 'Varonil y femenil',
    };

    return labels[gender] ?? gender;
};

/*
|--------------------------------------------------------------------------
| FECHAS
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| IMÁGENES
|--------------------------------------------------------------------------
*/

const imageUrl = (
    image: string | null | undefined,
) => {
    if (!image) {
        return '';
    }

    if (
        image.startsWith('http://') ||
        image.startsWith('https://') ||
        image.startsWith('/')
    ) {
        return image;
    }

    return `/storage/${image}`;
};

/*
|--------------------------------------------------------------------------
| VIDEOS
|--------------------------------------------------------------------------
*/

const isVideo = (
    media: string | null | undefined,
): boolean => {
    if (!media) {
        return false;
    }

    return /\.(mp4|webm|mov|m4v|ogg)$/i.test(media);
};

const mediaUrl = (
    media: string | null | undefined,
): string => {
    return imageUrl(media);
};

/*
|--------------------------------------------------------------------------
| IMÁGENES DEL KIT
|--------------------------------------------------------------------------
*/

const getKitImages = () => {
    return race.kit_images ?? race.kitImages ?? [];
};

/*
|--------------------------------------------------------------------------
| LIGHTBOX - GALERÍA
|--------------------------------------------------------------------------
*/

const selectedGalleryIndex = ref<number | null>(null);

const galleryImages = computed(() => {
    return race.gallery ?? [];
});

/*
 * Carga progresiva de la galería: se pintan GALLERY_BATCH fotos y,
 * conforme el usuario baja y llega al final, se agregan más.
 */
const GALLERY_BATCH = 12;
const galleryVisibleCount = ref(GALLERY_BATCH);
const gallerySentinel = ref<HTMLElement | null>(null);
let galleryObserver: IntersectionObserver | null = null;

const visibleGallery = computed(() =>
    galleryImages.value.slice(0, galleryVisibleCount.value),
);

const hasMoreGallery = computed(
    () => galleryVisibleCount.value < galleryImages.value.length,
);

const loadMoreGallery = () => {
    galleryVisibleCount.value = Math.min(
        galleryVisibleCount.value + GALLERY_BATCH,
        galleryImages.value.length,
    );
};

onMounted(() => {
    if (!('IntersectionObserver' in window)) {
        galleryVisibleCount.value = galleryImages.value.length;

        return;
    }

    galleryObserver = new IntersectionObserver(
        (entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                loadMoreGallery();
            }
        },
        { rootMargin: '0px 0px 400px 0px' },
    );

    watch(
        gallerySentinel,
        (el, previous) => {
            if (previous) {
                galleryObserver?.unobserve(previous);
            }

            if (el) {
                galleryObserver?.observe(el);
            }
        },
        { immediate: true },
    );
});

onBeforeUnmount(() => {
    galleryObserver?.disconnect();
});

const selectedGalleryImage = computed(() => {
    if (selectedGalleryIndex.value === null) {
        return null;
    }

    return (
        galleryImages.value[
            selectedGalleryIndex.value
        ] ?? null
    );
});

watch(selectedGalleryIndex, async (index) => {
    if (index !== null && index >= galleryVisibleCount.value) {
        galleryVisibleCount.value = index + 1;
        await nextTick();
    }
});

const openGalleryImage = (
    index: number,
) => {
    if (!galleryImages.value.length) {
        return;
    }

    selectedGalleryIndex.value = index;

    document.body.style.overflow = 'hidden';
};

const closeGalleryImage = () => {
    selectedGalleryIndex.value = null;

    if (selectedKitIndex.value === null) {
        document.body.style.overflow = '';
    }
};

const previousGalleryImage = () => {
    if (
        selectedGalleryIndex.value === null ||
        galleryImages.value.length <= 1
    ) {
        return;
    }

    selectedGalleryIndex.value =
        selectedGalleryIndex.value === 0
            ? galleryImages.value.length - 1
            : selectedGalleryIndex.value - 1;
};

const nextGalleryImage = () => {
    if (
        selectedGalleryIndex.value === null ||
        galleryImages.value.length <= 1
    ) {
        return;
    }

    selectedGalleryIndex.value =
        selectedGalleryIndex.value ===
        galleryImages.value.length - 1
            ? 0
            : selectedGalleryIndex.value + 1;
};

/*
|--------------------------------------------------------------------------
| LIGHTBOX - KIT
|--------------------------------------------------------------------------
*/

const selectedKitIndex = ref<number | null>(null);

const kitImages = computed(() => {
    return getKitImages();
});

const selectedKitImage = computed(() => {
    if (selectedKitIndex.value === null) {
        return null;
    }

    return (
        kitImages.value[
            selectedKitIndex.value
        ] ?? null
    );
});

const getKitMedia = (
    image: any,
): string => {
    return (
        image?.image ??
        image?.path ??
        image?.image_path ??
        image?.url ??
        ''
    );
};

const openKitImage = (
    index: number,
) => {
    if (!kitImages.value.length) {
        return;
    }

    selectedKitIndex.value = index;

    document.body.style.overflow = 'hidden';
};

const closeKitImage = () => {
    selectedKitIndex.value = null;

    if (selectedGalleryIndex.value === null) {
        document.body.style.overflow = '';
    }
};

const previousKitImage = () => {
    if (
        selectedKitIndex.value === null ||
        kitImages.value.length <= 1
    ) {
        return;
    }

    selectedKitIndex.value =
        selectedKitIndex.value === 0
            ? kitImages.value.length - 1
            : selectedKitIndex.value - 1;
};

const nextKitImage = () => {
    if (
        selectedKitIndex.value === null ||
        kitImages.value.length <= 1
    ) {
        return;
    }

    selectedKitIndex.value =
        selectedKitIndex.value ===
        kitImages.value.length - 1
            ? 0
            : selectedKitIndex.value + 1;
};

/*
|--------------------------------------------------------------------------
| TECLADO
|--------------------------------------------------------------------------
*/

const handleLightboxKeydown = (
    event: KeyboardEvent,
) => {
    /*
     * GALERÍA
     */
    if (selectedGalleryIndex.value !== null) {
        if (event.key === 'Escape') {
            closeGalleryImage();

            return;
        }

        if (event.key === 'ArrowLeft') {
            previousGalleryImage();

            return;
        }

        if (event.key === 'ArrowRight') {
            nextGalleryImage();

            return;
        }

        return;
    }

    /*
     * KIT
     */
    if (selectedKitIndex.value !== null) {
        if (event.key === 'Escape') {
            closeKitImage();

            return;
        }

        if (event.key === 'ArrowLeft') {
            previousKitImage();

            return;
        }

        if (event.key === 'ArrowRight') {
            nextKitImage();
        }
    }
};

window.addEventListener(
    'keydown',
    handleLightboxKeydown,
);

onBeforeUnmount(() => {
    document.body.style.overflow = '';

    window.removeEventListener(
        'keydown',
        handleLightboxKeydown,
    );
});
</script>

<template>
    <Head :title="race.name">
        <meta
            name="description"
            :content="
                race.description ||
                `Conoce todos los detalles de ${race.name}.`
            "
        />

        <link
            rel="preconnect"
            href="https://fonts.googleapis.com"
        />

        <link
            rel="preconnect"
            href="https://fonts.gstatic.com"
        />

        <link
            href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
            rel="stylesheet"
        />
    </Head>

    <div class="landing-page">
        <LandingHeader />

        <main>
            <!-- HERO -->
            <section
                class="race-hero"
                :style="
                    race.banner
                        ? {
                              backgroundImage: `linear-gradient(90deg, rgba(23, 105, 168, 0.94), rgba(36, 158, 219, 0.55)), url('${imageUrl(race.banner)}')`,
                          }
                        : {}
                "
            >
                <div class="race-hero-overlay">
                    <div class="race-container">
                        <div class="race-hero-content">
                            <span class="race-status">
                                {{ statusLabel(race.status) }}
                            </span>

                            <h1>
                                {{ race.name }}
                            </h1>

                            <RaceCountdown
                                :event-date="race.event_date"
                                :start-time="race.start_time"
                                :end-time="race.end_time"
                                :status="race.status"
                                :results-url="race.results_url"
                            />

                            <AddToCalendar
                                :slug="race.slug"
                                :name="race.name"
                                :event-date="race.event_date"
                                :start-time="race.start_time"
                                :end-time="race.end_time"
                                :location="race.location"
                                :address="race.address"
                                :city="race.city"
                                :state="race.state"
                                :status="race.status"
                            />

                            <a
                                v-if="hasDiscount && isRegistrationOpen"
                                href="#descuento"
                                class="race-hero-discount"
                                @click.prevent="scrollToDiscount"
                            >
                                <BadgePercent :size="18" />

                                <span>
                                    ¿Ya has participado?
                        
                                </span>

                                <ChevronRight :size="16" />
                            </a>
                        </div>
                    </div>
                </div>
            </section>

            <!-- RESUMEN -->
            <section class="race-summary">
                <div class="race-container">
                    <div v-reveal class="race-summary-grid">
                        <div class="race-summary-card">
                            <CalendarDays :size="24" />

                            <div>
                                <span>Fecha</span>

                                <strong>
                                    {{
                                        formatDate(
                                            race.event_date,
                                        )
                                    }}
                                </strong>
                            </div>
                        </div>

                        <div class="race-summary-card">
                            <MapPin :size="24" />

                            <div>
                                <span>Lugar</span>

                                <strong>
                                    {{
                                        race.location ||
                                        race.city ||
                                        'Por confirmar'
                                    }}
                                </strong>
                            </div>
                        </div>

                        <div class="race-summary-card">
                            <Clock3 :size="24" />

                            <div>
                                <span>Salida</span>

                                <strong>
                                    {{
                                        formatTime(
                                            race.start_time,
                                        )
                                    }}
                                </strong>
                            </div>
                        </div>

                        <div class="race-summary-card">
                            <Medal :size="24" />

                            <div>
                                <span>Distancias</span>

                                <strong>
                                    {{ race.distances?.length || 0 }}
                                    {{
                                        race.distances?.length === 1
                                            ? 'opción'
                                            : 'opciones'
                                    }}
                                </strong>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- DETALLES GENERALES -->
            <section class="race-section">
                <div class="race-container">
                    <div v-reveal class="race-section-heading">
                        <span class="race-section-kicker">
                            Conoce el evento
                        </span>

                        <h2>
                            Todo sobre la carrera
                        </h2>
                    </div>

                    <div class="race-details-grid">
                        <div class="race-description-card">
                            <h3>Descripción</h3>

                            <div
                                v-if="race.description"
                                class="race-description"
                            >
                                {{ race.description }}
                            </div>

                            <p
                                v-else
                                class="race-empty"
                            >
                                Próximamente encontrarás aquí toda la
                                información de esta carrera.
                            </p>
                        </div>

                        <div class="race-location-card">
                            <div class="race-location-icon">
                                <MapPin :size="26" />
                            </div>

                            <div>
                                <h3>Ubicación</h3>

                                <p v-if="race.location">
                                    {{ race.location }}
                                </p>

                                <p v-if="race.address">
                                    {{ race.address }}
                                </p>

                                <p
                                    v-if="
                                        race.city ||
                                        race.state ||
                                        race.country
                                    "
                                >
                                    {{
                                        [
                                            race.city,
                                            race.state,
                                            race.country,
                                        ]
                                            .filter(Boolean)
                                            .join(', ')
                                    }}
                                </p>

                                <p
                                    v-if="
                                        !race.location &&
                                        !race.address &&
                                        !race.city
                                    "
                                    class="race-empty"
                                >
                                    Ubicación por confirmar.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- =====================================================
                 GALERÍA DEL KIT
                 ===================================================== -->
            <section
                v-if="getKitImages().length"
                class="race-section"
            >
                <div class="race-container">
                    <div v-reveal class="race-section-heading">
                        <span class="race-section-kicker">
                            Conoce tu kit
                        </span>

                        <h2>
                            Kit de la carrera
                        </h2>

                        <p>
                            Conoce los artículos que forman parte del kit
                            de esta carrera.
                        </p>
                    </div>

                    <div class="race-gallery-grid">
                        <button
                            v-for="(image, index) in getKitImages()"
                            :key="image.id ?? index"
                            v-reveal="(index % 4) * 80"
                            type="button"
                            class="race-gallery-item race-gallery-button"
                            :aria-label="`Abrir imagen del kit ${index + 1}`"
                            @click="openKitImage(index)"
                        >
                            <video
                                v-if="
                                    isVideo(
                                        getKitMedia(image),
                                    )
                                "
                                :src="
                                    mediaUrl(
                                        getKitMedia(image),
                                    )
                                "
                                muted
                                playsinline
                                preload="metadata"
                            />

                            <img
                                v-else
                                :src="
                                    imageUrl(
                                        getKitMedia(image),
                                    )
                                "
                                :alt="`${race.name} - Kit ${index + 1}`"
                                loading="lazy"
                            />

                            <span class="race-gallery-overlay">
                                <Camera :size="21" />
                            </span>
                        </button>
                    </div>
                </div>
            </section>

            <!-- DESCUENTO POR FOLIO + NOMBRE -->
            <section
                v-if="hasDiscount && isRegistrationOpen"
                id="descuento"
                class="race-section race-section-light race-discount-section"
            >
                <div class="race-container">
                    <RaceDiscountCheck
                        :slug="race.slug"
                        :amount="discountAmount"
                    />
                </div>
            </section>

            <!-- DISTANCIAS -->
            <section
                v-if="race.distances?.length"
                class="race-section race-section-light"
            >
                <div class="race-container">
                    <div v-reveal class="race-section-heading">
                        <span class="race-section-kicker">
                            Elige tu reto
                        </span>

                        <h2>Distancias</h2>

                        <p>
                            Selecciona la distancia que mejor se adapte
                            a ti.
                        </p>
                    </div>

                    <div class="distance-grid">
                        <article
                            v-for="(distance, distanceIndex) in race.distances"
                            :key="distance.id"
                            v-reveal="(distanceIndex % 3) * 100"
                            class="distance-card"
                        >
                            <div class="distance-card-top">
                                <div class="distance-icon">
                                    <Trophy :size="25" />
                                </div>

                                <span
                                    v-if="distance.capacity"
                                    class="distance-capacity"
                                >
                                    <Users :size="15" />

                                    {{ distance.capacity }}
                                    lugares
                                </span>
                            </div>

                            <h3>
                                {{ getDistanceTitle(distance) }}
                            </h3>

                            <div
                                v-if="distance.start_time"
                                class="distance-start"
                            >
                                <Clock3 :size="16" />

                                Salida:
                                {{
                                    formatTime(
                                        distance.start_time,
                                    )
                                }}
                            </div>

                            <div
                                v-if="distance.prices?.length"
                                class="distance-prices"
                            >
                                <h4>Inscripciones</h4>

                                <div
                                    v-for="price in distance.prices"
                                    :key="price.id"
                                    class="price-row"
                                >
                                    <div>
                                        <strong class="price-name">
                                            {{
                                                getPriceLabel(
                                                    price,
                                                )
                                            }}
                                        </strong>

                                        <span
                                            v-if="
                                                price.starts_at ||
                                                price.ends_at
                                            "
                                        >
                                            <template
                                                v-if="
                                                    price.starts_at
                                                "
                                            >
                                                Desde
                                                {{
                                                    formatDateTime(
                                                        price.starts_at,
                                                    )
                                                }}
                                            </template>

                                            <template
                                                v-if="
                                                    price.starts_at &&
                                                    price.ends_at
                                                "
                                            >
                                                -
                                            </template>

                                            <template
                                                v-if="
                                                    price.ends_at
                                                "
                                            >
                                                Hasta
                                                {{
                                                    formatDateTime(
                                                        price.ends_at,
                                                    )
                                                }}
                                            </template>
                                        </span>
                                    </div>

                                    <strong class="price-value">
                                        {{
                                            formatPrice(
                                                price.price,
                                            )
                                        }}
                                    </strong>
                                </div>
                            </div>

                            <div
                                v-if="
                                    distance.inclusions?.length
                                "
                                class="distance-inclusions"
                            >
                                <h4>Incluye</h4>

                                <ul>
                                    <li
                                        v-for="
                                            inclusion in distance.inclusions
                                        "
                                        :key="inclusion.id"
                                    >
                                        <Check :size="16" />

                                        <span>
                                            {{ inclusion.name }}

                                            <small
                                                v-if="
                                                    inclusion.description
                                                "
                                            >
                                                {{
                                                    inclusion.description
                                                }}
                                            </small>
                                        </span>
                                    </li>
                                </ul>
                            </div>

                            <div
                                v-if="
                                    distance.categories?.length
                                "
                                class="distance-categories"
                            >
                                <h4>Categorías</h4>

                                <div class="category-list">
                                    <span
                                        v-for="
                                            category in distance.categories
                                        "
                                        :key="category.id"
                                        class="category-tag"
                                    >
                                        <Tag :size="14" />

                                        {{ category.name }}

                                        <small
                                            v-if="
                                                category.min_age !==
                                                    null ||
                                                category.max_age !==
                                                    null ||
                                                category.gender
                                            "
                                        >
                                            <template
                                                v-if="
                                                    category.min_age !==
                                                    null
                                                "
                                            >
                                                {{ category.min_age }}
                                            </template>

                                            <template
                                                v-if="
                                                    category.min_age !==
                                                        null &&
                                                    category.max_age !==
                                                        null
                                                "
                                            >
                                                -
                                            </template>

                                            <template
                                                v-if="
                                                    category.max_age !==
                                                    null
                                                "
                                            >
                                                {{ category.max_age }}
                                            </template>

                                            <template
                                                v-if="category.gender"
                                            >
                                                ·
                                                {{
                                                    genderLabel(
                                                        category.gender,
                                                    )
                                                }}
                                            </template>
                                        </small>
                                    </span>
                                </div>
                            </div>

                            <a
                                v-if="
                                    isRegistrationOpen &&
                                    getRegistrationUrl(
                                        distance,
                                    )
                                "
                                :href="
                                    getRegistrationUrl(
                                        distance,
                                    ) ?? undefined
                                "
                                target="_blank"
                                rel="noopener noreferrer"
                                class="distance-button"
                            >
                                <Ticket :size="18" />

                                Inscribirme
                            </a>
                        </article>
                    </div>
                </div>
            </section>

            <!-- QUÉ INCLUYE + KIT DE RECUPERACIÓN -->
            <RaceKitShowcase
                :inclusions="kitInclusions"
                :recovery="race.recovery_items ?? []"
                :distances="kitDistances"
            />

            <!-- INSCRIPCIONES -->
            <section
                v-if="
                    race.registration_opens_at ||
                    race.registration_closes_at
                "
                class="race-section"
            >
                <div class="race-container">
                    <div class="registration-card">
                        <div class="registration-icon">
                            <Ticket :size="28" />
                        </div>

                        <div class="registration-content">
                            <span class="race-section-kicker">
                                Inscripciones
                            </span>

                            <h2>
                                Fechas de inscripción
                            </h2>

                            <div class="registration-dates">
                                <div
                                    v-if="
                                        race.registration_opens_at
                                    "
                                >
                                    <span>Apertura</span>

                                    <strong>
                                        {{
                                            formatDate(
                                                race.registration_opens_at,
                                            )
                                        }}
                                    </strong>
                                </div>

                                <div
                                    v-if="
                                        race.registration_closes_at
                                    "
                                >
                                    <span>Cierre</span>

                                    <strong>
                                        {{
                                            formatDate(
                                                race.registration_closes_at,
                                            )
                                        }}
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- =====================================================
                 GALERÍA
                 ===================================================== -->
            <section
                v-if="race.gallery?.length"
                class="race-section race-section-light"
            >
                <div class="race-container">
                    <div v-reveal class="race-section-heading">
                        <span class="race-section-kicker">
                            Vive la experiencia
                        </span>

                        <h2>Galería</h2>

                        <p>
                            Revive algunos momentos de nuestras
                            carreras.
                        </p>
                    </div>

                    <div class="race-gallery-grid">
                        <button
                            v-for="(image, index) in visibleGallery"
                            :key="image.id ?? index"
                            v-reveal="(index % 4) * 80"
                            type="button"
                            class="race-gallery-item race-gallery-button"
                            :aria-label="`Abrir imagen ${index + 1}`"
                            @click="
                                openGalleryImage(index)
                            "
                        >
                            <video
                                v-if="
                                    isVideo(
                                        image.image ??
                                        image.url,
                                    )
                                "
                                :src="
                                    mediaUrl(
                                        image.image ??
                                        image.url,
                                    )
                                "
                                muted
                                playsinline
                                preload="metadata"
                            />

                            <img
                                v-else
                                :src="
                                    imageUrl(
                                        image.image ??
                                        image.url,
                                    )
                                "
                                :alt="`${race.name} - Foto ${index + 1}`"
                                loading="lazy"
                            />

                            <span class="race-gallery-overlay">
                                <Camera :size="21" />
                            </span>
                        </button>
                    </div>

                    <div
                        v-if="hasMoreGallery"
                        ref="gallerySentinel"
                        class="race-gallery-more"
                    >
                        <button
                            type="button"
                            class="race-gallery-more-button"
                            @click="loadMoreGallery"
                        >
                            Ver más fotos
                        </button>
                    </div>
                </div>
            </section>

            <!-- RESULTADOS -->
            <section
                v-if="race.results_url"
                class="race-section"
            >
                <div class="race-container">
                    <div v-reveal class="results-card">
                        <div class="results-icon">
                            <Trophy :size="30" />
                        </div>

                        <div class="results-content">
                            <span class="race-section-kicker">
                                Resultados
                            </span>

                            <h2>
                                Consulta los resultados
                            </h2>

                            <p>
                                Los resultados de esta carrera están
                                disponibles en un sitio externo.
                            </p>
                        </div>

                        <a
                            :href="race.results_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="results-button"
                        >
                            Ver resultados

                            <ExternalLink :size="18" />
                        </a>
                    </div>
                </div>
            </section>

            <!-- TÉRMINOS Y NOTAS -->
            <section
                v-if="
                    race.terms_and_conditions ||
                    race.notes
                "
                class="race-section race-section-light"
            >
                <div class="race-container">
                    <div class="race-extra-grid">
                        <div
                            v-if="race.terms_and_conditions"
                            class="race-extra-card"
                        >
                            <h3>
                                Términos y condiciones
                            </h3>

                            <div>
                                {{
                                    race.terms_and_conditions
                                }}
                            </div>
                        </div>

                        <div
                            v-if="race.notes"
                            class="race-extra-card"
                        >
                            <h3>
                                Información adicional
                            </h3>

                            <div>
                                {{ race.notes }}
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- CTA -->
            <section class="race-cta">
                <div class="race-container">
                    <div v-reveal class="race-cta-content">
                        <div>
                            <span>
                                {{ race.name }}
                            </span>

                            <h2>
                                ¿Listo para correr?
                            </h2>

                            <p>
                                Forma parte de esta experiencia
                                Sonríe Corriendo.
                            </p>
                        </div>

                        <a
                            v-if="
                                race.status ===
                                'registration_open'
                            "
                            href="#"
                            class="race-cta-button"
                        >
                            <Ticket :size="19" />

                            Inscribirme ahora
                        </a>

                        <span
                            v-else
                            class="race-cta-status"
                        >
                            {{ statusLabel(race.status) }}
                        </span>
                    </div>
                </div>
            </section>
        </main>

        <LandingFooter />

        <!-- =====================================================
             LIGHTBOX GALERÍA
             ===================================================== -->

        <Teleport to="body">
            <div
                v-if="selectedGalleryImage"
                class="race-gallery-lightbox"
                @click.self="closeGalleryImage"
            >
                <!-- CERRAR -->
                <button
                    type="button"
                    class="race-lightbox-close"
                    aria-label="Cerrar galería"
                    @click="closeGalleryImage"
                >
                    <X :size="24" />
                </button>

                <!-- ANTERIOR -->
                <button
                    v-if="galleryImages.length > 1"
                    type="button"
                    class="race-lightbox-arrow race-lightbox-arrow-left"
                    aria-label="Imagen anterior"
                    @click="previousGalleryImage"
                >
                    <ChevronLeft :size="30" />
                </button>

                <!-- CONTENIDO -->
                <div class="race-lightbox-content">
                    <img
                        v-if="
                            !isVideo(
                                selectedGalleryImage.image ??
                                selectedGalleryImage.url,
                            )
                        "
                        :src="
                            imageUrl(
                                selectedGalleryImage.image ??
                                selectedGalleryImage.url,
                            )
                        "
                        :alt="`${race.name} - Fotografía`"
                    />

                    <video
                        v-else
                        :src="
                            mediaUrl(
                                selectedGalleryImage.image ??
                                selectedGalleryImage.url,
                            )
                        "
                        controls
                        autoplay
                        playsinline
                        preload="metadata"
                    />

                    <div class="race-lightbox-counter">
                        {{
                            (selectedGalleryIndex ?? 0) + 1
                        }}
                        /
                        {{ galleryImages.length }}
                    </div>
                </div>

                <!-- SIGUIENTE -->
                <button
                    v-if="galleryImages.length > 1"
                    type="button"
                    class="race-lightbox-arrow race-lightbox-arrow-right"
                    aria-label="Siguiente imagen"
                    @click="nextGalleryImage"
                >
                    <ChevronRight :size="30" />
                </button>
            </div>
        </Teleport>

        <!-- =====================================================
             LIGHTBOX KIT
             ===================================================== -->

        <Teleport to="body">
            <div
                v-if="selectedKitImage"
                class="race-gallery-lightbox"
                @click.self="closeKitImage"
            >
                <!-- CERRAR -->
                <button
                    type="button"
                    class="race-lightbox-close"
                    aria-label="Cerrar kit"
                    @click="closeKitImage"
                >
                    <X :size="24" />
                </button>

                <!-- ANTERIOR -->
                <button
                    v-if="kitImages.length > 1"
                    type="button"
                    class="race-lightbox-arrow race-lightbox-arrow-left"
                    aria-label="Kit anterior"
                    @click="previousKitImage"
                >
                    <ChevronLeft :size="30" />
                </button>

                <!-- CONTENIDO -->
                <div class="race-lightbox-content">
                    <img
                        v-if="
                            !isVideo(
                                getKitMedia(
                                    selectedKitImage,
                                ),
                            )
                        "
                        :src="
                            imageUrl(
                                getKitMedia(
                                    selectedKitImage,
                                ),
                            )
                        "
                        :alt="`${race.name} - Kit`"
                    />

                    <video
                        v-else
                        :src="
                            mediaUrl(
                                getKitMedia(
                                    selectedKitImage,
                                ),
                            )
                        "
                        controls
                        autoplay
                        playsinline
                        preload="metadata"
                    />

                    <div class="race-lightbox-counter">
                        {{
                            (selectedKitIndex ?? 0) + 1
                        }}
                        /
                        {{ kitImages.length }}
                    </div>
                </div>

                <!-- SIGUIENTE -->
                <button
                    v-if="kitImages.length > 1"
                    type="button"
                    class="race-lightbox-arrow race-lightbox-arrow-right"
                    aria-label="Siguiente elemento del kit"
                    @click="nextKitImage"
                >
                    <ChevronRight :size="30" />
                </button>
            </div>
        </Teleport>
    </div>
</template>

<style scoped>
.race-gallery-more {
    display: flex;
    justify-content: center;

    margin-top: 28px;
}

.race-gallery-more-button {
    padding: 11px 22px;

    border: 1px solid #cfe3f3;
    border-radius: 999px;

    background: #fff;

    color: #1769a8;

    font: inherit;
    font-size: 14px;
    font-weight: 800;

    cursor: pointer;
}

.race-gallery-more-button:hover {
    background: #eef6fc;
}

/*
|--------------------------------------------------------------------------
| BOTONES DE GALERÍA
|--------------------------------------------------------------------------
*/

.race-gallery-button {
    position: relative;

    display: block;

    width: 100%;

    padding: 0;

    overflow: hidden;

    border: 0;

    cursor: pointer;

    font: inherit;
}

.race-gallery-button img,
.race-gallery-button video {
    width: 100%;
    height: 100%;

    display: block;

    object-fit: cover;

    transition:
        transform 0.45s ease,
        filter 0.45s ease;
}

.race-gallery-button:hover img,
.race-gallery-button:hover video {
    transform: scale(1.06);

    filter: saturate(1.07);
}

.race-gallery-overlay {
    position: absolute;

    inset: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    background:
        linear-gradient(
            135deg,
            rgba(18, 85, 140, 0.2),
            rgba(217, 76, 154, 0.2)
        );

    color: #fff;

    opacity: 0;

    transition: opacity 0.25s ease;

    pointer-events: none;
}

.race-gallery-button:hover .race-gallery-overlay,
.race-gallery-button:focus-visible .race-gallery-overlay {
    opacity: 1;
}

.race-gallery-overlay svg {
    width: 45px;
    height: 45px;

    padding: 10px;

    border-radius: 50%;

    background: rgba(255, 255, 255, 0.18);

    backdrop-filter: blur(8px);
}


/*
|--------------------------------------------------------------------------
| LIGHTBOX
|--------------------------------------------------------------------------
*/

.race-gallery-lightbox {
    position: fixed;

    inset: 0;

    z-index: 9999;

    display: flex;
    align-items: center;
    justify-content: center;

    padding: 35px;

    background: rgba(8, 25, 42, 0.92);

    backdrop-filter: blur(8px);
}

.race-lightbox-content {
    position: relative;

    max-width: min(1100px, 90vw);
    max-height: 88vh;

    display: flex;
    align-items: center;
    justify-content: center;
}

.race-lightbox-content img,
.race-lightbox-content video {
    display: block;

    max-width: 100%;
    max-height: 82vh;

    object-fit: contain;

    border-radius: 8px;

    box-shadow:
        0 25px 80px rgba(0, 0, 0, 0.35);
}

.race-lightbox-counter {
    position: absolute;

    left: 50%;
    bottom: -32px;

    transform: translateX(-50%);

    padding: 5px 10px;

    border-radius: 999px;

    background: rgba(255, 255, 255, 0.1);

    color: rgba(255, 255, 255, 0.8);

    font-size: 11px;
    font-weight: 700;

    white-space: nowrap;
}

.race-lightbox-close,
.race-lightbox-arrow {
    position: absolute;

    z-index: 2;

    display: flex;
    align-items: center;
    justify-content: center;

    width: 45px;
    height: 45px;

    padding: 0;

    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: 50%;

    background: rgba(255, 255, 255, 0.1);

    color: #fff;

    cursor: pointer;

    backdrop-filter: blur(8px);

    transition:
        background 0.2s ease,
        transform 0.2s ease;
}

.race-lightbox-close:hover,
.race-lightbox-arrow:hover {
    background: rgba(255, 255, 255, 0.2);

    transform: scale(1.05);
}

.race-lightbox-close {
    top: 22px;
    right: 22px;
}

.race-lightbox-arrow-left {
    left: 24px;
    top: 50%;

    transform: translateY(-50%);
}

.race-lightbox-arrow-right {
    right: 24px;
    top: 50%;

    transform: translateY(-50%);
}

.race-lightbox-arrow-left:hover,
.race-lightbox-arrow-right:hover {
    transform: translateY(-50%) scale(1.05);
}


/*
|--------------------------------------------------------------------------
| RESPONSIVE LIGHTBOX
|--------------------------------------------------------------------------
*/

@media (max-width: 520px) {
    .race-gallery-lightbox {
        padding: 15px;
    }

    .race-lightbox-close {
        top: 15px;
        right: 15px;
    }

    .race-lightbox-arrow {
        width: 40px;
        height: 40px;
    }

    .race-lightbox-arrow-left {
        left: 10px;
    }

    .race-lightbox-arrow-right {
        right: 10px;
    }

    .race-lightbox-content img,
    .race-lightbox-content video {
        max-width: 94vw;
        max-height: 78vh;
    }
}

/* =========================================================
   BASE
   ========================================================= */

.landing-page {
    width: 100%;
    min-height: 100vh;
    overflow-x: hidden;
    overflow-x: clip; /* recorta sin crear un segundo scroll vertical */

    background: #f8fafc;
    color: #172b4d;
}

.race-container {
    width: min(1280px, calc(100% - 48px));
    margin: 0 auto;
}


/* =========================================================
   HERO
   ========================================================= */

.race-hero {
    position: relative;

    display: flex;
    align-items: stretch;

    min-height: 500px;

    background:
        linear-gradient(
            90deg,
            #12558cfa 0%,
            #1769a8e8 30%,
            #249edba3 54%,
            #d94c9a7a 78%,
            #f48bb052 100%
        );

    background-size: cover;
    background-position: center;
}

.race-hero::before {
    content: '';

    position: absolute;
    inset: 0;

    pointer-events: none;

    background:
        radial-gradient(
            circle at 78% 20%,
            rgba(255, 255, 255, 0.16),
            transparent 28%
        ),
        radial-gradient(
            circle at 92% 80%,
            rgba(244, 139, 176, 0.18),
            transparent 30%
        );
}

.race-hero::after {
    content: '';

    position: absolute;

    width: 480px;
    height: 480px;

    right: -180px;
    bottom: -270px;

    border-radius: 50%;

    background: rgba(244, 139, 176, 0.13);

    filter: blur(10px);

    /* Recorta lo que sale del hero (que no usa overflow: hidden para
       no cortar el menú del calendario). */
    clip-path: inset(-20px 180px 270px -20px);

    pointer-events: none;
}

.race-hero-overlay {
    position: relative;

    width: 100%;

    display: flex;
    align-items: center;

    background:
        linear-gradient(
            90deg,
            rgba(18, 61, 114, 0.9) 0%,
            rgba(23, 105, 168, 0.8) 38%,
            rgba(103, 83, 183, 0.75) 68%,
            rgba(190, 50, 128, 0.72) 100%
        );
}

.race-hero-content {
    /* Sin max-width: todo el hero se centra respecto a la página. */
    text-align: center;
    position: relative;
    z-index: 6; /* el menú del calendario queda sobre las tarjetas de resumen */

    padding: 78px 0 88px;
}

.race-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;

    padding: 8px 14px;
    margin-bottom: 20px;

    border: 1px solid rgba(255, 255, 255, 0.28);
    border-radius: 999px;

    background: rgba(255, 255, 255, 0.12);

    box-shadow:
        0 8px 25px rgba(7, 35, 65, 0.1),
        inset 0 1px 0 rgba(255, 255, 255, 0.1);

    backdrop-filter: blur(12px);

    color: #fff;

    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.45px;
    text-transform: uppercase;
}

.race-hero h1 {
    max-width: 1000px;

    margin: 0 auto;

    color: #fff;

    font-size: clamp(42px, 6vw, 72px);
    line-height: 0.98;
    letter-spacing: -3px;
    font-weight: 800;

    text-wrap: balance;

    text-shadow: 0 7px 30px rgba(9, 45, 76, 0.2);
}


.race-hero-discount {
    display: inline-flex;
    align-items: center;
    gap: 10px;

    max-width: 100%;
    margin-top: 24px;
    padding: 11px 16px;

    border: 1px solid rgba(255, 255, 255, 0.35);
    border-radius: 999px;

    background: rgba(255, 255, 255, 0.16);

    box-shadow: 0 8px 25px rgba(7, 35, 65, 0.14);

    backdrop-filter: blur(12px);

    color: #fff;

    font-size: 14px;
    line-height: 1.35;
    text-decoration: none;

    transition:
        background-color 0.2s ease,
        transform 0.2s ease;
}

.race-hero-discount:hover {
    background: rgba(255, 255, 255, 0.26);

    transform: translateY(-1px);
}

.race-hero-discount strong {
    font-weight: 800;
}

.race-hero-discount svg {
    flex-shrink: 0;
}

.race-discount-section {
    scroll-margin-top: 90px;
}

/* =========================================================
   SUMMARY
   ========================================================= */

.race-summary {
    position: relative;
    z-index: 5;
    margin-top: -42px;
}

.race-summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 20px;
}

.race-summary-card {
    --tone: linear-gradient(135deg, #52a9df, #1769a8);

    position: relative;
    display: flex;
    align-items: center;
    gap: 16px;
    min-width: 0;
    overflow: hidden;
    padding: 26px 20px 22px;
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 10px 25px rgba(18, 61, 114, 0.1);
    isolation: isolate;
    transition:
        transform 0.35s ease,
        box-shadow 0.35s ease;
}

.race-summary-card:nth-child(2) {
    --tone: linear-gradient(135deg, #6477b6, #652283);
}

.race-summary-card:nth-child(3) {
    --tone: linear-gradient(135deg, #8d276f, #d94c9a);
}

.race-summary-card:nth-child(4) {
    --tone: linear-gradient(135deg, #b02758, #e02132);
}

/* Franja superior con el color de cada dato */
.race-summary-card::after {
    position: absolute;
    top: 0;
    right: 0;
    left: 0;
    height: 5px;
    content: '';
    background: var(--tone);
}

/* Degradado del hover (el de la card de eventos) */
.race-summary-card::before,
.race-location-card::before,
.distance-card::before {
    position: absolute;
    inset: 0;
    z-index: -1;
    content: '';
    background: linear-gradient(180deg, #249edb 0%, #1769a8 25%, #6753b7 57%, #d94c9a 100%);
    opacity: 0;
    transition: opacity 0.45s ease;
}

.race-summary-card:hover,
.race-location-card:hover,
.distance-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 22px 42px rgba(18, 61, 114, 0.19);
}

.race-summary-card:hover::before,
.race-location-card:hover::before,
.distance-card:hover::before {
    opacity: 1;
}

.race-summary-card > svg {
    flex-shrink: 0;
    width: 62px;
    height: 62px;
    padding: 16px;
    border-radius: 19px;
    background: var(--tone);
    box-shadow: 0 12px 24px rgba(18, 61, 114, 0.22);
    color: #fff;
    transition: transform 0.35s ease;
}

.race-summary-card:hover > svg {
    transform: rotate(-6deg) scale(1.08);
}

.race-summary-card div {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}

.race-summary-card span {
    color: #5d7594;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    transition: color 0.35s ease;
}

.race-summary-card strong {
    color: #123d72;
    font-size: 17px;
    font-weight: 800;
    line-height: 1.25;
    overflow-wrap: anywhere;
    transition: color 0.35s ease;
}

.race-summary-card:hover span,
.race-summary-card:hover strong {
    color: #fff;
}

/* =========================================================
   SECTIONS
   ========================================================= */

.race-section {
    position: relative;
    padding: 80px 0;
    background: #f8fafc;
}

.race-section-light {
    overflow: hidden;
    background: linear-gradient(115deg, #f5fbff 0%, #ffffff 52%, #fff6fb 100%);
}

.race-section-light::after {
    position: absolute;
    right: -220px;
    bottom: -260px;
    width: 800px;
    height: 800px;
    content: '';
    background: url('/images/diseno-diagonal.svg') center / contain no-repeat;
    opacity: 0.06;
    pointer-events: none;
}

.race-section > .race-container {
    position: relative;
    z-index: 1;
}

.race-section-heading {
    max-width: 900px;
    margin: 0 auto 36px;
    text-align: center;
}

.race-section-kicker {
    display: block;
    margin-bottom: 8px;
    color: #249edb;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.race-section-heading h2 {
    width: fit-content;
    margin: 0 auto;
    padding-bottom: 0.1em;
    background: var(--landing-gradient-logo);
    background-clip: text;
    -webkit-background-clip: text;
    color: transparent;
    font-size: clamp(42px, 5vw, 60px);
    line-height: 1.08;
    letter-spacing: -1.5px;
    font-weight: 800;
    text-wrap: balance;
}

.race-section-heading p {
    max-width: 650px;
    margin: 8px auto 0;
    color: #5d7594;
    font-size: 16px;
    line-height: 1.6;
}

/* =========================================================
   DETAILS
   ========================================================= */

.race-details-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.45fr) minmax(300px, 0.8fr);
    gap: 20px;
}

.race-description-card,
.race-location-card,
.race-extra-card {
    position: relative;
    overflow: hidden;
    padding: 36px 32px;
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 10px 25px rgba(18, 61, 114, 0.1);
}

.race-description-card::after,
.race-extra-card::after {
    position: absolute;
    top: 0;
    right: 0;
    left: 0;
    height: 5px;
    content: '';
    background: var(--landing-gradient-logo);
}

.race-description-card h3,
.race-location-card h3,
.race-extra-card h3 {
    margin: 0 0 14px;
    color: #123d72;
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -0.5px;
}

.race-description,
.race-extra-card div {
    color: #4a617d;
    font-size: 16px;
    line-height: 1.7;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.race-empty {
    margin: 0;
    color: #5d7594;
    line-height: 1.65;
}

.race-location-card {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 28px;
    background: linear-gradient(#123d72 0%, #12558c 65%, #1769a8 100%);
    color: #fff;
    isolation: isolate;
    transition:
        transform 0.35s ease,
        box-shadow 0.35s ease;
}

.race-location-icon,
.distance-icon,
.registration-icon,
.results-icon {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 72px;
    height: 72px;
    border: 1px solid rgba(255, 255, 255, 0.28);
    border-radius: 22px;
    background: rgba(255, 255, 255, 0.16);
    box-shadow: 0 12px 24px rgba(7, 35, 65, 0.2);
    color: #fff;
    backdrop-filter: blur(8px);
}

.race-location-icon svg,
.distance-icon svg,
.registration-icon svg,
.results-icon svg {
    width: 34px;
    height: 34px;
}

.race-location-card h3 {
    margin-bottom: 8px;
    color: #fff;
}

.race-location-card p {
    margin: 3px 0 0;
    color: rgba(255, 255, 255, 0.9);
    font-size: 16px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

/* =========================================================
   DISTANCES
   ========================================================= */

.distance-grid {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 20px;
}

.distance-card {
    position: relative;
    display: flex;
    flex: 1 1 360px;
    flex-direction: column;
    max-width: 630px;
    min-width: 0;
    overflow: hidden;
    padding: 30px 28px;
    border-radius: 20px;
    background: linear-gradient(#123d72 0%, #12558c 65%, #1769a8 100%);
    box-shadow: 0 10px 25px rgba(18, 61, 114, 0.1);
    color: #fff;
    isolation: isolate;
    transition:
        transform 0.35s ease,
        box-shadow 0.35s ease;
}

.distance-card-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.distance-capacity {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.93);
    color: #1769a8;
    font-size: 13px;
    font-weight: 800;
}

.distance-card h3 {
    margin: 22px 0 0;
    color: #fff;
    font-size: 40px;
    font-weight: 800;
    letter-spacing: -1.2px;
    line-height: 1.05;
    overflow-wrap: anywhere;
}

.distance-start {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-top: 10px;
    color: rgba(255, 255, 255, 0.9);
    font-size: 15px;
}

.distance-prices,
.distance-inclusions,
.distance-categories {
    margin-top: 22px;
    padding-top: 20px;
    border-top: 1px solid rgba(255, 255, 255, 0.22);
}

.distance-prices h4,
.distance-inclusions h4,
.distance-categories h4 {
    margin: 0 0 12px;
    color: #fff;
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    opacity: 0.9;
}

.price-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 14px 16px;
    border: 1px solid rgba(255, 255, 255, 0.22);
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.13);
}

.price-row + .price-row {
    margin-top: 10px;
}

.price-row > div {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}

.price-name {
    color: #fff;
    font-size: 16px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.price-row span {
    color: rgba(255, 255, 255, 0.85);
    font-size: 13px;
    line-height: 1.4;
}

.price-row .price-value {
    color: #fff;
    font-size: 24px;
    font-weight: 800;
    white-space: nowrap;
}

.distance-inclusions ul {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 10px 16px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.distance-inclusions li {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    font-size: 15px;
    line-height: 1.4;
}

.distance-inclusions li > svg {
    flex-shrink: 0;
    width: 22px;
    height: 22px;
    padding: 4px;
    border-radius: 50%;
    background: #fff;
    color: #1769a8;
    stroke-width: 3;
}

.distance-inclusions li span {
    display: flex;
    flex-direction: column;
    gap: 1px;
}

.distance-inclusions li small {
    color: rgba(255, 255, 255, 0.85);
    font-size: 13px;
}

.category-list {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.category-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 12px;
    border: 1px solid rgba(255, 255, 255, 0.26);
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.14);
    color: #fff;
    font-size: 13px;
    font-weight: 700;
}

.category-tag small {
    color: rgba(255, 255, 255, 0.88);
    font-size: 12px;
    font-weight: 500;
}

/* El botón queda al fondo aunque las cards tengan distinto contenido */
.distance-button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 52px;
    margin-top: auto;
    padding: 0 18px;
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 10px 24px rgba(7, 35, 65, 0.2);
    color: #1769a8;
    font-size: 16px;
    font-weight: 800;
    text-decoration: none;
    transition: transform 0.2s ease;
}

.distance-button:hover {
    transform: translateY(-2px);
}

.distance-card > :has(+ .distance-button) {
    margin-bottom: 24px;
}

/* =========================================================
   REGISTRATION (cintilla como Resultados / Próximamente)
   ========================================================= */

.registration-card,
.results-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: 28px;
    overflow: hidden;
    padding: 48px 56px;
    border-radius: 24px;
    background: linear-gradient(110deg, #249edb 0%, #1769a8 28%, #6753b7 62%, #d94c9a 100%);
    box-shadow: 0 16px 35px rgba(23, 43, 77, 0.15);
    color: #fff;
}

.registration-card::before,
.results-card::before,
.registration-card::after,
.results-card::after {
    position: absolute;
    content: '';
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.07);
    pointer-events: none;
}

.registration-card::before,
.results-card::before {
    top: -150px;
    right: 22%;
    width: 360px;
    height: 360px;
}

.registration-card::after,
.results-card::after {
    right: -100px;
    bottom: -180px;
    width: 420px;
    height: 420px;
}

.registration-icon,
.registration-content,
.results-icon,
.results-content {
    position: relative;
    z-index: 1;
}

.registration-content {
    display: flex;
    flex: 1;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
}

.registration-content .race-section-kicker {
    width: 100%;
    margin-bottom: -16px;
}

.registration-content .race-section-kicker,
.results-content .race-section-kicker {
    color: rgba(255, 255, 255, 0.85);
}

.registration-content h2,
.results-content h2 {
    margin: 0;
    color: #fff;
    font-size: clamp(30px, 3.4vw, 44px);
    font-weight: 800;
    letter-spacing: -1.2px;
    line-height: 1.08;
}

.registration-dates {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
}

.registration-dates div {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 18px 24px;
    border: 1px solid rgba(255, 255, 255, 0.28);
    border-radius: 18px;
    background: rgba(255, 255, 255, 0.14);
    backdrop-filter: blur(8px);
}

.registration-dates span {
    color: rgba(255, 255, 255, 0.88);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.6px;
    text-transform: uppercase;
}

.registration-dates strong {
    color: #fff;
    font-size: 18px;
    font-weight: 800;
}

/* =========================================================
   GALLERY
   ========================================================= */

.race-gallery-grid {
    display: grid;

    grid-template-columns: repeat(4, 1fr);

    gap: 18px;
}

.race-gallery-item {
    position: relative;

    height: 260px;

    overflow: hidden;

    border: 0;
    border-radius: 20px;

    background: #e5edf4;

    box-shadow: 0 10px 25px rgba(18, 61, 114, 0.1);
}

.race-gallery-button {
    display: block;

    width: 100%;

    padding: 0;

    appearance: none;

    cursor: pointer;

    text-align: left;

    font: inherit;

    transition:
        transform 0.25s ease,
        box-shadow 0.25s ease;
}

.race-gallery-button:hover {
    transform: translateY(-3px);

    box-shadow:
        0 15px 35px rgba(23, 43, 77, 0.11);
}

.race-gallery-button:focus-visible {
    outline: 3px solid rgba(36, 158, 219, 0.35);
    outline-offset: 3px;
}

.race-gallery-item::after {
    content: '';

    position: absolute;
    inset: 0;

    pointer-events: none;

    background:
        linear-gradient(
            180deg,
            transparent 55%,
            rgba(23, 43, 77, 0.16)
        );
}

.race-gallery-item img,
.race-gallery-item video {
    width: 100%;
    height: 100%;

    display: block;

    object-fit: cover;
}

.race-gallery-item img {
    transition:
        transform 0.4s ease,
        filter 0.4s ease;
}

.race-gallery-button:hover img {
    transform: scale(1.06);

    filter: saturate(1.06);
}

.race-gallery-item video {
    background: #0f172a;
}

.race-gallery-overlay {
    position: absolute;
    inset: 0;

    z-index: 2;

    display: flex;
    align-items: center;
    justify-content: center;

    color: #fff;

    opacity: 0;

    transition: opacity 0.25s ease;

    pointer-events: none;
}

.race-gallery-overlay svg {
    width: 46px;
    height: 46px;

    padding: 11px;

    border: 1px solid rgba(255, 255, 255, 0.2);
    border-radius: 50%;

    background: rgba(18, 85, 140, 0.35);

    backdrop-filter: blur(8px);

    box-shadow:
        0 8px 25px rgba(0, 0, 0, 0.15);
}

.race-gallery-button:hover .race-gallery-overlay {
    opacity: 1;
}


/* =========================================================
   LIGHTBOX
   ========================================================= */

.race-gallery-lightbox {
    position: fixed;
    inset: 0;

    z-index: 99999;

    display: flex;
    align-items: center;
    justify-content: center;

    padding: 35px;

    background: rgba(8, 25, 42, 0.92);

    backdrop-filter: blur(8px);
}

.race-lightbox-content {
    position: relative;

    max-width: min(1100px, 90vw);
    max-height: 88vh;

    display: flex;
    align-items: center;
    justify-content: center;
}

.race-lightbox-content img,
.race-lightbox-content video {
    display: block;

    max-width: 100%;
    max-height: 82vh;

    object-fit: contain;

    border-radius: 8px;

    box-shadow:
        0 25px 80px rgba(0, 0, 0, 0.35);
}

.race-lightbox-content video {
    background: #000;
}

.race-lightbox-counter {
    position: absolute;

    left: 50%;
    bottom: -32px;

    transform: translateX(-50%);

    padding: 5px 10px;

    border-radius: 999px;

    background: rgba(255, 255, 255, 0.1);

    color: rgba(255, 255, 255, 0.8);

    font-size: 11px;
    font-weight: 700;

    white-space: nowrap;
}

.race-lightbox-close,
.race-lightbox-arrow {
    position: absolute;

    z-index: 3;

    display: flex;
    align-items: center;
    justify-content: center;

    width: 45px;
    height: 45px;

    padding: 0;

    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: 50%;

    background: rgba(255, 255, 255, 0.1);

    color: #fff;

    cursor: pointer;

    backdrop-filter: blur(8px);

    transition:
        background 0.2s ease,
        transform 0.2s ease;
}

.race-lightbox-close:hover,
.race-lightbox-arrow:hover {
    background: rgba(255, 255, 255, 0.2);

    transform: scale(1.05);
}

.race-lightbox-close {
    top: 22px;
    right: 22px;
}

.race-lightbox-arrow-left {
    left: 24px;
    top: 50%;

    transform: translateY(-50%);
}

.race-lightbox-arrow-right {
    right: 24px;
    top: 50%;

    transform: translateY(-50%);
}

.race-lightbox-arrow-left:hover,
.race-lightbox-arrow-right:hover {
    transform: translateY(-50%) scale(1.05);
}

.race-lightbox-close:focus-visible,
.race-lightbox-arrow:focus-visible {
    outline: 3px solid rgba(255, 255, 255, 0.35);
    outline-offset: 3px;
}


/* =========================================================
   RESULTS
   ========================================================= */

.results-content {
    flex: 1;
}

.results-content p {
    margin: 8px 0 0;
    color: rgba(255, 255, 255, 0.92);
    font-size: 16px;
}

.results-button {
    position: relative;
    z-index: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 52px;
    padding: 0 24px;
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 10px 24px rgba(7, 35, 65, 0.2);
    color: #1769a8;
    font-size: 16px;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
    transition: transform 0.2s ease;
}

.results-button:hover {
    transform: translateY(-2px);
}

/* =========================================================
   EXTRA
   ========================================================= */

.race-extra-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr));
    gap: 20px;
}

/* =========================================================
   CTA
   ========================================================= */

.race-cta {
    position: relative;
    overflow: hidden;
    padding: 80px 0;
    background: linear-gradient(135deg, #239ad7 0%, #7752b3 50%, #d757a1 100%);
}

.race-cta::before,
.race-cta::after {
    position: absolute;
    content: '';
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.08);
    pointer-events: none;
}

.race-cta::before {
    top: -220px;
    right: -120px;
    width: 420px;
    height: 420px;
}

.race-cta::after {
    bottom: -180px;
    left: -150px;
    width: 340px;
    height: 340px;
}

.race-cta-content {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 28px;
    text-align: center;
}

.race-cta-content > div > span {
    color: rgba(255, 255, 255, 0.88);
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

.race-cta-content h2 {
    margin: 8px 0 10px;
    color: #fff;
    font-size: clamp(42px, 5vw, 60px);
    line-height: 1.05;
    letter-spacing: -1.5px;
    font-weight: 800;
}

.race-cta-content p {
    margin: 0;
    color: rgba(255, 255, 255, 0.92);
    font-size: 17px;
}

.race-cta-button,
.race-cta-status {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 56px;
    padding: 0 30px;
    border-radius: 999px;
    font-size: 17px;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
}

.race-cta-button {
    background: #fff;
    box-shadow: 0 14px 30px rgba(7, 35, 65, 0.22);
    color: #1769a8;
    transition: transform 0.2s ease;
}

.race-cta-button:hover {
    transform: translateY(-2px);
}

.race-cta-status {
    border: 1px solid rgba(255, 255, 255, 0.3);
    background: rgba(255, 255, 255, 0.16);
    color: #fff;
    backdrop-filter: blur(8px);
}

@media (prefers-reduced-motion: reduce) {
    .race-summary-card,
    .race-summary-card::before,
    .race-summary-card > svg,
    .race-location-card,
    .race-location-card::before,
    .distance-card,
    .distance-card::before {
        transition: none;
    }
}

/* =========================================================
   RESPONSIVE
   ========================================================= */

@media (max-width: 1100px) {
    .race-summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .race-gallery-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 850px) {
    .registration-card,
    .results-card {
        align-items: flex-start;
        flex-direction: column;
        padding: 36px 24px;
    }

    .registration-content {
        flex-direction: column;
        align-items: flex-start;
        width: 100%;
    }

    .registration-dates {
        width: 100%;
    }

    .registration-dates div {
        flex: 1 1 180px;
    }

    .race-hero {
        min-height: 480px;
    }

    .race-hero-content {
        padding: 70px 0 85px;
    }

    .race-details-grid {
        grid-template-columns: 1fr;
    }

    .results-button {
        width: 100%;

        justify-content: center;
    }

    .race-lightbox-arrow-left {
        left: 12px;
    }

    .race-lightbox-arrow-right {
        right: 12px;
    }
}

@media (max-width: 620px) {
    .race-section,
    .race-cta {
        padding: 56px 0;
    }

    .race-summary-grid {
        gap: 12px;
    }

    .race-summary-card {
        flex-direction: column;
        align-items: flex-start;
        padding: 22px 16px 18px;
        border-radius: 18px;
    }

    .race-summary-card > svg {
        width: 54px;
        height: 54px;
        padding: 14px;
    }

    .race-summary-card strong {
        font-size: 16px;
    }

    .race-description-card,
    .race-location-card,
    .race-extra-card,
    .distance-card {
        padding: 28px 20px;
    }

    .distance-card {
        flex-basis: 100%;
    }

    .race-gallery-item {
        height: 170px;
        border-radius: 16px;
    }

    .race-container {
        width: min(100% - 28px, 1180px);
    }

    .race-hero {
        min-height: 580px;
    }

    .race-hero-content {
        padding: 62px 0 85px;
    }

    .race-hero h1 {
        font-size: 42px;
        letter-spacing: -1.8px;
    }

    .race-summary {
        margin-top: -28px;
    }

    .race-section-heading {
        margin-bottom: 24px;
    }

    .race-gallery-grid {
        grid-template-columns: 1fr 1fr;

        gap: 7px;
    }

    .race-cta-button {
        width: 100%;
    }

    .race-gallery-lightbox {
        padding: 15px;
    }

    .race-lightbox-close {
        top: 15px;
        right: 15px;
    }

    .race-lightbox-arrow {
        width: 40px;
        height: 40px;
    }

    .race-lightbox-arrow-left {
        left: 8px;
    }

    .race-lightbox-arrow-right {
        right: 8px;
    }

    .race-lightbox-content {
        max-width: 94vw;
    }

    .race-lightbox-content img,
    .race-lightbox-content video {
        max-width: 94vw;
        max-height: 78vh;
    }
}
</style>
