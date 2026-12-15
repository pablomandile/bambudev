import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { open as openRoute, remember as rememberRoute } from '@/routes/apps';
import {
    home as updateHome,
    update as updatePreferences,
} from '@/routes/preferences';
import type { AppOpenMode, MicroApp, Wallpaper } from '@/types';

const RECENTS_KEY = 'bambudev.recents';
const WALLPAPER_KEY = 'bambudev.wallpaper';
const GENERIC_ICONS_KEY = 'bambudev.genericIcons';
const HOME_HIDDEN_KEY = 'bambudev.homeHidden';
const MAX_RECENTS = 4;
const DEFAULT_WALLPAPER: Wallpaper = 'esterilla';

const readLocal = <T>(key: string, fallback: T): T => {
    try {
        const raw = localStorage.getItem(key);

        return raw ? (JSON.parse(raw) as T) : fallback;
    } catch {
        return fallback;
    }
};

const writeLocal = (key: string, value: unknown) => {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Sin almacenamiento (modo privado): la preferencia dura lo que la pestaña.
    }
};

// Estado compartido entre páginas: los invitados guardan todo en el navegador.
const guestRecents = ref<string[]>([]);
const guestWallpaper = ref<Wallpaper>(DEFAULT_WALLPAPER);
const guestGenericIcons = ref(true);
const guestHomeHidden = ref<string[]>([]);
// Cambios ya mostrados pero que el servidor todavía no confirmó.
const pendingHome = ref<Record<string, boolean>>({});
const pendingWallpaper = ref<Wallpaper | null>(null);
const pendingAppOpen = ref<AppOpenMode | null>(null);
const openId = ref<string | null>(null);
let hydrated = false;

/**
 * Preferencias del portal (fondo, iconos genéricos y recientes) y apertura de
 * apps. Con sesión se guardan en el perfil; sin sesión, en localStorage.
 */
export function usePortal() {
    const page = usePage();

    if (!hydrated && typeof window !== 'undefined') {
        hydrated = true;
        guestRecents.value = readLocal<string[]>(RECENTS_KEY, []);
        guestWallpaper.value = readLocal<Wallpaper>(
            WALLPAPER_KEY,
            DEFAULT_WALLPAPER,
        );
        guestGenericIcons.value = readLocal<boolean>(GENERIC_ICONS_KEY, true);
        guestHomeHidden.value = readLocal<string[]>(HOME_HIDDEN_KEY, []);
    }

    const isGuest = computed(() => !page.props.auth.user);

    const recents = computed<string[]>(() =>
        isGuest.value ? guestRecents.value : (page.props.recents ?? []),
    );

    const wallpaper = computed<Wallpaper>(() =>
        isGuest.value
            ? guestWallpaper.value
            : (pendingWallpaper.value ??
              page.props.wallpaper ??
              DEFAULT_WALLPAPER),
    );

    function setWallpaper(value: Wallpaper) {
        if (isGuest.value) {
            guestWallpaper.value = value;
            writeLocal(WALLPAPER_KEY, value);

            return;
        }

        pendingWallpaper.value = value;

        router.patch(
            updatePreferences().url,
            { wallpaper: value },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['wallpaper'],
                onFinish: () => (pendingWallpaper.value = null),
            },
        );
    }

    // Iconos genéricos (los del catálogo) o el logo propio de cada app.
    const genericIcons = computed<boolean>(() =>
        isGuest.value
            ? guestGenericIcons.value
            : (page.props.genericIcons ?? false),
    );

    function setGenericIcons(value: boolean) {
        if (isGuest.value) {
            guestGenericIcons.value = value;
            writeLocal(GENERIC_ICONS_KEY, value);

            return;
        }

        router.patch(
            updatePreferences().url,
            { generic_icons: value },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['genericIcons'],
            },
        );
    }

    // Inicio personalizado: se guardan las apps que la persona sacó.
    const homeHidden = computed<string[]>(() =>
        isGuest.value ? guestHomeHidden.value : (page.props.homeHidden ?? []),
    );

    function isOnHome(app: MicroApp): boolean {
        return pendingHome.value[app.id] ?? !homeHidden.value.includes(app.id);
    }

    function setOnHome(app: MicroApp, onHome: boolean) {
        if (isGuest.value) {
            guestHomeHidden.value = [
                ...guestHomeHidden.value.filter((id) => id !== app.id),
                ...(onHome ? [] : [app.id]),
            ];
            writeLocal(HOME_HIDDEN_KEY, guestHomeHidden.value);

            return;
        }

        pendingHome.value = { ...pendingHome.value, [app.id]: onHome };

        router.patch(
            updateHome(app.id).url,
            { on_home: onHome },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['homeHidden'],
                onFinish: () => {
                    const { [app.id]: _, ...rest } = pendingHome.value;
                    pendingHome.value = rest;
                },
            },
        );
    }

    function rememberGuestRecent(id: string) {
        guestRecents.value = [
            id,
            ...guestRecents.value.filter((r) => r !== id),
        ].slice(0, MAX_RECENTS);
        writeLocal(RECENTS_KEY, guestRecents.value);
    }

    /** Muestra la tarjeta de confirmación de la app. */
    function showApp(app: MicroApp) {
        openId.value = app.id;
    }

    function closeApp() {
        openId.value = null;
    }

    /** Lleva al usuario al destino de la app (y la anota en recientes). */
    function launch(app: MicroApp) {
        if (isGuest.value) {
            rememberGuestRecent(app.id);
        }

        closeApp();
        router.post(openRoute(app.id).url, {}, { preserveScroll: true });
    }

    // — Cómo abren las apps —
    const appOpen = computed<AppOpenMode>(
        () =>
            pendingAppOpen.value ??
            (isGuest.value ? null : page.props.appOpen) ??
            'new_tab',
    );

    function setAppOpen(value: AppOpenMode) {
        pendingAppOpen.value = value;

        router.patch(
            updatePreferences().url,
            { app_open: value },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['appOpen'],
                onFinish: () => (pendingAppOpen.value = null),
            },
        );
    }

    /**
     * Lo que pasa al hacer clic en una app. Por defecto se abre directo en una
     * pestaña nueva; con "preguntar" (o si todavía no tiene destino, para
     * mostrar el "Muy pronto") aparece la tarjeta de confirmación.
     */
    function openApp(app: MicroApp) {
        if (appOpen.value === 'ask' || !app.hasTarget || !app.target) {
            showApp(app);

            return;
        }

        // En el mismo clic: si se hace después de una request, el navegador lo
        // trata como popup y lo bloquea.
        window.open(app.target, '_blank', 'noopener');

        // Los invitados guardan sus recientes en el navegador, pero el POST va
        // igual: anota la apertura para las estadísticas de Admin.
        if (isGuest.value) {
            rememberGuestRecent(app.id);
        }

        router.post(
            rememberRoute(app.id).url,
            {},
            { preserveScroll: true, preserveState: true, only: ['recents'] },
        );
    }

    return {
        isGuest,
        recents,
        wallpaper,
        setWallpaper,
        genericIcons,
        setGenericIcons,
        appOpen,
        setAppOpen,
        openApp,
        isOnHome,
        setOnHome,
        openId,
        showApp,
        closeApp,
        launch,
    };
}
