<?php

namespace App\Services\Donnees;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fichiers CSV échangés avec Excel : point-virgule, UTF-8 avec BOM à l'export ; à l'import, tout fichier
 * enregistré par Excel (UTF-8 ou Windows-1252, séparateur « ; », « , » ou tabulation).
 */
class Csv
{
    public const MAX_LIGNES = 5000;

    /** Écrit les lignes dans la sortie (téléchargement). */
    public static function ecrire($flux, array $entetes, iterable $lignes): void
    {
        fwrite($flux, "\xEF\xBB\xBF"); // BOM : Excel reconnaît l'UTF-8 (accents)
        fputcsv($flux, $entetes, ';');
        foreach ($lignes as $ligne) {
            fputcsv($flux, $ligne, ';');
        }
    }

    /**
     * @return array{entetes: list<string>, lignes: list<array{numero: int, valeurs: list<string>}>}
     */
    public static function lire(string $chemin): array
    {
        $contenu = (string) file_get_contents($chemin);
        $contenu = preg_replace('/^\xEF\xBB\xBF/', '', $contenu);
        if (! mb_check_encoding($contenu, 'UTF-8')) {
            $contenu = mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252'); // « CSV (séparateur : point-virgule) » d'Excel
        }
        $contenu = str_replace(["\r\n", "\r"], "\n", $contenu);
        $premiere = strtok($contenu, "\n") ?: '';
        $separateur = collect([';', ',', "\t"])->sortByDesc(fn ($s) => substr_count($premiere, $s))->first();

        $flux = fopen('php://temp', 'r+');
        fwrite($flux, $contenu);
        rewind($flux);
        $entetes = null;
        $lignes = [];
        $numero = 0;
        while (($valeurs = fgetcsv($flux, 0, $separateur, '"', '')) !== false) {
            $numero++;
            if ($valeurs === [null] || trim(implode('', $valeurs)) === '') {
                continue; // ligne vide
            }
            $valeurs = array_map(fn ($v) => self::nettoyer((string) $v), $valeurs);
            if ($entetes === null) {
                $entetes = $valeurs;

                continue;
            }
            $lignes[] = ['numero' => $numero, 'valeurs' => $valeurs];
            if (count($lignes) > self::MAX_LIGNES) {
                throw new RuntimeException('Fichier trop long : '.self::MAX_LIGNES.' lignes au maximum.');
            }
        }
        fclose($flux);
        if ($entetes === null) {
            throw new RuntimeException('Fichier vide.');
        }

        return ['entetes' => $entetes, 'lignes' => $lignes];
    }

    /** Valeur d'une cellule : sans espaces superflus ; ="0708…" (téléphone protégé pour Excel) devient 0708…. */
    public static function nettoyer(string $valeur): string
    {
        $valeur = trim($valeur);
        if (preg_match('/^="(.*)"$/s', $valeur, $m)) {
            $valeur = $m[1];
        }

        return trim($valeur);
    }

    /** Clé de comparaison d'un en-tête ou d'un libellé : sans accents, casse, espaces ni ponctuation. */
    public static function cle(?string $texte): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::of((string) $texte)->ascii()->lower()->value());
    }

    /** Téléphone écrit ="0708…" : Excel garde le zéro initial au lieu d'en faire un nombre. */
    public static function texteExcel(?string $valeur): ?string
    {
        return $valeur === null || $valeur === '' ? $valeur : '="'.$valeur.'"';
    }
}
