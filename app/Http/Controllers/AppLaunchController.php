<?php

namespace App\Http\Controllers;

use App\Models\MicroApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class AppLaunchController extends Controller
{
    /**
     * Abre una app: la anota (estadísticas y recientes) y lleva al usuario a su destino.
     */
    public function __invoke(Request $request, MicroApp $microApp): Response|RedirectResponse
    {
        abort_unless($microApp->isAvailableTo($request->user()), 404);

        $url = $microApp->launchUrl();

        if ($url === null) {
            // Sin destino no hubo apertura: no cuenta para las estadísticas,
            // pero sigue apareciendo en los recientes, como siempre.
            $request->user()?->touchRecentApp($microApp);

            Inertia::flash('toast', ['type' => 'info', 'message' => "«{$microApp->name}» todavía está creciendo. Muy pronto vas a poder abrirla."]);

            return back();
        }

        $microApp->recordOpen($request->user());

        return $microApp->target_type === MicroApp::TARGET_INTERNAL
            ? redirect()->to($url)
            : Inertia::location($url);
    }

    /**
     * Solo anota la apertura. La usa el modo "pestaña nueva": la pestaña se abre
     * en el navegador, en el mismo clic, para que no la bloquee el anti-popups,
     * y acá queda registrada sin mover la pestaña del portal. Acepta invitados
     * para que sus aperturas también cuenten en las estadísticas.
     */
    public function remember(Request $request, MicroApp $microApp): RedirectResponse
    {
        abort_unless($microApp->isAvailableTo($request->user()), 404);

        if ($microApp->launchUrl() !== null) {
            $microApp->recordOpen($request->user());
        }

        return back();
    }
}
