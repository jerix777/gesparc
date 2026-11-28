<?php

namespace App\Services\Donnees;

use App\Models\Institution;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Un jeu de données échangeable (personnel, services, équipements, consommables).
 *
 * Import en deux temps, avec le même code : l'aperçu exécute l'import dans une transaction annulée
 * (résultat exact, rien d'enregistré) ; la confirmation l'exécute pour de bon.
 * Colonne absente du fichier : valeur conservée. Colonne présente mais cellule vide : valeur effacée
 * (sauf les champs obligatoires, conservés).
 */
abstract class Jeu
{
    public const JEUX = [
        'personnel' => Personnel::class,
        'services' => Services::class,
        'equipements' => Equipements::class,
        'consommables' => Consommables::class,
    ];

    public function __construct(protected Institution $institution) {}

    public static function pour(string $type, Institution $institution): self
    {
        abort_unless(isset(self::JEUX[$type]), 404);

        return new (self::JEUX[$type])($institution);
    }

    abstract public static function titre(): string;

    /** Clé => en-tête de colonne (dans l'ordre de l'export). @return array<string, string> */
    abstract public function colonnes(): array;

    /** Colonnes exportées pour information, ignorées à l'import. @return list<string> */
    public function informatives(): array
    {
        return [];
    }

    /** Autres en-têtes acceptés à l'import : clé => liste d'en-têtes. @return array<string, list<string>> */
    public function alias(): array
    {
        return [];
    }

    /** Au moins une de ces colonnes doit figurer dans le fichier. @return list<string> */
    abstract public function requises(): array;

    /** @return iterable<list<?string>> */
    abstract public function lignes(): iterable;

    /**
     * Importe une ligne (clé => valeur, seulement les colonnes présentes).
     *
     * @return array{0: string, 1?: string} [« créée » | « mise à jour » | « inchangée », remarque]
     *
     * @throws ValidationException|Throwable ligne refusée
     */
    abstract protected function importerLigne(array $l): array;

    public function nomFichier(): string
    {
        return static::slug().'-'.strtolower($this->institution->code).'-'.now()->format('Y-m-d').'.csv';
    }

    public static function slug(): string
    {
        return array_search(static::class, self::JEUX, true);
    }

    /**
     * @param  array{entetes: list<string>, lignes: list<array{numero: int, valeurs: list<string>}>}  $csv
     * @return array{colonnes: list<string>, ignorees: list<string>, lignes: list<array{numero: int, action: string, libelle: string, remarque: ?string}>, totaux: array<string, int>}
     */
    public function importer(array $csv, bool $appliquer): array
    {
        $map = $this->correspondance($csv['entetes']);
        $resultat = ['colonnes' => array_values(array_map(fn ($k) => $this->colonnes()[$k], $map)), 'ignorees' => [], 'lignes' => [],
            'totaux' => ['créée' => 0, 'mise à jour' => 0, 'inchangée' => 0, 'refusée' => 0]];
        foreach ($csv['entetes'] as $i => $entete) {
            if (! isset($map[$i]) && $entete !== '') {
                $resultat['ignorees'][] = $entete;
            }
        }
        if (! array_intersect($map, $this->requises())) {
            throw ValidationException::withMessages(['fichier' => 'Colonnes introuvables : '.collect($this->requises())->map(fn ($k) => '« '.$this->colonnes()[$k].' »')->join(' ou ')
                .'. Utilisez le fichier exporté comme modèle.']);
        }

        DB::beginTransaction();
        try {
            foreach ($csv['lignes'] as $ligne) {
                $l = [];
                foreach ($map as $i => $cle) {
                    $l[$cle] = $ligne['valeurs'][$i] ?? '';
                }
                $libelle = $this->libelle($l);
                try {
                    [$action, $remarque] = DB::transaction(fn () => $this->importerLigne($l)) + [1 => null];
                } catch (ValidationException $e) {
                    [$action, $remarque] = ['refusée', collect($e->errors())->flatten()->join(' ')];
                } catch (Throwable $e) {
                    report($e);
                    [$action, $remarque] = ['refusée', 'Enregistrement impossible (valeur en double ou trop longue ?).'];
                }
                $resultat['totaux'][$action]++;
                $resultat['lignes'][] = ['numero' => $ligne['numero'], 'action' => $action, 'libelle' => $libelle, 'remarque' => $remarque];
            }
            $appliquer ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $resultat;
    }

    /** Ce qui identifie la ligne dans le rapport. */
    protected function libelle(array $l): string
    {
        return collect($l)->filter()->take(2)->join(' · ') ?: '(vide)';
    }

    /** Index de colonne du fichier => clé du jeu. @return array<int, string> */
    private function correspondance(array $entetes): array
    {
        $connues = [];
        foreach ($this->colonnes() as $cle => $entete) {
            if (in_array($cle, $this->informatives(), true)) {
                continue;
            }
            foreach ([$entete, $cle, ...($this->alias()[$cle] ?? [])] as $nom) {
                $connues[Csv::cle($nom)] = $cle;
            }
        }
        $map = [];
        foreach ($entetes as $i => $entete) {
            $cle = $connues[Csv::cle($entete)] ?? null;
            if ($cle && ! in_array($cle, $map, true)) {
                $map[$i] = $cle;
            }
        }

        return $map;
    }

    // ---------------------------------------------------------------- aides pour les jeux

    /** Valeur à enregistrer : null si la colonne est vide ; $garder si la colonne est absente du fichier. */
    protected function texte(array $l, string $cle, mixed $garder = null): ?string
    {
        if (! array_key_exists($cle, $l)) {
            return $garder;
        }

        return $l[$cle] === '' ? null : $l[$cle];
    }

    protected function date(array $l, string $cle, mixed $garder = null): ?string
    {
        $v = $this->texte($l, $cle, '§absent§');
        if ($v === '§absent§') {
            return $garder instanceof Carbon ? $garder->toDateString() : $garder;
        }
        if ($v === null) {
            return null;
        }
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y', 'd.m.Y'] as $format) {
            $d = \DateTime::createFromFormat('!'.$format, $v);
            if ($d && $d->format($format) === $v) {
                return $d->format('Y-m-d');
            }
        }
        throw ValidationException::withMessages([$cle => "Date « $v » illisible (attendu : jj/mm/aaaa)."]);
    }

    protected function entier(array $l, string $cle, mixed $garder = null): ?int
    {
        $v = $this->texte($l, $cle, '§absent§');
        if ($v === '§absent§') {
            return $garder;
        }
        if ($v === null) {
            return null;
        }
        $chiffres = preg_replace('/[\s\x{00A0}\x{202F}.]/u', '', $v);
        if (! ctype_digit($chiffres)) {
            throw ValidationException::withMessages([$cle => "« $v » n'est pas un nombre entier."]);
        }

        return (int) $chiffres;
    }

    protected function refuser(string $message): never
    {
        throw ValidationException::withMessages(['ligne' => $message]);
    }

    /** Action selon que l'enregistrement est nouveau ou modifié. */
    protected function action(\Illuminate\Database\Eloquent\Model $m, bool $nouveau): string
    {
        return $nouveau ? 'créée' : ($m->wasChanged() ? 'mise à jour' : 'inchangée');
    }
}
