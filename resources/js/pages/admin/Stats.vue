<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AdminTabs from '@/components/AdminTabs.vue';
import AppTile from '@/components/AppTile.vue';
import UsageChart from '@/components/UsageChart.vue';
import type { DailyStat } from '@/components/UsageChart.vue';
import { useAppearance } from '@/composables/useAppearance';
import { index as stats } from '@/routes/admin/stats';

type AppRow = {
    id: string;
    name: string;
    icon: string;
    hue: number;
    logo: string | null;
    visible: boolean;
    adminOnly: boolean;
    opens: number;
    users: number;
    guestOpens: number;
    lastOpenedAt: string | null;
};

type UserRow = {
    id: number;
    name: string;
    email: string;
    isAdmin: boolean;
    createdAt: string | null;
    lastOpenedAt: string | null;
    opens: number;
    apps: number;
};

const props = defineProps<{
    days: number;
    periods: number[];
    totals: {
        users: number;
        newUsers: number;
        activeUsers: number;
        opens: number;
        guestOpens: number;
    };
    daily: DailyStat[];
    apps: AppRow[];
    users: {
        data: UserRow[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

const { resolvedAppearance } = useAppearance();
const dark = computed(() => resolvedAppearance.value === 'dark');

// — Período: recarga todo y mantiene lo de antes a media luz mientras llega —
const loading = ref(false);

const setPeriod = (days: number) =>
    router.get(
        stats({ query: { dias: days } }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        },
    );

// — Formatos —
const count = (n: number) => n.toLocaleString('es-AR');

const dateTime = new Intl.DateTimeFormat('es-AR', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'America/Argentina/Buenos_Aires',
});
const dateOnly = new Intl.DateTimeFormat('es-AR', {
    dateStyle: 'medium',
    timeZone: 'America/Argentina/Buenos_Aires',
});
const dayLabel = new Intl.DateTimeFormat('es-AR', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});
const when = (iso: string | null) =>
    iso ? dateTime.format(new Date(iso)) : '—';
const since = (iso: string | null) =>
    iso ? dateOnly.format(new Date(iso)) : '—';

const tiles = computed(() => [
    {
        label: 'Aperturas',
        value: props.totals.opens,
        note: props.totals.guestOpens
            ? `${count(props.totals.guestOpens)} de invitados`
            : 'Ninguna de invitados',
    },
    {
        label: 'Usuarios activos',
        value: props.totals.activeUsers,
        note: 'Abrieron al menos una app',
    },
    {
        label: 'Altas',
        value: props.totals.newUsers,
        note: 'Cuentas nuevas',
    },
    {
        label: 'Usuarios registrados',
        value: props.totals.users,
        note: 'En total, desde el inicio',
    },
]);

const maxOpens = computed(() => Math.max(1, ...props.apps.map((a) => a.opens)));
const share = (n: number) => `${(n / maxOpens.value) * 100}%`;

// La tabla por día, del más reciente al más viejo.
const dailyDesc = computed(() => [...props.daily].reverse());
</script>

<template>
    <Head title="Admin · Estadísticas" />

    <div
        class="mx-auto flex w-full max-w-[1240px] flex-col gap-9 px-4 pt-10 pb-28 sm:px-10 sm:pt-12"
    >
        <div>
            <div class="mb-3 flex items-center gap-2">
                <span class="tag tag-accent-2">Área administrativa</span>
                <span class="text-[13px] whitespace-nowrap text-bd-muted"
                    >Solo tú ves esto</span
                >
            </div>
            <h1 class="mb-2 text-[40px] tracking-[-0.03em] sm:text-5xl">
                Estadísticas
            </h1>
            <p class="m-0 max-w-[720px] text-[17px] text-bd-muted">
                Cuánto se usa el portal: qué apps se abren, quién las abre y
                cuántas cuentas nuevas llegan. Los días se cuentan en hora de
                Argentina.
            </p>
        </div>

        <AdminTabs />

        <!-- Período: un solo control, arriba de todo lo que filtra -->
        <div
            class="inline-flex w-fit rounded border border-bd-divider p-0.5"
            role="radiogroup"
            aria-label="Período"
        >
            <button
                v-for="p in periods"
                :key="p"
                type="button"
                role="radio"
                :aria-checked="p === days"
                class="rounded-[3px] px-3 py-1.5 text-sm whitespace-nowrap"
                :class="
                    p === days
                        ? 'bg-bd-text font-semibold text-bd-bg'
                        : 'text-bd-muted hover:bg-bd-hover hover:text-bd-text'
                "
                @click="p !== days && setPeriod(p)"
            >
                <span class="max-sm:sr-only">Últimos </span>{{ p }} días
            </button>
        </div>

        <div
            class="flex flex-col gap-9 transition-opacity"
            :class="{ 'opacity-50': loading }"
            :aria-busy="loading"
        >
            <!-- KPIs -->
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div
                    v-for="t in tiles"
                    :key="t.label"
                    class="flex min-w-0 flex-col gap-1 rounded border border-bd-divider p-4"
                >
                    <span class="text-[13px] text-bd-muted">{{ t.label }}</span>
                    <span
                        class="text-[32px] leading-tight font-semibold tracking-[-0.02em]"
                        >{{ count(t.value) }}</span
                    >
                    <span class="text-xs text-bd-muted">{{ t.note }}</span>
                </div>
            </div>

            <!-- Por día -->
            <section class="flex flex-col gap-4">
                <h2 class="m-0 text-xl">
                    Aperturas y usuarios activos por día
                </h2>
                <UsageChart :daily="daily" />

                <details class="text-sm">
                    <summary class="cursor-pointer text-bd-muted">
                        Ver los datos por día
                    </summary>
                    <div class="mt-3 max-h-80 overflow-y-auto">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Día</th>
                                    <th class="text-right">Aperturas</th>
                                    <th class="text-right">Activos</th>
                                    <th class="text-right">Altas</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="d in dailyDesc" :key="d.date">
                                    <td class="whitespace-nowrap">
                                        {{
                                            dayLabel.format(
                                                new Date(`${d.date}T00:00:00Z`),
                                            )
                                        }}
                                    </td>
                                    <td class="text-right tabular-nums">
                                        {{ count(d.opens) }}
                                    </td>
                                    <td class="text-right tabular-nums">
                                        {{ count(d.activeUsers) }}
                                    </td>
                                    <td class="text-right tabular-nums">
                                        {{ count(d.newUsers) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </details>
            </section>

            <!-- Apps -->
            <section class="flex flex-col gap-4">
                <div>
                    <h2 class="m-0 mb-1 text-xl">Aperturas por app</h2>
                    <p class="m-0 text-sm text-bd-muted">
                        Todas las apps, también las que nadie abrió en el
                        período. La última apertura es de siempre.
                    </p>
                </div>

                <table class="table max-md:hidden">
                    <thead>
                        <tr>
                            <th>App</th>
                            <th class="w-[34%]">Aperturas</th>
                            <th class="text-right">Usuarios</th>
                            <th class="text-right">Invitados</th>
                            <th>Última apertura</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="app in apps" :key="app.id">
                            <td>
                                <div class="flex items-center gap-3">
                                    <AppTile
                                        :icon="app.icon"
                                        :hue="app.hue"
                                        :logo="app.logo"
                                        :size="32"
                                        :dark="dark"
                                    />
                                    <span class="font-semibold">
                                        {{ app.name }}
                                        <i
                                            v-if="!app.visible"
                                            class="ph-duotone ph-eye-slash align-middle text-bd-muted"
                                            title="Oculta: no está en el Inicio"
                                        />
                                        <i
                                            v-if="app.adminOnly"
                                            class="ph-duotone ph-lock-simple align-middle text-bd-muted"
                                            title="Solo admins"
                                        />
                                    </span>
                                </div>
                            </td>
                            <td>
                                <div class="flex items-center gap-3">
                                    <span
                                        class="w-10 text-right font-semibold tabular-nums"
                                        >{{ count(app.opens) }}</span
                                    >
                                    <span
                                        class="h-2 flex-1 rounded-full bg-bd-surface"
                                        aria-hidden="true"
                                    >
                                        <span
                                            class="block h-full rounded-full bg-bd-accent"
                                            :style="{ width: share(app.opens) }"
                                        />
                                    </span>
                                </div>
                            </td>
                            <td class="text-right tabular-nums">
                                {{ count(app.users) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ count(app.guestOpens) }}
                            </td>
                            <td class="whitespace-nowrap text-bd-muted">
                                {{ when(app.lastOpenedAt) }}
                            </td>
                        </tr>
                    </tbody>
                </table>

                <!-- Mobile: una tarjeta por app -->
                <div class="flex min-w-0 flex-col gap-3 md:hidden">
                    <article
                        v-for="app in apps"
                        :key="app.id"
                        class="flex flex-col gap-3 rounded border border-bd-divider p-4"
                    >
                        <div class="flex items-center gap-3">
                            <AppTile
                                :icon="app.icon"
                                :hue="app.hue"
                                :logo="app.logo"
                                :size="36"
                                :dark="dark"
                            />
                            <div
                                class="min-w-0 flex-1 font-semibold wrap-anywhere"
                            >
                                {{ app.name }}
                                <i
                                    v-if="!app.visible"
                                    class="ph-duotone ph-eye-slash align-middle text-bd-muted"
                                    title="Oculta: no está en el Inicio"
                                />
                                <i
                                    v-if="app.adminOnly"
                                    class="ph-duotone ph-lock-simple align-middle text-bd-muted"
                                    title="Solo admins"
                                />
                            </div>
                            <span class="text-xl font-semibold">{{
                                count(app.opens)
                            }}</span>
                        </div>
                        <span
                            class="h-2 rounded-full bg-bd-surface"
                            aria-hidden="true"
                        >
                            <span
                                class="block h-full rounded-full bg-bd-accent"
                                :style="{ width: share(app.opens) }"
                            />
                        </span>
                        <dl
                            class="m-0 grid grid-cols-2 gap-x-4 gap-y-1 text-[13px]"
                        >
                            <dt class="text-bd-muted">Usuarios</dt>
                            <dd class="m-0 text-right">
                                {{ count(app.users) }}
                            </dd>
                            <dt class="text-bd-muted">Invitados</dt>
                            <dd class="m-0 text-right">
                                {{ count(app.guestOpens) }}
                            </dd>
                            <dt class="text-bd-muted">Última apertura</dt>
                            <dd class="m-0 text-right">
                                {{ when(app.lastOpenedAt) }}
                            </dd>
                        </dl>
                    </article>
                </div>
            </section>

            <!-- Usuarios -->
            <section class="flex flex-col gap-4">
                <div>
                    <h2 class="m-0 mb-1 text-xl">Actividad por usuario</h2>
                    <p class="m-0 text-sm text-bd-muted">
                        Primero quienes abrieron una app hace menos. Las
                        aperturas y las apps son del período; la última apertura
                        es de siempre.
                    </p>
                </div>

                <table class="table max-md:hidden">
                    <thead>
                        <tr>
                            <th>Usuario</th>
                            <th>Alta</th>
                            <th>Última apertura</th>
                            <th class="text-right">Aperturas</th>
                            <th class="text-right">Apps</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="user in users.data" :key="user.id">
                            <td class="min-w-0">
                                <div class="font-semibold">
                                    {{ user.name }}
                                    <span
                                        v-if="user.isAdmin"
                                        class="tag tag-neutral ml-1 align-middle"
                                        >Admin</span
                                    >
                                </div>
                                <div class="text-xs break-all text-bd-muted">
                                    {{ user.email }}
                                </div>
                            </td>
                            <td class="whitespace-nowrap text-bd-muted">
                                {{ since(user.createdAt) }}
                            </td>
                            <td class="whitespace-nowrap text-bd-muted">
                                {{ when(user.lastOpenedAt) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ count(user.opens) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ count(user.apps) }}
                            </td>
                        </tr>
                    </tbody>
                </table>

                <!-- Mobile: una tarjeta por usuario -->
                <div class="flex min-w-0 flex-col gap-3 md:hidden">
                    <article
                        v-for="user in users.data"
                        :key="user.id"
                        class="flex flex-col gap-2 rounded border border-bd-divider p-4"
                    >
                        <div class="min-w-0">
                            <div class="font-semibold wrap-anywhere">
                                {{ user.name }}
                                <span
                                    v-if="user.isAdmin"
                                    class="tag tag-neutral ml-1 align-middle"
                                    >Admin</span
                                >
                            </div>
                            <div class="text-xs break-all text-bd-muted">
                                {{ user.email }}
                            </div>
                        </div>
                        <dl
                            class="m-0 grid grid-cols-2 gap-x-4 gap-y-1 text-[13px]"
                        >
                            <dt class="text-bd-muted">Aperturas</dt>
                            <dd class="m-0 text-right">
                                {{ count(user.opens) }}
                            </dd>
                            <dt class="text-bd-muted">Apps</dt>
                            <dd class="m-0 text-right">
                                {{ count(user.apps) }}
                            </dd>
                            <dt class="text-bd-muted">Última apertura</dt>
                            <dd class="m-0 text-right">
                                {{ when(user.lastOpenedAt) }}
                            </dd>
                            <dt class="text-bd-muted">Alta</dt>
                            <dd class="m-0 text-right">
                                {{ since(user.createdAt) }}
                            </dd>
                        </dl>
                    </article>
                </div>

                <nav
                    v-if="users.last_page > 1"
                    class="flex items-center justify-between gap-3 text-sm"
                    aria-label="Páginas de usuarios"
                >
                    <span class="text-bd-muted">
                        {{ users.from }}–{{ users.to }} de
                        {{ count(users.total) }}
                    </span>
                    <div class="flex gap-2">
                        <Link
                            v-if="users.prev_page_url"
                            :href="users.prev_page_url"
                            preserve-scroll
                            :only="['users']"
                            class="btn btn-secondary"
                        >
                            <i class="ph-duotone ph-caret-left" /> Anterior
                        </Link>
                        <Link
                            v-if="users.next_page_url"
                            :href="users.next_page_url"
                            preserve-scroll
                            :only="['users']"
                            class="btn btn-secondary"
                        >
                            Siguiente <i class="ph-duotone ph-caret-right" />
                        </Link>
                    </div>
                </nav>
            </section>
        </div>
    </div>
</template>
