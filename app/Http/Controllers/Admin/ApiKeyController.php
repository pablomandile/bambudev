<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin › Claves de la API: generar una clave por app y revocarla si hace falta.
 */
class ApiKeyController extends Controller
{
    public function index(): Response
    {
        $keys = ApiKey::with('creator:id,name')
            // Las vigentes arriba; dentro de cada grupo, las más nuevas primero.
            ->orderByRaw('revoked_at is not null')
            ->latest()
            ->get()
            ->map(fn (ApiKey $key) => [
                'id' => $key->id,
                'name' => $key->name,
                'lastFour' => $key->last_four,
                'createdAt' => $key->created_at->toIso8601String(),
                'createdBy' => $key->creator?->name,
                'lastUsedAt' => $key->last_used_at?->toIso8601String(),
                'revokedAt' => $key->revoked_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/ApiKeys', [
            'keys' => $keys,
            'endpoint' => url('/api/v1'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', 'regex:/^[\pL\pN ._-]+$/u'],
        ], [
            'name.regex' => 'Usa solo letras, números, espacios, puntos, guiones o guiones bajos.',
        ]);

        [$key, $plain] = ApiKey::generate(trim($data['name']), $request->user());

        // La clave en claro viaja una sola vez, en el flash: no queda en las props
        // de la página ni en la base.
        Inertia::flash('apiKey', ['id' => $key->id, 'name' => $key->name, 'key' => $plain]);

        return back();
    }

    public function revoke(ApiKey $apiKey): RedirectResponse
    {
        $apiKey->revoke();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "La clave de «{$apiKey->name}» (…{$apiKey->last_four}) quedó revocada: desde ahora la API la rechaza.",
        ]);

        return back();
    }
}
