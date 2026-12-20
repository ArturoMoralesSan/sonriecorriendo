<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import CollaboratorForm from '@/components/admin/CollaboratorForm.vue';
import admin from '@/routes/admin';
import collaborators from '@/routes/admin/collaborators';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Colaboradores', href: collaborators.index() },
            { title: 'Nuevo colaborador', href: collaborators.create() },
        ],
    },
});
</script>

<template>
    <Head title="Nuevo colaborador" />

    <CollaboratorForm />
</template>
