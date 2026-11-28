<?php

namespace App\Http\Middleware;

use App\Models\Institution;
use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;

/**
 * Nom de l'application et message de bienvenue de la juridiction de l'utilisateur connecté.
 * Pour un visiteur (vitrine, connexion), ceux de la juridiction de la vitrine.
 */
class ApplyInstitutionSettings
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $institution = $user
            ? $user->institution
            : (config('vitrine.institution') ? Institution::where('code', config('vitrine.institution'))->first() : null);
        Setting::apply($institution);

        return $next($request);
    }
}
