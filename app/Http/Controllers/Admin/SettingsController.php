<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Nom de l'application et description : niveau national pour l'administrateur national,
 * sa juridiction pour l'administrateur d'institution et le président (vide : valeur nationale).
 */
class SettingsController extends Controller
{
    public function edit(Request $request)
    {
        Gate::authorize('settings.manage');
        $institution = $this->institution($request);

        return view('admin.settings.edit', [
            'institution' => $institution,
            'values' => $institution ? ['sigle' => $institution->app_sigle, 'nom' => $institution->app_nom] : Setting::values(),
            'national' => Setting::national(),
        ]);
    }

    public function update(Request $request)
    {
        Gate::authorize('settings.manage');
        $institution = $this->institution($request);
        $data = $request->validate([
            'sigle' => [$institution ? 'nullable' : 'required', 'string', 'max:60'],
            'nom' => ['nullable', 'string', 'max:190'],
        ]);
        $data = array_map(fn ($v) => is_string($v) && trim($v) !== '' ? trim($v) : null, $data + ['sigle' => null, 'nom' => null]);

        if ($institution) {
            $institution->update(['app_sigle' => $data['sigle'], 'app_nom' => $data['nom']]);
            Setting::apply($institution);
        } else {
            Setting::store($data);
        }
        $nom = $data['sigle'] ?? Setting::national()['sigle'].' (niveau national)';
        AuditLog::record('parametres.modification', $institution, "Nom de l'application : $nom", $institution?->id);

        return redirect()->route('admin.settings.edit')->with('ok', 'Paramètres enregistrés.');
    }

    /** Juridiction réglée par l'utilisateur ; null pour l'administrateur national (niveau national). */
    private function institution(Request $request)
    {
        $user = $request->user();

        return $user->hasRole(Role::AdminNational) ? null : $user->institution;
    }
}
