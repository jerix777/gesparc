<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Services\Donnees\Csv;
use App\Services\Donnees\Jeu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Administration > Import / Export : fichiers CSV (Excel) du personnel, des services, des équipements
 * et des consommables d'une juridiction. Import en deux temps : aperçu (rien d'enregistré), puis confirmation.
 */
class DonneesController extends Controller
{
    private const DOSSIER = 'imports';

    public function index(Request $request)
    {
        Gate::authorize('data.exchange');

        return view('admin.donnees.index', [
            'institution' => $this->institution($request, false),
            'institutions' => $request->user()->hasRole(Role::AdminNational) ? Institution::orderBy('nom')->get() : collect(),
            'jeux' => collect(Jeu::JEUX)->map(fn ($classe) => $classe::titre()),
        ]);
    }

    public function export(Request $request, string $type): StreamedResponse
    {
        Gate::authorize('data.exchange');
        $jeu = Jeu::pour($type, $institution = $this->institution($request));
        AuditLog::record('donnees.export', null, $jeu::titre(), $institution->id);

        return response()->streamDownload(function () use ($jeu) {
            $out = fopen('php://output', 'w');
            Csv::ecrire($out, array_values($jeu->colonnes()), $jeu->lignes());
            fclose($out);
        }, $jeu->nomFichier(), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Dépôt du fichier : aperçu de ce que l'import fera, sans rien enregistrer. */
    public function preview(Request $request, string $type)
    {
        Gate::authorize('data.exchange');
        $request->validate(['fichier' => ['required', 'file', 'max:4096', 'mimes:csv,txt']], [], ['fichier' => 'fichier']);
        $jeu = Jeu::pour($type, $institution = $this->institution($request));
        try {
            $csv = Csv::lire($request->file('fichier')->getRealPath());
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['fichier' => $e->getMessage()]);
        }
        $resultat = $jeu->importer($csv, false);

        // Aperçus jamais confirmés : effacés au bout d'un jour (ils contiennent des données personnelles).
        foreach (Storage::files(self::DOSSIER) as $ancien) {
            if (Storage::lastModified($ancien) < now()->subDay()->getTimestamp()) {
                Storage::delete($ancien);
            }
        }
        $jeton = (string) Str::uuid();
        Storage::put(self::DOSSIER."/$jeton.json", json_encode(['type' => $type, 'institution_id' => $institution->id,
            'user_id' => $request->user()->id, 'nom' => $request->file('fichier')->getClientOriginalName(), 'csv' => $csv]));

        return view('admin.donnees.apercu', compact('jeu', 'institution', 'resultat', 'jeton', 'type') + ['nom' => $request->file('fichier')->getClientOriginalName()]);
    }

    public function confirm(Request $request, string $type)
    {
        Gate::authorize('data.exchange');
        $jeton = (string) $request->validate(['jeton' => ['required', 'uuid']])['jeton'];
        $chemin = self::DOSSIER."/$jeton.json";
        $depot = Storage::exists($chemin) ? json_decode(Storage::get($chemin), true) : null;
        if (! $depot || $depot['type'] !== $type || $depot['user_id'] !== $request->user()->id) {
            return redirect()->route('admin.donnees.index')->withErrors(['fichier' => 'Aperçu expiré : déposez à nouveau le fichier.']);
        }
        $institution = $this->institution($request, true, $depot['institution_id']);
        $jeu = Jeu::pour($type, $institution);
        $resultat = $jeu->importer($depot['csv'], true);
        Storage::delete($chemin);
        $t = $resultat['totaux'];
        AuditLog::record('donnees.import', null, $jeu::titre()." ({$depot['nom']}) : {$t['créée']} créée(s), {$t['mise à jour']} mise(s) à jour, {$t['refusée']} refusée(s)", $institution->id);

        return view('admin.donnees.apercu', compact('jeu', 'institution', 'resultat', 'type') + ['jeton' => null, 'nom' => $depot['nom']]);
    }

    /** Juridiction traitée : la sienne ; l'administrateur national la choisit. */
    private function institution(Request $request, bool $obligatoire = true, ?int $id = null): ?Institution
    {
        $user = $request->user();
        if (! $user->hasRole(Role::AdminNational)) {
            abort_if($id !== null && $id !== $user->institution_id, 403);

            return $user->institution;
        }
        $id ??= $request->integer('institution') ?: null;
        $institution = $id ? Institution::find($id) : null;
        abort_if($obligatoire && ! $institution, 422, 'Choisissez une juridiction.');

        return $institution;
    }
}
