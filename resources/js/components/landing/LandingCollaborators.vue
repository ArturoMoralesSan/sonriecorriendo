<script setup lang="ts">
interface Collaborator {
    id: number;
    name: string;
    image: string;
    website: string;
}

defineProps<{
    collaborators: Collaborator[];
}>();
</script>

<!-- Comparte los estilos de tarjeta con LandingSponsors. -->
<template>
    <section
        v-if="collaborators.length"
        id="colaboradores"
        class="landing-sponsors-section"
    >
        <div class="landing-container">
            <div class="landing-section-header">
                <div>
                    <h2 class="landing-section-title">
                        Nuestros colaboradores
                    </h2>

                    <p class="landing-section-subtitle">
                        Empresas que hacen posible la experiencia.
                    </p>
                </div>
            </div>

            <div class="landing-sponsors-grid">
                <!-- Sin enlace se muestra solo el logo, sin clic. -->
                <component
                    :is="collaborator.website ? 'a' : 'div'"
                    v-for="collaborator in collaborators"
                    :key="collaborator.id"
                    :href="collaborator.website || undefined"
                    :target="collaborator.website ? '_blank' : undefined"
                    :rel="
                        collaborator.website ? 'noopener noreferrer' : undefined
                    "
                    class="landing-sponsor-card"
                >
                    <img
                        :src="`/storage/${collaborator.image}`"
                        :alt="collaborator.name"
                        class="landing-sponsor-logo"
                    />
                </component>
            </div>
        </div>
    </section>
</template>

<style scoped>
/* Evita que los logos muy anchos toquen el borde de la tarjeta. */
.landing-sponsor-logo {
    padding: 20px;
    box-sizing: border-box;
}
</style>
