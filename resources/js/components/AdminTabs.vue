<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { index as apiKeys } from '@/routes/admin/api-keys';
import { index as apps } from '@/routes/admin/apps';
import { index as stats } from '@/routes/admin/stats';

const { isCurrentUrl } = useCurrentUrl();

const tabs = [
    { label: 'Tus apps', icon: 'ph-squares-four', href: apps() },
    { label: 'Claves de la API', icon: 'ph-key', href: apiKeys() },
    { label: 'Estadísticas', icon: 'ph-chart-bar', href: stats() },
];
</script>

<template>
    <nav
        class="flex flex-wrap gap-1 border-b border-bd-divider"
        aria-label="Secciones del área administrativa"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.label"
            :href="tab.href"
            class="-mb-px inline-flex items-center gap-1.5 border-b-2 px-3 py-2 text-[15px]"
            :class="
                isCurrentUrl(tab.href)
                    ? 'border-bd-accent font-semibold text-bd-text'
                    : 'border-transparent text-bd-muted hover:text-bd-text'
            "
            :aria-current="isCurrentUrl(tab.href) ? 'page' : undefined"
        >
            <i class="ph-duotone text-lg" :class="tab.icon" />
            {{ tab.label }}
        </Link>
    </nav>
</template>
