<?php

namespace App\Models\Concerns;

use App\Support\Espaces;

/**
 * Retire les espaces des colonnes listées dans $sansEspaces à chaque enregistrement
 * (formulaires, imports, reprise, comptes ouverts depuis une fiche).
 */
trait SansEspaces
{
    public static function bootSansEspaces(): void
    {
        static::saving(function ($model) {
            foreach ($model->sansEspaces as $colonne) {
                if (is_string($model->getAttribute($colonne))) {
                    $model->setAttribute($colonne, Espaces::retirer($model->getAttribute($colonne)));
                }
            }
        });
    }
}
