<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { computed, ref } from 'vue';

export type DailyStat = {
    date: string; // Y-m-d, día argentino
    opens: number;
    activeUsers: number;
    newUsers: number;
};

const props = defineProps<{ daily: DailyStat[] }>();

const box = ref<HTMLElement | null>(null);
const { width } = useElementSize(box);

const HEIGHT = 220;
const M = { top: 12, right: 8, bottom: 26, left: 34 };

const plotW = computed(() => Math.max(0, width.value - M.left - M.right));
const plotH = HEIGHT - M.top - M.bottom;
const band = computed(() =>
    props.daily.length ? plotW.value / props.daily.length : 0,
);
// Barras finas: nunca más de 24px, y 2px de aire entre vecinas.
const barW = computed(() => Math.max(1, Math.min(24, band.value - 2)));

// Escala única para las dos series: las dos son cantidades.
const maxValue = computed(() =>
    Math.max(0, ...props.daily.map((d) => Math.max(d.opens, d.activeUsers))),
);

const ticks = computed(() => {
    const max = maxValue.value;

    if (max <= 4) {
        return [0, 1, 2, 3, 4];
    }

    const raw = max / 4;
    const pow = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 5, 10].map((m) => m * pow).find((s) => s >= raw) ?? raw;

    return Array.from(
        { length: Math.ceil(max / step) + 1 },
        (_, i) => i * step,
    );
});
const top = computed(() => ticks.value[ticks.value.length - 1] || 1);

const y = (v: number) => M.top + plotH - (v / top.value) * plotH;
const cx = (i: number) => M.left + band.value * i + band.value / 2;

/** Columna con las esquinas de arriba redondeadas (4px) y la base recta. */
const barPath = (i: number, v: number) => {
    if (v <= 0) {
        return '';
    }

    const x = cx(i) - barW.value / 2;
    const yTop = y(v);
    const h = M.top + plotH - yTop;
    const r = Math.min(4, barW.value / 2, h);
    const w = barW.value;

    return `M${x},${yTop + h} V${yTop + r} Q${x},${yTop} ${x + r},${yTop} H${x + w - r} Q${x + w},${yTop} ${x + w},${yTop + r} V${yTop + h} Z`;
};

const line = computed(() =>
    props.daily
        .map((d, i) => `${i ? 'L' : 'M'}${cx(i)},${y(d.activeUsers)}`)
        .join(' '),
);

const shortDate = new Intl.DateTimeFormat('es-AR', {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});
const longDate = new Intl.DateTimeFormat('es-AR', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    timeZone: 'UTC',
});
const asDate = (iso: string) => new Date(`${iso}T00:00:00Z`);

// Las fechas del eje: tantas como entren sin pisarse (~64px cada una).
const xLabels = computed(() => {
    const n = props.daily.length;

    if (!n || !plotW.value) {
        return [];
    }

    const fit = Math.max(2, Math.floor(plotW.value / 64));
    const every = Math.max(1, Math.ceil(n / fit));

    return props.daily
        .map((d, i) => ({ i, text: shortDate.format(asDate(d.date)) }))
        .filter(({ i }) => (n - 1 - i) % every === 0);
});

const isEmpty = computed(() => maxValue.value === 0);

// — Hover y teclado: un día activo a la vez —
const active = ref<number | null>(null);
const activeDay = computed(() =>
    active.value === null ? null : props.daily[active.value],
);

const pick = (event: PointerEvent) => {
    const rect = box.value?.getBoundingClientRect();

    if (!rect || !band.value) {
        return;
    }

    const i = Math.floor((event.clientX - rect.left - M.left) / band.value);
    active.value = i >= 0 && i < props.daily.length ? i : null;
};

const step = (delta: number) => {
    const n = props.daily.length;
    active.value =
        active.value === null
            ? delta > 0
                ? 0
                : n - 1
            : Math.min(n - 1, Math.max(0, active.value + delta));
};

// El tooltip se apoya a la derecha del día, o a la izquierda si no entra.
const tooltipStyle = computed(() => {
    if (active.value === null) {
        return {};
    }

    const x = cx(active.value);
    const right = x > width.value * 0.6;

    return right
        ? { right: `${width.value - x + 12}px`, top: `${M.top}px` }
        : { left: `${x + 12}px`, top: `${M.top}px` };
});

const count = (n: number) => n.toLocaleString('es-AR');
</script>

