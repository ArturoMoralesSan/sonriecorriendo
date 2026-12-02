<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, Heart } from 'lucide-vue-next';
import { computed } from 'vue';

import LandingFooter from '@/components/landing/LandingFooter.vue';
import LandingHeader from '@/components/landing/LandingHeader.vue';
import AboutStory from '@/components/landing/AboutStory.vue';
import { vReveal } from '@/lib/reveal';

const props = defineProps<{
    page: {
        title: string | null;
        text: string | null;
        hashtag: string | null;
        images: { id: number; image: string }[];
    };
}>();

const DEFAULT_TITLE = '¿Quiénes somos?';

const hasContent = computed(
    () => !!props.page.text?.trim() || (props.page.images ?? []).length > 0,
);

const metaDescription = computed(() => {
    const text = props.page.text?.replace(/\s+/g, ' ').trim();

    return text
        ? text.slice(0, 155)
        : 'Conoce la historia de Sonríe Corriendo.';
});
</script>

<template>
    <Head title="Acerca de nosotros">
        <meta name="description" :content="metaDescription" />

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" />
        <link
            href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
            rel="stylesheet"
        />
    </Head>

    <div class="landing-page">
        <LandingHeader />

        <main>
            <section class="about-hero">
                <div class="about-hero-glow"></div>

                <div v-reveal class="about-container about-hero-content">
                    <span class="about-hero-kicker">
                        <Heart :size="14" />
                        Sonríe Corriendo
                    </span>

                    <h1>Acerca de nosotros</h1>

                    <p>
                        Conoce la historia detrás de cada kilómetro.
                    </p>
                </div>
            </section>

            <AboutStory
                v-if="hasContent"
                :title="page.title"
                :text="page.text"
                :hashtag="page.hashtag"
                :images="page.images"
                alt-name="Sonríe Corriendo"
                kicker="Nuestra historia"
                :default-title="DEFAULT_TITLE"
                section-id="nosotros"
            />

            <section v-else class="about-empty">
                <div class="about-container">
                    <p>Muy pronto te contaremos nuestra historia.</p>
                </div>
            </section>

            <section class="about-cta">
                <div v-reveal class="about-container about-cta-content">
                    <div>
                        <h2>¿Corremos juntos?</h2>
                        <p>Revisa los próximos eventos y asegura tu lugar.</p>
                    </div>

                    <Link href="/carreras" class="about-cta-button">
                        Ver eventos
                        <ArrowRight :size="18" />
                    </Link>
                </div>
            </section>
        </main>

        <LandingFooter />
    </div>
</template>

<style scoped>
.landing-page {
    width: 100%;
    min-height: 100vh;
    overflow-x: hidden;
    overflow-x: clip; /* recorta sin crear un segundo scroll vertical */
    background: #f8fafc;
    font-family: Inter, system-ui, sans-serif;
}

.about-container {
    width: min(1180px, calc(100% - 40px));
    margin: 0 auto;
}

/* Hero */
.about-hero {
    position: relative;
    overflow: hidden;
    padding: 110px 0 90px;
    background: linear-gradient(
        115deg,
        #104b7d 0%,
        #1769a8 36%,
        #249edb 66%,
        #6753b7 100%
    );
    color: #fff;
}

.about-hero-glow {
    position: absolute;
    inset: 0;
    background:
        radial-gradient(ellipse at 8% 90%, rgb(36 158 219 / 40%), transparent 45%),
        radial-gradient(ellipse at 92% 10%, rgb(217 76 154 / 40%), transparent 45%);
    pointer-events: none;
}

.about-hero-content {
    position: relative;
}

.about-hero-kicker {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 18px;
    padding: 8px 14px;
    border: 1px solid rgba(255, 255, 255, 0.28);
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.12);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.45px;
    text-transform: uppercase;
}

.about-hero h1 {
    max-width: 800px;
    margin: 0;
    font-size: clamp(40px, 6vw, 68px);
    font-weight: 800;
    letter-spacing: -2.5px;
    line-height: 1;
}

.about-hero p {
    max-width: 560px;
    margin: 18px 0 0;
    font-size: 18px;
    line-height: 1.6;
    opacity: 0.9;
}

/* Vacío */
.about-empty {
    padding: 80px 0;
    color: #64748b;
    font-size: 17px;
    text-align: center;
}

/* CTA */
.about-cta {
    padding: 0 0 90px;
    background: #fff;
}

.about-cta-content {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    padding: 34px 38px;
    border-radius: 26px;
    background: linear-gradient(110deg, #12558c, #1769a8 45%, #d94c9a);
    box-shadow: 0 22px 50px rgba(18, 85, 140, 0.22);
    color: #fff;
}

.about-cta h2 {
    margin: 0;
    font-size: clamp(24px, 3vw, 32px);
    font-weight: 800;
    letter-spacing: -1px;
}

.about-cta p {
    margin: 6px 0 0;
    opacity: 0.88;
}

.about-cta-button {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 8px;
    padding: 14px 24px;
    border-radius: 999px;
    background: #fff;
    color: #1769a8;
    font-size: 15px;
    font-weight: 800;
    text-decoration: none;
    transition: transform 0.2s ease;
}

.about-cta-button:hover {
    transform: translateY(-2px);
}

@media (max-width: 700px) {
    .about-hero {
        padding: 80px 0 64px;
    }

    .about-cta-content {
        flex-direction: column;
        align-items: flex-start;
        padding: 26px 22px;
    }
}

@media (max-width: 520px) {
    .about-container {
        width: calc(100% - 32px);
    }
}
</style>
