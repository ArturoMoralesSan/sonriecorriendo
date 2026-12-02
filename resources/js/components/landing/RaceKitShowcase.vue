<script setup lang="ts">
/**
 * "Qué incluye tu inscripción" + "Al terminar · Kit de recuperación".
 *
 * Las inclusiones vienen por distancia; aquí se juntan: lo que está en
 * todas las distancias sale una vez y lo que no, con "Solo 10K".
 */
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Check } from 'lucide-vue-next';
import { computed } from 'vue';

import { kitIcon } from '@/lib/kitIcons';
import { vReveal } from '@/lib/reveal';

interface ShowcaseItem {
    name: string;
    description?: string | null;
    icon?: string | null;
    image?: string | null;
}

const props = withDefaults(
    defineProps<{
        inclusions: (ShowcaseItem & { distance: string })[];
        recovery: ShowcaseItem[];
        /** Nombres de todas las distancias de la carrera. */
        distances: string[];
        /** En la página principal: carrera a la que pertenece. */
        race?: { name: string; slug: string; status?: string } | null;
    }>(),
    { race: null },
);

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

const ctaLabel = computed(() =>
    props.race?.status === 'registration_open' ? 'Inscríbete' : 'Ver carrera',
);
</script>

<template>
    <section v-if="hasContent" id="que-incluye" class="kit-showcase">
        <div class="kit-container">
            <!-- QUÉ INCLUYE -->
            <template v-if="grouped.length">
                <div v-reveal class="kit-heading">
                    <span v-if="race" class="kit-kicker">{{ race.name }}</span>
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
                            <component :is="kitIcon(item.icon) ?? Check" :size="26" />
                        </span>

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
                                :size="22"
                            />
                        </span>

                        <span class="kit-recovery-name">
                            <strong>{{ item.name }}</strong>
                            <small v-if="item.description">{{ item.description }}</small>
                        </span>
                    </li>
                </ul>
            </div>

            <div v-if="race" class="kit-cta">
                <Link :href="`/carreras/${race.slug}`" class="kit-cta-button">
                    {{ ctaLabel }}
                    <ArrowRight :size="18" />
                </Link>
            </div>
        </div>
    </section>
</template>

<style scoped>
.kit-showcase {
    padding: 90px 0;
    background:
        radial-gradient(circle at 100% 0%, rgba(217, 76, 154, 0.07), transparent 40%),
        radial-gradient(circle at 0% 100%, rgba(36, 158, 219, 0.08), transparent 40%),
        #f8fafc;
    color: #172b4d;
}

.kit-container {
    width: min(1180px, calc(100% - 40px));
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
    font-size: clamp(30px, 4vw, 44px);
    font-weight: 800;
    letter-spacing: -1.5px;
    line-height: 1.05;
}

/* Tarjetas "Qué incluye" */
.kit-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 20px;
}

.kit-card {
    display: flex;
    flex-direction: column;
    gap: 16px;
    overflow: hidden;
    padding: 26px 24px;
    border: 1px solid #e2ebf2;
    border-radius: 24px;
    background: #fff;
    box-shadow: 0 18px 40px rgba(18, 85, 140, 0.07);
    transition:
        transform 0.25s ease,
        box-shadow 0.25s ease;
}

.kit-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 24px 50px rgba(18, 85, 140, 0.12);
}

.kit-card.has-photo {
    padding: 0 0 24px;
}

.kit-card.has-photo .kit-card-body {
    padding: 0 24px;
}

.kit-card-photo {
    aspect-ratio: 4 / 3;
    background: #eef4f8;
}

.kit-card-photo img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.kit-card-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 58px;
    height: 58px;
    border-radius: 18px;
    background: linear-gradient(135deg, #1769a8, #249edb);
    box-shadow: 0 12px 24px rgba(23, 105, 168, 0.25);
    color: #fff;
}

.kit-card:nth-child(3n + 2) .kit-card-icon {
    background: linear-gradient(135deg, #6753b7, #d94c9a);
    box-shadow: 0 12px 24px rgba(217, 76, 154, 0.25);
}

.kit-card:nth-child(3n + 3) .kit-card-icon {
    background: linear-gradient(135deg, #d94c9a, #f48bb0);
    box-shadow: 0 12px 24px rgba(244, 139, 176, 0.3);
}

.kit-badge {
    display: inline-block;
    margin-bottom: 8px;
    padding: 3px 10px;
    border-radius: 999px;
    background: #fdecf5;
    color: #b83a80;
    font-size: 11px;
    font-weight: 800;
}

.kit-card h3 {
    margin: 0;
    font-size: 19px;
    font-weight: 800;
    letter-spacing: -0.3px;
}

.kit-card p {
    margin: 8px 0 0;
    color: #64748b;
    font-size: 15px;
    line-height: 1.55;
}

/* Kit de recuperación */
.kit-recovery {
    display: grid;
    grid-template-columns: minmax(0, 0.8fr) minmax(0, 1.2fr);
    align-items: center;
    gap: 40px;
    margin-top: 60px;
    padding: 40px;
    border-radius: 28px;
    background: linear-gradient(115deg, #104b7d 0%, #1769a8 45%, #249edb 100%);
    box-shadow: 0 24px 54px rgba(18, 85, 140, 0.22);
    color: #fff;
}

.kit-recovery.is-first {
    margin-top: 0;
}

.kit-recovery .kit-kicker {
    color: #ffd1e8;
}

.kit-recovery-text p {
    margin: 12px 0 0;
    font-size: 17px;
    opacity: 0.9;
}

.kit-recovery-list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 12px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.kit-recovery-list li {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border: 1px solid rgba(255, 255, 255, 0.22);
    border-radius: 18px;
    background: rgba(255, 255, 255, 0.12);
    backdrop-filter: blur(8px);
}

.kit-recovery-visual {
    display: flex;
    flex: 0 0 44px;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    overflow: hidden;
    border-radius: 14px;
    background: #fff;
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
    min-width: 0;
}

.kit-recovery-name strong {
    font-size: 15px;
    font-weight: 800;
}

.kit-recovery-name small {
    font-size: 12px;
    opacity: 0.85;
}

/* CTA (página principal) */
.kit-cta {
    display: flex;
    justify-content: center;
    margin-top: 36px;
}

.kit-cta-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 14px 26px;
    border-radius: 999px;
    background: linear-gradient(110deg, #1769a8, #d94c9a);
    box-shadow: 0 14px 30px rgba(23, 105, 168, 0.25);
    color: #fff;
    font-size: 15px;
    font-weight: 800;
    text-decoration: none;
    transition: transform 0.2s ease;
}

.kit-cta-button:hover {
    transform: translateY(-2px);
}

@media (max-width: 900px) {
    .kit-showcase {
        padding: 64px 0;
    }

    .kit-recovery {
        grid-template-columns: minmax(0, 1fr);
        gap: 24px;
        padding: 28px 22px;
    }
}

@media (max-width: 520px) {
    .kit-container {
        width: calc(100% - 32px);
    }

    .kit-recovery-list {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
