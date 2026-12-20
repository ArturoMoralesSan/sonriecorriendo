<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    BriefcaseBusiness,
    Edit,
    Globe,
    Plus,
    Search,
    Trash2,
} from 'lucide-vue-next';
import Swal from 'sweetalert2';
import { ref } from 'vue';

import DataTable from '@/components/admin/DataTable.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import admin from '@/routes/admin';

interface Collaborator {
    id: number;
    name: string;
    image: string;
    website: string;
    is_active: boolean;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface CollaboratorsPagination {
    data: Collaborator[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
}

const props = defineProps<{
    collaborators: CollaboratorsPagination;
    filters: {
        search?: string;
    };
}>();

const search = ref(props.filters?.search ?? '');

const submitSearch = (): void => {
    router.get(
        admin.collaborators.index().url,
        {
            search: search.value || undefined,
        },
        {
            preserveState: true,
            replace: true,
        },
    );
};

const deleteCollaborator = async (
    collaborator: Collaborator,
): Promise<void> => {
    const result = await Swal.fire({
        title: '¿Eliminar colaborador?',
        text: `Se eliminará el colaborador "${collaborator.name}". Esta acción no se puede deshacer.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true,
        focusCancel: true,
    });

    if (!result.isConfirmed) {
        return;
    }

    router.delete(
        admin.collaborators.destroy(collaborator.id).url,
        {
            preserveScroll: true,

            onSuccess: () => {
                Swal.fire({
                    title: 'Eliminado',
                    text: 'El colaborador se eliminó correctamente.',
                    icon: 'success',
                    timer: 1800,
                    showConfirmButton: false,
                });
            },

            onError: () => {
                Swal.fire({
                    title: 'Error',
                    text: 'No se pudo eliminar el colaborador.',
                    icon: 'error',
                    confirmButtonText: 'Aceptar',
                });
            },
        },
    );
};

const formatWebsite = (
    website: string,
): string => {
    return website
        .replace(/^https?:\/\//, '')
        .replace(/\/$/, '');
};

const defineStatusClass = (
    isActive: boolean,
): string => {
    return isActive
        ? 'status-badge status-active'
        : 'status-badge status-inactive';
};

const defineStatusLabel = (
    isActive: boolean,
): string => {
    return isActive
        ? 'Activo'
        : 'Inactivo';
};

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Panel',
                href: admin.dashboard(),
            },
            {
                title: 'Colaboradores',
                href: admin.collaborators.index(),
            },
        ],
    },
});

/* =========================================================
   COLUMNS
========================================================= */

const columns = [
    {
        key: 'collaborator',
        label: 'Colaborador',
    },
    {
        key: 'website',
        label: 'Enlace',
    },
    {
        key: 'status',
        label: 'Estado',
    },
];

/* =========================================================
   ACTIONS
========================================================= */

const actions = [
    {
        key: 'edit',
        label: 'Editar',
        icon: Edit,
        class: 'action-btn-edit',
        href: (
            collaborator: Record<string, any>,
        ): string =>
            admin.collaborators.edit(collaborator.id).url,
    },
    {
        key: 'delete',
        label: 'Eliminar',
        icon: Trash2,
        class: 'action-btn-delete',
        onClick: (
            collaborator: Record<string, any>,
        ): void => {
            deleteCollaborator(collaborator as Collaborator);
        },
    },
];
</script>

<template>
    <Head title="Colaboradores" />

    <div class="admin-page">
        <!-- =================================================
             HEADER
        ================================================== -->

        <PageHeader
            eyebrow="Evento"
            title="Colaboradores"
            subtitle="Empresas que participan en el evento, como fotografía."
            :actions="[
                {
                    label: 'Nuevo colaborador',
                    href: admin.collaborators.create().url,
                    icon: Plus,
                    variant: 'primary',
                },
            ]"
        />

        <!-- =================================================
             TABLE
        ================================================== -->

        <DataTable
            :columns="columns"
            :pagination="collaborators"
            :actions="actions"
            :search="search"
            search-placeholder="Buscar colaborador..."
            counter-label="colaboradores"
            empty-title="No hay colaboradores"
            :empty-description="
                search
                    ? 'No se encontraron colaboradores con ese término de búsqueda.'
                    : 'Todavía no has registrado ningún colaborador.'
            "
            :search-icon="Search"
            :empty-icon="BriefcaseBusiness"
            @update:search="search = $event"
            @search="submitSearch"
        >
            <!-- =================================================
                 COLABORADOR
            ================================================== -->

            <template #cell-collaborator="{ row }">
                <div class="payment-method-cell">
                    <div
                        class="payment-method-icon collaborator-logo"
                    >
                        <img
                            :src="`/storage/${row.image}`"
                            :alt="`Logo de ${row.name}`"
                        />
                    </div>

                    <div class="payment-method-info">
                        <strong>
                            {{ row.name }}
                        </strong>

                        <span>
                            ID: {{ row.id }}
                        </span>
                    </div>
                </div>
            </template>

            <!-- =================================================
                 ENLACE
            ================================================== -->

            <template #cell-website="{ row }">
                <a
                    :href="row.website"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="website-link"
                    @click.stop
                >
                    <Globe
                        :size="13"
                        :stroke-width="2"
                    />

                    {{
                        formatWebsite(
                            row.website,
                        )
                    }}
                </a>
            </template>

            <!-- =================================================
                 ESTADO
            ================================================== -->

            <template #cell-status="{ row }">
                <span
                    :class="
                        defineStatusClass(
                            row.is_active,
                        )
                    "
                >
                    {{
                        defineStatusLabel(
                            row.is_active,
                        )
                    }}
                </span>
            </template>
        </DataTable>
    </div>
</template>

<style scoped>
.collaborator-logo {
    overflow: hidden;
}

.collaborator-logo img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    border-radius: 8px;
}

.website-link {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    max-width: 190px;
    color: #1769a8;
    font-size: 11px;
    font-weight: 600;
    text-decoration: none;
}

.website-link:hover {
    text-decoration: underline;
}

</style>
