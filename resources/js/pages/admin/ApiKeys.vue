<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { toast } from 'vue-sonner';
import AdminTabs from '@/components/AdminTabs.vue';
import InputError from '@/components/InputError.vue';
import { revoke, store } from '@/routes/admin/api-keys';

type ApiKeyRow = {
    id: number;
    name: string;
    lastFour: string;
    createdAt: string;
    createdBy: string | null;
    lastUsedAt: string | null;
    revokedAt: string | null;
};

// Lo que manda el servidor una sola vez, al generar (ver ApiKeyController::store).
type NewKey = { id: number; name: string; key: string };

defineProps<{ keys: ApiKeyRow[]; endpoint: string }>();

const keep = { preserveScroll: true, preserveState: true };

const dateTime = new Intl.DateTimeFormat('es-AR', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'America/Argentina/Buenos_Aires',
});
const when = (iso: string) => dateTime.format(new Date(iso));

// — Generar —
const form = useForm({ name: '' });
// Solo vive en esta pestaña: al recargar o salir, la clave ya no se puede ver.
const created = ref<NewKey | null>(null);
const panel = ref<HTMLElement | null>(null);

const generate = () =>
    form.post(store().url, {
        ...keep,
        onFlash: async (flash) => {
            const key = (flash as { apiKey?: NewKey }).apiKey;

            if (!key) {
                return;
            }

            created.value = key;
            form.reset();

            // En una columna el panel queda debajo de la lista: hay que llevarlo a
            // la vista, o la clave que hay que copiar no se ve.
            if (window.matchMedia('(max-width: 1023px)').matches) {
                await nextTick();
                panel.value?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start',
                });
            }
        },
    });

const copy = async (text: string, what: string) => {
    try {
        await navigator.clipboard.writeText(text);
        toast.success(`${what} copiada.`);
    } catch {
        toast.error('No se pudo copiar: selecciónala y cópiala a mano.');
    }
};

const done = () => (created.value = null);

// — Revocar: pide un segundo click sobre el mismo botón —
const pendingRevoke = ref<number | null>(null);
let pendingTimer: ReturnType<typeof setTimeout> | undefined;

const revokeKey = (key: ApiKeyRow) => {
    if (pendingRevoke.value !== key.id) {
        pendingRevoke.value = key.id;
        clearTimeout(pendingTimer);
        pendingTimer = setTimeout(() => (pendingRevoke.value = null), 3000);

        return;
    }

    pendingRevoke.value = null;

    if (created.value?.id === key.id) {
        created.value = null;
    }

    router.patch(revoke(key.id).url, {}, keep);
};
</script>

