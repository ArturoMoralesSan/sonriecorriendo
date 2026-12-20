<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import AboutStory from '@/components/landing/AboutStory.vue';
import LandingBenefits from '@/components/landing/LandingBenefits.vue';
import LandingClubs from '@/components/landing/LandingClubs.vue';
import LandingCollaborators from '@/components/landing/LandingCollaborators.vue';
import LandingCta from '@/components/landing/LandingCta.vue';
import LandingEvents from '@/components/landing/LandingEvents.vue';
import LandingFooter from '@/components/landing/LandingFooter.vue';
import LandingGallery from '@/components/landing/LandingGallery.vue';
import LandingHeader from '@/components/landing/LandingHeader.vue';
import LandingHero from '@/components/landing/LandingHero.vue';
import LandingPromos from '@/components/landing/LandingPromos.vue';
import LandingRoutes from '@/components/landing/LandingRoutes.vue';
import LandingShop from '@/components/landing/LandingShop.vue';
import LandingSponsors from '@/components/landing/LandingSponsors.vue';
import LandingWinners from '@/components/landing/LandingWinners.vue';
import RaceKitShowcase from '@/components/landing/RaceKitShowcase.vue';
import WhatsAppButton from '@/components/landing/WhatsAppButton.vue';

defineProps<{
    races: Array<any>;
    clubs: Array<any>;
    products: Array<any>;
    gallery: Array<any>;
    sponsors: Array<any>;
    collaborators: Array<any>;
    banners: Array<any>;
    promos: Array<any>;
    routes: Array<any>;
    winnerRace: any | null;
    about: {
        title: string | null;
        text: string | null;
        hashtag: string | null;
        images: { id: number; image: string }[];
    };
    featuredKit?: {
        race: { id: number; name: string; slug: string; status: string };
        distances: string[];
        inclusions: {
            name: string;
            description: string | null;
            icon: string | null;
            image: string | null;
            distance: string;
        }[];
        recovery: {
            name: string;
            description: string | null;
            icon: string | null;
            image: string | null;
        }[];
    } | null;
}>();
</script>

<template>
    <Head title="Sonríe Corriendo">
        <meta
            name="description"
            content="Encuentra carreras, inscríbete a eventos y vive la experiencia Sonríe Corriendo."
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
            <LandingHero class="landing-hero--home" :banners="banners" />

            <LandingBenefits />

            <LandingEvents
                :events="races"
                :show-all-link="true"
            />

            <!-- Avisos administrables (Banners > Avisos) -->
            <LandingPromos :promos="promos" />

            <!-- Promocional: lo destacado de la carrera activa -->
            <RaceKitShowcase
                v-if="featuredKit"
                :distances="featuredKit.distances"
                :inclusions="featuredKit.inclusions"
                :recovery="featuredKit.recovery"
            />

            <LandingRoutes
                :routes="routes"
                :map-only="true"
            />

            <AboutStory
                :title="about.title"
                :text="about.text"
                :hashtag="about.hashtag"
                :images="about.images"
                alt-name="Sonríe Corriendo"
                section-id="nosotros"
            />

            <LandingWinners
                :race="winnerRace"
            />

            <LandingGallery
                :gallery="gallery"
                :show-all-link="true"
            />

            <LandingShop
                :products="products"
                :show-all-link="true"
            />

            <LandingSponsors :sponsors="sponsors" />

            <LandingCollaborators :collaborators="collaborators" />

            <LandingClubs
                :clubs="clubs"
                :show-all-link="true"
            />

            <LandingCta />

            <WhatsAppButton
                phone="526181323209"
                message="Hola, quiero obtener información sobre una carrera."
            />
        </main>

        <LandingFooter />
    </div>
</template>
