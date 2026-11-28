<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Matricules et numéros de téléphone : enregistrés sans aucun espace (espace, tabulation, espaces
 * insécables laissés par les copier-coller depuis Word ou Excel).
 */
class Espaces
{
    private const MOTIF = '/[\s\x{00A0}\x{2007}\x{2009}\x{202F}]+/u';

    public static function retirer(?string $valeur): ?string
    {
        if ($valeur === null) {
            return null;
        }
        $propre = preg_replace(self::MOTIF, '', $valeur);

        return $propre === '' ? null : $propre;
    }

    /** Normalise les champs de la requête avant la validation (règles d'unicité sur la valeur enregistrée). */
    public static function normaliser(Request $request, string ...$champs): void
    {
        $valeurs = [];
        foreach ($champs as $champ) {
            if ($request->has($champ) && (is_string($request->input($champ)) || $request->input($champ) === null)) {
                $valeurs[$champ] = self::retirer($request->input($champ));
            }
        }
        $request->merge($valeurs);
    }
}
