<?php

namespace App\Services\Donnees;

use App\Models\Service;

/** Services de la juridiction : les noms absents sont créés ; rien n'est supprimé. */
class Services extends Jeu
{
    public static function titre(): string
    {
        return 'Services';
    }

    public function colonnes(): array
    {
        return ['nom' => 'Service', 'agents' => 'Agents', 'equipements' => 'Équipements'];
    }

    public function informatives(): array
    {
        return ['agents', 'equipements'];
    }

    public function alias(): array
    {
        return ['nom' => ['nom', 'nom du service', 'libelle']];
    }

    public function requises(): array
    {
        return ['nom'];
    }

    public function lignes(): iterable
    {
        $services = Service::withoutGlobalScopes()->where('institution_id', $this->institution->id)->orderBy('nom')->get();
        $agents = \App\Models\Staff::withoutGlobalScopes()->where('institution_id', $this->institution->id)->where('statut', 'actif')
            ->selectRaw('service_id, count(*) n')->groupBy('service_id')->pluck('n', 'service_id');
        $materiel = \App\Models\Equipment::withoutGlobalScopes()->where('institution_id', $this->institution->id)
            ->selectRaw('service_id, count(*) n')->groupBy('service_id')->pluck('n', 'service_id');
        foreach ($services as $s) {
            yield [$s->nom, $agents[$s->id] ?? 0, $materiel[$s->id] ?? 0];
        }
    }

    protected function importerLigne(array $l): array
    {
        $nom = trim($l['nom'] ?? '');
        $nom !== '' || $this->refuser('Nom du service vide.');
        mb_strlen($nom) <= 150 || $this->refuser('Nom du service trop long (150 caractères au maximum).');
        $existant = Service::withoutGlobalScopes()->where('institution_id', $this->institution->id)->get()
            ->first(fn ($s) => Csv::cle($s->nom) === Csv::cle($nom));
        if ($existant) {
            return ['inchangée', $existant->nom !== $nom ? "Déjà présent sous le nom « {$existant->nom} »." : null];
        }
        Service::withoutGlobalScopes()->create(['institution_id' => $this->institution->id, 'nom' => $nom]);

        return ['créée'];
    }
}
