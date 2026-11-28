<?php

namespace App\Services\Donnees;

use App\Enums\EquipmentCondition;
use App\Enums\EquipmentStatus;
use App\Models\Equipment;
use App\Models\EquipmentType;
use App\Models\Service;
use App\Services\EquipmentLifecycle;
use App\Services\Numbering;
use Illuminate\Support\Facades\Validator;

/**
 * Inventaire. Ligne retrouvée par son n° d'inventaire ; sans n°, l'équipement est créé (en stock, n° attribué).
 * Le statut et l'affectation (agent, service, bureau) d'un équipement existant ne changent que depuis sa fiche
 * (App\Services\EquipmentLifecycle) : ces colonnes sont seulement lues pour un nouvel équipement.
 */
class Equipements extends Jeu
{
    public static function titre(): string
    {
        return 'Équipements';
    }

    public function colonnes(): array
    {
        return [
            'numero_inventaire' => 'N° inventaire', 'type' => 'Type', 'designation' => 'Désignation', 'marque' => 'Marque',
            'modele' => 'Modèle', 'numero_serie' => 'N° de série', 'caracteristiques' => 'Caractéristiques', 'fournisseur' => 'Fournisseur',
            'date_acquisition' => "Date d'acquisition", 'prix_achat' => 'Prix (FCFA)', 'fin_garantie' => 'Fin de garantie',
            'etat' => 'État', 'service' => 'Service', 'bureau' => 'Bureau', 'observations' => 'Observations',
            'statut' => 'Statut', 'affecte_a' => 'Affecté à',
        ];
    }

    public function informatives(): array
    {
        return ['statut', 'affecte_a'];
    }

    public function alias(): array
    {
        return ['numero_inventaire' => ['n inventaire', 'numero d inventaire', 'inventaire'], 'numero_serie' => ['n serie', 'numero de serie', 'serie'],
            'prix_achat' => ['prix', 'prix d achat'], 'designation' => ['libelle']];
    }

    public function requises(): array
    {
        return ['numero_inventaire', 'designation'];
    }

    public function lignes(): iterable
    {
        $equipements = Equipment::withoutGlobalScopes()->with(['type', 'service', 'assignedUser'])
            ->where('institution_id', $this->institution->id)->orderBy('numero_inventaire')->get();
        foreach ($equipements as $e) {
            yield [$e->numero_inventaire, $e->type?->nom, $e->designation, $e->marque, $e->modele, $e->numero_serie, $e->caracteristiques,
                $e->fournisseur, $e->date_acquisition?->format('d/m/Y'), $e->prix_achat, $e->fin_garantie?->format('d/m/Y'),
                $e->etat?->label(), $e->service?->nom, $e->bureau, $e->observations, $e->statut?->label(), $e->assignedUser?->name];
        }
    }

    protected function libelle(array $l): string
    {
        return collect([$l['numero_inventaire'] ?? null, $l['designation'] ?? null])->filter()->join(' · ') ?: '(sans n° ni désignation)';
    }

    protected function importerLigne(array $l): array
    {
        $numero = trim($l['numero_inventaire'] ?? '');
        $e = $numero !== '' ? Equipment::withoutGlobalScopes()->where('institution_id', $this->institution->id)->where('numero_inventaire', $numero)->first() : null;
        $nouveau = ! $e;
        $e ??= new Equipment(['institution_id' => $this->institution->id, 'statut' => EquipmentStatus::EnStock]);

        $data = [
            'designation' => $this->texte($l, 'designation', $e->designation) ?? $e->designation,
            'marque' => $this->texte($l, 'marque', $e->marque),
            'modele' => $this->texte($l, 'modele', $e->modele),
            'numero_serie' => $this->texte($l, 'numero_serie', $e->numero_serie),
            'caracteristiques' => $this->texte($l, 'caracteristiques', $e->caracteristiques),
            'fournisseur' => $this->texte($l, 'fournisseur', $e->fournisseur),
            'date_acquisition' => $this->date($l, 'date_acquisition', $e->date_acquisition),
            'prix_achat' => $this->entier($l, 'prix_achat', $e->prix_achat),
            'fin_garantie' => $this->date($l, 'fin_garantie', $e->fin_garantie),
            'observations' => $this->texte($l, 'observations', $e->observations),
        ];
        Validator::make($data, [
            'designation' => ['required', 'string', 'max:255'], 'marque' => ['nullable', 'string', 'max:100'], 'modele' => ['nullable', 'string', 'max:100'],
            'numero_serie' => ['nullable', 'string', 'max:100'], 'caracteristiques' => ['nullable', 'string', 'max:2000'],
            'fournisseur' => ['nullable', 'string', 'max:150'], 'observations' => ['nullable', 'string', 'max:2000'],
            // Contrôlée seulement si elle change : une date déjà enregistrée (reprise) ne bloque pas la ligne.
            'date_acquisition' => ['nullable', 'date', ...($data['date_acquisition'] !== $e->date_acquisition?->toDateString() ? ['before_or_equal:today'] : [])],
        ], ['date_acquisition.before_or_equal' => "La date d'acquisition ne peut pas être dans le futur."], ['designation' => 'désignation'])->validate();

        if (($l['type'] ?? '') !== '') {
            $type = EquipmentType::all()->first(fn ($t) => Csv::cle($t->nom) === Csv::cle($l['type']));
            $type ?? $this->refuser("Type « {$l['type']} » inconnu (types existants : ".EquipmentType::orderBy('nom')->pluck('nom')->join(', ').').');
            $data['equipment_type_id'] = $type->id;
        } elseif ($nouveau) {
            $this->refuser('Type obligatoire pour un nouvel équipement.');
        }
        if (($l['etat'] ?? '') !== '') {
            $etat = collect(EquipmentCondition::cases())->first(fn ($c) => Csv::cle($c->value) === Csv::cle($l['etat']));
            $etat ?? $this->refuser("État « {$l['etat']} » inconnu (Neuf, Bon, Moyen ou Mauvais).");
            $data['etat'] = $etat;
        } elseif ($nouveau) {
            $data['etat'] = EquipmentCondition::Bon;
        }

        $remarque = null;
        if ($nouveau) {
            if (($l['service'] ?? '') !== '') {
                $data['service_id'] = Service::withoutGlobalScopes()->firstOrCreate(['institution_id' => $this->institution->id, 'nom' => mb_substr($l['service'], 0, 150)])->id;
            }
            $data['bureau'] = mb_substr((string) $this->texte($l, 'bureau'), 0, 50) ?: null;
            $data['numero_inventaire'] = $numero !== '' ? mb_substr($numero, 0, 40) : Numbering::nextInventory($this->institution->id, $this->institution->code);
        } else {
            $serviceFichier = Csv::cle($l['service'] ?? $e->service?->nom);
            $bureauFichier = $l['bureau'] ?? $e->bureau;
            if ($serviceFichier !== Csv::cle($e->service?->nom) || (string) $bureauFichier !== (string) $e->bureau) {
                $remarque = 'Service et bureau non modifiés : changez l\'affectation depuis la fiche de l\'équipement.';
            }
        }

        $e->fill($data)->save();
        if ($nouveau) {
            app(EquipmentLifecycle::class)->recordReception($e);
            $remarque = $numero === '' ? "N° d'inventaire attribué : {$e->numero_inventaire}" : null;
        }

        return [$this->action($e, $nouveau), $remarque];
    }
}