<template>
    <div class="usage-chart flex flex-col gap-3">
        <!-- Leyenda: el rectángulo para las barras, el trazo para la línea -->
        <div
            class="flex flex-wrap items-center gap-x-5 gap-y-1 text-[13px] text-bd-muted"
        >
            <span class="inline-flex items-center gap-1.5">
                <span
                    class="inline-block size-2.5 rounded-[2px] bg-(--chart-opens)"
                />
                Aperturas
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span
                    class="inline-block h-0.5 w-4 rounded bg-(--chart-active)"
                />
                Usuarios activos
            </span>
        </div>

        <div
            ref="box"
            class="relative w-full touch-pan-y outline-none focus-visible:ring-2 focus-visible:ring-bd-accent"
            :style="{ height: `${HEIGHT}px` }"
            tabindex="0"
            role="group"
            aria-label="Gráfico de aperturas y usuarios activos por día. Usa las flechas para recorrer los días."
            @pointermove="pick"
            @pointerdown="pick"
            @pointerleave="active = null"
            @blur="active = null"
            @keydown.right.prevent="step(1)"
            @keydown.left.prevent="step(-1)"
            @keydown.home.prevent="active = 0"
            @keydown.end.prevent="active = daily.length - 1"
            @keydown.esc="active = null"
        >
            <svg
                v-if="width"
                :width="width"
                :height="HEIGHT"
                class="block overflow-visible"
                aria-hidden="true"
            >
                <!-- Grilla y eje Y -->
                <g>
                    <template v-for="t in ticks" :key="t">
                        <line
                            :x1="M.left"
                            :x2="width - M.right"
                            :y1="y(t)"
                            :y2="y(t)"
                            class="stroke-bd-divider"
                            stroke-width="1"
                            shape-rendering="crispEdges"
                        />
                        <text
                            :x="M.left - 8"
                            :y="y(t)"
                            text-anchor="end"
                            dominant-baseline="middle"
                            class="fill-bd-muted text-[11px] tabular-nums"
                        >
                            {{ count(t) }}
                        </text>
                    </template>
                </g>

                <!-- Día activo -->
                <rect
                    v-if="active !== null"
                    :x="M.left + band * active"
                    :y="M.top"
                    :width="band"
                    :height="plotH"
                    class="fill-bd-hover"
                />

                <!-- Aperturas -->
                <g class="fill-(--chart-opens)">
                    <path
                        v-for="(d, i) in daily"
                        :key="d.date"
                        :d="barPath(i, d.opens)"
                        :opacity="active === null || active === i ? 1 : 0.55"
                    />
                </g>

                <!-- Usuarios activos -->
                <path
                    :d="line"
                    fill="none"
                    class="stroke-(--chart-active)"
                    stroke-width="2"
                    stroke-linejoin="round"
                    stroke-linecap="round"
                />
                <circle
                    v-if="activeDay"
                    :cx="cx(active!)"
                    :cy="y(activeDay.activeUsers)"
                    r="4.5"
                    class="fill-(--chart-active) stroke-bd-bg"
                    stroke-width="2"
                />

                <!-- Eje X -->
                <text
                    v-for="l in xLabels"
                    :key="l.i"
                    :x="cx(l.i)"
                    :y="HEIGHT - 6"
                    text-anchor="middle"
                    class="fill-bd-muted text-[11px]"
                >
                    {{ l.text }}
                </text>
            </svg>

            <p
                v-if="isEmpty"
                class="absolute inset-x-0 top-1/3 m-0 px-6 text-center text-sm text-bd-muted"
            >
                Todavía no hay aperturas en este período.
            </p>

            <div
                v-if="activeDay"
                class="pointer-events-none absolute z-10 w-max min-w-40 rounded border border-bd-divider bg-bd-bg px-3 py-2 text-[13px] shadow-bd-md"
                :style="tooltipStyle"
                role="status"
            >
                <div class="mb-1.5 text-bd-muted first-letter:uppercase">
                    {{ longDate.format(asDate(activeDay.date)) }}
                </div>
                <div class="flex items-center gap-2">
                    <span class="h-0.5 w-3 rounded bg-(--chart-opens)" />
                    <strong class="tabular-nums">{{
                        count(activeDay.opens)
                    }}</strong>
                    <span class="text-bd-muted">aperturas</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="h-0.5 w-3 rounded bg-(--chart-active)" />
                    <strong class="tabular-nums">{{
                        count(activeDay.activeUsers)
                    }}</strong>
                    <span class="text-bd-muted">usuarios activos</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="w-3" />
                    <strong class="tabular-nums">{{
                        count(activeDay.newUsers)
                    }}</strong>
                    <span class="text-bd-muted">altas</span>
                </div>
            </div>
        </div>
    </div>
</template>

<style>
/* Validados con el script de dataviz contra el fondo de cada modo. */
.usage-chart {
    --chart-opens: #3b8a2e;
    --chart-active: #d6006c;
}

.dark .usage-chart {
    --chart-opens: #5cae46;
}
</style>
