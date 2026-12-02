<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ExternalLink, Save } from 'lucide-vue-next';

import AboutForm from '@/components/admin/AboutForm.vue';
import type { AboutImageForm } from '@/components/admin/AboutForm.vue';
import admin from '@/routes/admin';

interface AboutPage {
    id: number;
    title: string | null;
    text: string | null;
    hashtag: string | null;
    images: { id: number; image: string; sort_order: number }[];
}

const props = defineProps<{
    page: AboutPage;
}>();

const form = useForm({
    about_title: props.page.title ?? '',
    about_text: props.page.text ?? '',
    about_hashtag: props.page.hashtag ?? '',
    about_images: (props.page.images ?? []).map(
        (image, index): AboutImageForm => ({
            id: image.id,
            image: image.image,
            file: null,
            preview: `/storage/${image.image}`,
            sort_order: image.sort_order ?? index,
            is_active: true,
            isNew: false,
        }),
    ),
});

const getError = (key: string): string | undefined =>
    (form.errors as Record<string, string | undefined>)[key];

const getFieldClass = (key: string): string =>
    getError(key) ? 'admin-form-input has-error' : 'admin-form-input';

const submit = (): void => {
    form
        .transform((data) => ({ ...data, _method: 'PUT' }))
        .post(admin.about.update().url, {
            forceFormData: true,
            preserveScroll: true,
        });
};

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Panel',
                href: admin.dashboard(),
            },
            {
                title: 'Página Acerca',
                href: admin.about.edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Página Acerca" />

    <div class="admin-page">
        <header class="admin-page-header">
            <div>
                <p class="admin-page-eyebrow">Sitio web</p>

                <h1 class="admin-page-title">Página Acerca</h1>

                <p class="admin-page-subtitle">
                    La historia de Sonríe Corriendo que se muestra en
                    Inicio, después de Rutas.
                </p>
            </div>

            <div class="admin-page-header-actions">
                <a
                    href="/#nosotros"
                    target="_blank"
                    rel="noopener"
                    class="admin-btn admin-btn-secondary"
                >
                    <ExternalLink :size="14" />
                    Ver página
                </a>
            </div>
        </header>

        <form class="about-card" @submit.prevent="submit">
            <AboutForm
                :form="form"
                :get-error="getError"
                :get-field-class="getFieldClass"
            />

            <div class="about-actions">
                <button
                    type="submit"
                    class="admin-btn admin-btn-primary"
                    :disabled="form.processing"
                >
                    <Save :size="14" />
                    {{ form.processing ? 'Guardando...' : 'Guardar cambios' }}
                </button>
            </div>
        </form>
    </div>
</template>

<style scoped>
.admin-page {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.about-card {
    padding: 24px;
    border: 1px solid var(--sc-page-border);
    border-radius: 14px;
    background: var(--sc-page-surface, #fff);
}

.about-actions {
    display: flex;
    justify-content: flex-end;
    padding-top: 18px;
    border-top: 1px solid var(--sc-page-border);
}

@media (max-width: 700px) {
    .about-card {
        padding: 18px;
    }

    .about-actions .admin-btn {
        justify-content: center;
        width: 100%;
    }
}
</style>
