<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La API propia es solo para las apps de bambudev: cada una manda su clave en el
 * header X-Api-Key. Las claves se generan y se revocan en Admin › Claves de la API.
 */
class RequireApiKey
{
    /** Atributo del request con la clave que entró, para el límite de consultas. */
    public const KEY_ATTRIBUTE = 'api_key';

    public function handle(Request $request, Closure $next): Response
    {
        $key = ApiKey::findActive((string) $request->header('X-Api-Key', ''));

        if ($key === null) {
            return response()->json(['message' => 'Falta la clave de la API o no es válida.'], 401);
        }

        $key->touchLastUsed();
        $request->attributes->set(self::KEY_ATTRIBUTE, $key);

        return $next($request);
    }
}
