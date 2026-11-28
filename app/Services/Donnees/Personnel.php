<?php

namespace App\Services\Donnees;

use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffCategory;
use App\Support\Espaces;
use Illuminate\Support\Facades\Validator;

/**
 * Fiches du personnel. Ligne retrouvée par son N° (export), sinon par matricule ; sinon fiche créée.
 * Le statut (sortie des effectifs) et le compte ne s'importent pas : ils se gèrent depuis la fiche.
 */
class Personnel extends Jeu
{
    public static function titre(): string
    {
        return 'Personnel';
    }

    public function colonnes(): array
    {
        return [
            'id' => 'N°', 'matricule' => 'Matricule', 'nom' => 'Nom', 'prenoms' => 'Prénoms', 'categorie' => 'Catégorie',
            'service' => 'Service', 'fonction' => 'Fonction', 'telephone' => 'Téléphone', 'email' => 'E-mail', 'bureau' => 'Bureau',
            'date_prise_service' => 'Date de prise de service', 'statut' => 'Statut', 'compte' => 'Compte',
        ];
    }

    public function informatives(): array
    {
        return ['statut', 'compte'];
    }

    public function alias(): array
    {
        return ['email' => ['courriel', 'mail', 'adresse e-mail'], 'telephone' => ['tel', 'contact'], 'prenoms' => ['prenom'], 'id' => ['numero', 'no']];
    }

    public function requises(): array
    {
        return ['nom', 'matricule', 'id'];
    }

    public function lignes(): iterable
    {
        $staff = Staff::withoutGlobalScopes()->with(['category', 'service', 'user'])
            ->where('institution_id', $this->institution->id)->orderBy('nom')->orderBy('prenoms')->get();
        foreach ($staff as $s) {
            yield [$s->id, $s->matricule, $s->nom, $s->prenoms, $s->category?->nom, $s->service?->nom, $s->fonction,
                Csv::texteExcel($s->telephone), $s->email, $s->bureau, $s->date_prise_service?->format('d/m/Y'),
                $s->statut === 'sorti' ? 'Sorti des effectifs' : 'Actif', $s->user ? ($s->user->matricule ?: $s->user->email) : ''];
        }
    }

    protected function libelle(array $l): string
    {
        return trim(($l['nom'] ?? '').' '.($l['prenoms'] ?? '')) ?: ($l['matricule'] ?? '') ?: 'N° '.($l['id'] ?? '?');
    }

    protected function importerLigne(array $l): array
    {
        $query = fn () => Staff::withoutGlobalScopes()->where('institution_id', $this->institution->id);
        $matricule = Espaces::retirer($l['matricule'] ?? null);
        $staff = null;
        if (($l['id'] ?? '') !== '') {
            $staff = ctype_digit($l['id']) ? $query()->find((int) $l['id']) : null;
            $staff ?? $this->refuser("N° {$l['id']} inconnu dans cette juridiction (laissez la colonne N° vide pour créer une fiche).");
        } elseif ($matricule) {
            $staff = $query()->where('matricule', $matricule)->first();
        }
        $nouveau = ! $staff;
        $staff ??= new Staff(['institution_id' => $this->institution->id, 'statut' => 'actif']);

        $data = [
            'matricule' => array_key_exists('matricule', $l) ? $matricule : $staff->matricule,
            'nom' => $this->texte($l, 'nom', $staff->nom) ?? $staff->nom,
            'prenoms' => $this->texte($l, 'prenoms', $staff->prenoms),
            'fonction' => $this->texte($l, 'fonction', $staff->fonction),
            'telephone' => $this->texte($l, 'telephone', $staff->telephone),
            'email' => $this->texte($l, 'email', $staff->email),
            'bureau' => $this->texte($l, 'bureau', $staff->bureau),
            'date_prise_service' => $this->date($l, 'date_prise_service', $staff->date_prise_service),
        ];
        Validator::make($data, [
            'nom' => ['required', 'string', 'max:120'], 'prenoms' => ['nullable', 'string', 'max:160'],
            'matricule' => ['nullable', 'string', 'max:40'], 'fonction' => ['nullable', 'string', 'max:120'],
            'telephone' => ['nullable', 'string', 'max:60'], 'email' => ['nullable', 'email', 'max:190'], 'bureau' => ['nullable', 'string', 'max:40'],
        ], [], ['nom' => 'nom', 'email' => 'e-mail'])->validate();
        if ($data['matricule'] && $query()->where('matricule', $data['matricule'])->where('id', '!=', $staff->id ?? 0)->exists()) {
            $this->refuser("Le matricule {$data['matricule']} est déjà celui d'une autre fiche.");
        }

        // Catégorie : libellé ou code de la juridiction ; obligatoire pour une nouvelle fiche.
        if (($l['categorie'] ?? '') !== '') {
            $cat = StaffCategory::withoutGlobalScopes()->where('institution_id', $this->institution->id)->get()
                ->first(fn ($c) => in_array(Csv::cle($l['categorie']), [Csv::cle($c->nom), Csv::cle($c->code)], true));
            $cat ?? $this->refuser("Catégorie « {$l['categorie']} » inconnue (voir Personnel › Paramétrage).");
            $data['staff_category_id'] = $cat->id;
        } elseif ($nouveau) {
            $this->refuser('Catégorie obligatoire pour une nouvelle fiche.');
        }
        if (array_key_exists('service', $l)) {
            $data['service_id'] = $l['service'] === '' ? null
                : Service::withoutGlobalScopes()->firstOrCreate(['institution_id' => $this->institution->id, 'nom' => mb_substr($l['service'], 0, 150)])->id;
        }

        $staff->fill($data)->save();
        // Le compte de l'agent suit sa fiche (comme dans le formulaire).
        $staff->user?->update(['matricule' => $staff->matricule, 'fonction' => $staff->fonction, 'bureau' => $staff->bureau, 'service_id' => $staff->service_id]);

        return [$this->action($staff, $nouveau)];
    }
}
