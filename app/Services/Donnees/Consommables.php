<?php

namespace App\Services\Donnees;

use App\Models\Consumable;
use App\Services\ConsumableStock;
use Illuminate\Support\Facades\Validator;

/**
 * Consommables. Ligne retrouvée par sa référence. Le stock d'une référence existante ne change que par des
 * mouvements (entrées, sorties) : la colonne Stock ne sert que de stock initial pour une nouvelle référence.
 */
class Consommables extends Jeu
{
    public static function titre(): string
    {
        return 'Consommables';
    }

    public function colonnes(): array
    {
        return ['reference' => 'Référence', 'designation' => 'Désignation', 'categorie' => 'Catégorie',
            'imprimantes_compatibles' => 'Imprimantes compatibles', 'seuil_alerte' => "Seuil d'alerte", 'stock' => 'Stock'];
    }

    public function alias(): array
    {
        return ['stock' => ['stock initial', 'quantite'], 'seuil_alerte' => ['seuil'], 'imprimantes_compatibles' => ['imprimantes', 'compatibilite']];
    }

    public function requises(): array
    {
        return ['reference'];
    }

    public function lignes(): iterable
    {
        $consommables = Consumable::withoutGlobalScopes()->where('institution_id', $this->institution->id)->orderBy('reference')->get();
        foreach ($consommables as $c) {
            yield [$c->reference, $c->designation, Consumable::CATEGORIES[$c->categorie] ?? $c->categorie, $c->imprimantes_compatibles, $c->seuil_alerte, $c->stock];
        }
    }

    protected function importerLigne(array $l): array
    {
        $reference = trim($l['reference'] ?? '');
        $reference !== '' || $this->refuser('Référence vide.');
        $c = Consumable::withoutGlobalScopes()->where('institution_id', $this->institution->id)->where('reference', $reference)->first();
        $nouveau = ! $c;
        $c ??= new Consumable(['institution_id' => $this->institution->id, 'reference' => $reference, 'stock' => 0]);

        $data = [
            'designation' => $this->texte($l, 'designation', $c->designation) ?? $c->designation,
            'imprimantes_compatibles' => $this->texte($l, 'imprimantes_compatibles', $c->imprimantes_compatibles),
            'seuil_alerte' => $this->entier($l, 'seuil_alerte', $c->seuil_alerte) ?? ($c->seuil_alerte ?? 2),
        ];
        if (($l['categorie'] ?? '') !== '') {
            $code = collect(Consumable::CATEGORIES)->keys()
                ->first(fn ($k) => in_array(Csv::cle($l['categorie']), [Csv::cle($k), Csv::cle(Consumable::CATEGORIES[$k])], true));
            $code ?? $this->refuser("Catégorie « {$l['categorie']} » inconnue (".implode(', ', Consumable::CATEGORIES).').');
            $data['categorie'] = $code;
        } elseif ($nouveau) {
            $this->refuser('Catégorie obligatoire pour une nouvelle référence.');
        }
        Validator::make($data + ['reference' => $reference], [
            'reference' => ['required', 'string', 'max:60'], 'designation' => ['required', 'string', 'max:255'],
            'imprimantes_compatibles' => ['nullable', 'string', 'max:255'], 'seuil_alerte' => ['integer', 'min:0', 'max:1000'],
        ], [], ['designation' => 'désignation', 'seuil_alerte' => "seuil d'alerte"])->validate();

        $stock = $this->entier($l, 'stock');
        $c->fill($data)->save();
        $remarque = null;
        if ($nouveau && $stock) {
            app(ConsumableStock::class)->receive($c, $stock, 'Stock initial (import)');
        } elseif (! $nouveau && $stock !== null && $stock !== $c->stock) {
            $remarque = "Stock non modifié ({$c->stock}) : enregistrez une entrée ou une sortie depuis la page Consommables.";
        }

        return [$this->action($c, $nouveau), $remarque];
    }
}
