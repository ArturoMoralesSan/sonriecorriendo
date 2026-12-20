<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import CollaboratorForm from '@/components/admin/CollaboratorForm.vue';
import admin from '@/routes/admin';
import collaborators from '@/routes/admin/collaborators';

defineProps<{
    collaborator: {
        id: number;
        name: string;
        image: string;
        website: string;
        is_active: boolean;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Colaboradores', href: collaborators.index() },
            { title: 'Editar colaborador', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Editar ${collaborator.name}`" />

    <CollaboratorForm :collaborator="collaborator" />
</template>