<template>
    <Head title="Admin · Claves de la API" />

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
                Claves de la API
            </h1>
            <p class="m-0 max-w-[720px] text-[17px] text-bd-muted">
                Cada app que consulta la API del dólar (MiBilletera, por
                ejemplo) usa su propia clave. Si una se filtra o deja de usarse,
                revócala: la API la rechaza al instante y el resto sigue
                funcionando.
            </p>
        </div>

        <AdminTabs />

        <div class="grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_380px]">
            <section class="flex min-w-0 flex-col gap-3">
                <p
                    v-if="!keys.length"
                    class="m-0 rounded border border-dashed border-bd-divider p-6 text-center text-bd-muted"
                >
                    Todavía no hay claves. Genera la primera con el panel.
                </p>

                <!-- Escritorio: tabla -->
                <table v-if="keys.length" class="table max-md:hidden">
                    <thead>
                        <tr>
                            <th>App</th>
                            <th>Creada</th>
                            <th>Último uso</th>
                            <th>Estado</th>
                            <th class="w-[110px]">
                                <span class="sr-only">Acciones</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="key in keys"
                            :key="key.id"
                            :class="{
                                'text-bd-muted': key.revokedAt,
                                'bg-bd-hover': created?.id === key.id,
                            }"
                        >
                            <td>
                                <div class="text-[15px] font-semibold">
                                    {{ key.name }}
                                </div>
                                <div
                                    class="font-mono text-xs text-bd-muted"
                                    :title="`Termina en ${key.lastFour}`"
                                >
                                    bd_…{{ key.lastFour }}
                                </div>
                            </td>
                            <td class="text-[13px]">
                                {{ when(key.createdAt) }}
                                <div
                                    v-if="key.createdBy"
                                    class="text-xs text-bd-muted"
                                >
                                    por {{ key.createdBy }}
                                </div>
                            </td>
                            <td class="text-[13px]">
                                {{
                                    key.lastUsedAt
                                        ? when(key.lastUsedAt)
                                        : 'Nunca'
                                }}
                            </td>
                            <td>
                                <span
                                    v-if="key.revokedAt"
                                    class="tag tag-neutral"
                                    :title="`Revocada el ${when(key.revokedAt)}`"
                                    >Revocada</span
                                >
                                <span v-else class="tag tag-accent"
                                    >Vigente</span
                                >
                            </td>
                            <td>
                                <div class="flex justify-end">
                                    <button
                                        v-if="!key.revokedAt"
                                        type="button"
                                        class="btn btn-secondary h-8 text-[13px] text-bd-accent-2-700"
                                        :class="{
                                            'bg-bd-accent-2! text-white!':
                                                pendingRevoke === key.id,
                                        }"
                                        :aria-label="`Revocar la clave de ${key.name} que termina en ${key.lastFour}`"
                                        @click="revokeKey(key)"
                                    >
                                        {{
                                            pendingRevoke === key.id
                                                ? '¿Seguro?'
                                                : 'Revocar'
                                        }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <!-- Celular: una tarjeta por clave -->
                <article
                    v-for="key in keys"
                    :key="key.id"
                    class="flex flex-col gap-3 rounded border border-bd-divider p-4 md:hidden"
                    :class="{
                        'text-bd-muted': key.revokedAt,
                        'bg-bd-hover': created?.id === key.id,
                    }"
                >
                    <div class="flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <div
                                class="text-[15px] font-semibold wrap-anywhere"
                            >
                                {{ key.name }}
                            </div>
                            <div class="font-mono text-xs text-bd-muted">
                                bd_…{{ key.lastFour }}
                            </div>
                        </div>
                        <span v-if="key.revokedAt" class="tag tag-neutral"
                            >Revocada</span
                        >
                        <span v-else class="tag tag-accent">Vigente</span>
                    </div>
                    <dl class="m-0 grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <dt class="text-bd-muted">Creada</dt>
                            <dd class="m-0">{{ when(key.createdAt) }}</dd>
                        </div>
                        <div>
                            <dt class="text-bd-muted">Último uso</dt>
                            <dd class="m-0">
                                {{
                                    key.lastUsedAt
                                        ? when(key.lastUsedAt)
                                        : 'Nunca'
                                }}
                            </dd>
                        </div>
                    </dl>
                    <div
                        v-if="!key.revokedAt"
                        class="flex border-t border-bd-divider pt-3"
                    >
                        <button
                            type="button"
                            class="btn btn-secondary ml-auto h-10 text-bd-accent-2-700"
                            :class="{
                                'bg-bd-accent-2! text-white!':
                                    pendingRevoke === key.id,
                            }"
                            @click="revokeKey(key)"
                        >
                            <i class="ph-duotone ph-prohibit" />
                            {{
                                pendingRevoke === key.id
                                    ? '¿Seguro?'
                                    : 'Revocar'
                            }}
                        </button>
                    </div>
                </article>
            </section>

            <aside
                ref="panel"
                class="flex min-w-0 scroll-mt-4 flex-col gap-4 rounded bg-bd-surface p-[26px] lg:sticky lg:top-6"
            >
                <!-- Recién generada: se muestra una sola vez -->
                <template v-if="created">
                    <h3 class="m-0 text-[25px]">
                        Clave de «{{ created.name }}»
                    </h3>
                    <p
                        class="m-0 flex gap-2 rounded bg-bd-bg p-3 text-[13px]"
                        role="alert"
                    >
                        <i
                            class="ph-duotone ph-warning flex-none text-lg text-bd-accent-2-700"
                        />
                        <span>
                            <strong>Cópiala ahora.</strong> Solo se guarda una
                            huella: no se puede volver a ver. Si la pierdes,
                            revócala y genera otra.
                        </span>
                    </p>
                    <div class="field">
                        <label for="new-key">Clave</label>
                        <div class="flex gap-2">
                            <input
                                id="new-key"
                                :value="created.key"
                                readonly
                                class="input min-w-0 flex-1 font-mono text-[13px]"
                                data-test="new-api-key"
                                @focus="
                                    ($event.target as HTMLInputElement).select()
                                "
                            />
                            <button
                                type="button"
                                class="btn btn-primary flex-none"
                                @click="copy(created.key, 'Clave')"
                            >
                                <i class="ph-duotone ph-copy" />
                                Copiar
                            </button>
                        </div>
                    </div>
                    <div class="field">
                        <label>En el .env de la app</label>
                        <div class="flex gap-2">
                            <code
                                class="min-w-0 flex-1 rounded bg-bd-bg px-3 py-2 font-mono text-xs wrap-anywhere"
                                >BAMBUDEV_API_KEY={{ created.key }}</code
                            >
                            <button
                                type="button"
                                class="btn btn-secondary btn-icon size-9 flex-none self-start"
                                aria-label="Copiar la línea del .env"
                                @click="
                                    copy(
                                        `BAMBUDEV_API_KEY=${created.key}`,
                                        'Línea',
                                    )
                                "
                            >
                                <i class="ph-duotone ph-copy" />
                            </button>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn btn-secondary"
                        @click="done"
                    >
                        <i class="ph-duotone ph-check" />
                        Listo, ya la guardé
                    </button>
                </template>

                <form
                    v-else
                    class="flex flex-col gap-4"
                    @submit.prevent="generate"
                >
                    <h3 class="m-0 text-[25px]">Nueva clave</h3>
                    <div class="field">
                        <label for="key-name">¿Para qué app es?</label>
                        <input
                            id="key-name"
                            v-model="form.name"
                            class="input"
                            placeholder="ej. mibilletera"
                            maxlength="40"
                            autocomplete="off"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <button
                        type="submit"
                        class="btn btn-primary"
                        :disabled="form.processing || !form.name.trim()"
                    >
                        <i class="ph-duotone ph-key" />
                        Generar clave
                    </button>
                </form>

                <div
                    class="flex flex-col gap-1.5 border-t border-bd-divider pt-4 text-[13px] text-bd-muted"
                >
                    <span class="font-semibold text-bd-text">Cómo se usa</span>
                    <span>
                        En el header <code class="font-mono">X-Api-Key</code> de
                        cada consulta a
                        <code class="font-mono wrap-anywhere">{{
                            endpoint
                        }}</code
                        >, desde el servidor de la app (nunca desde el
                        navegador).
                    </span>
                </div>
            </aside>
        </div>
    </div>
</template>
