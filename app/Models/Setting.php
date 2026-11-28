<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Réglages de l'application modifiables dans Administration > Paramètres.
 *
 * Trois niveaux, du plus fort au plus faible :
 *  1. la juridiction (institutions.app_sigle / app_nom), réglée par son administrateur ou son président ;
 *  2. le niveau national (table settings), réglé par l'administrateur national ;
 *  3. le fichier .env (SIGACI_SIGLE / SIGACI_NOM) ou la valeur par défaut de config/sigaci.php.
 */
class Setting extends Model
{
    /** Réglage => clé de configuration qu'il remplace. */
    public const CONFIG = [
        'sigle' => 'sigaci.sigle',
        'nom' => 'sigaci.nom',
    ];

    private const CACHE = 'sigaci.settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** Réglages nationaux enregistrés. @return array<string, string> */
    public static function values(): array
    {
        try {
            return Cache::rememberForever(self::CACHE, fn () => Schema::hasTable('settings')
                ? static::query()->whereNotNull('value')->pluck('value', 'key')->all()
                : []);
        } catch (Throwable) {
            return []; // base pas encore prête (installation, migrations) : valeurs du fichier .env
        }
    }

    /** Enregistre les réglages nationaux ; une valeur vide revient à celle du fichier .env. */
    public static function store(array $values): void
    {
        foreach ($values as $key => $value) {
            $value = is_string($value) ? trim($value) : $value;
            static::updateOrCreate(['key' => $key], ['value' => $value === '' ? null : $value]);
        }
        Cache::forget(self::CACHE);
        static::apply();
    }

    /** Valeurs du fichier .env, gardées à la première lecture : chaque application repart d'elles. */
    private static function defaults(): array
    {
        $defaults = config('sigaci.par_defaut') ?? collect(self::CONFIG)->map(fn ($c) => config($c))->all()
            + ['information' => (string) config('sigaci.information')];
        config(['sigaci.par_defaut' => $defaults]);

        return $defaults;
    }

    /** Nom et description en vigueur au niveau national (sans juridiction). @return array{sigle: string, nom: string} */
    public static function national(): array
    {
        $defaults = self::defaults();
        $values = self::values();

        return ['sigle' => $values['sigle'] ?? $defaults['sigle'], 'nom' => $values['nom'] ?? $defaults['nom']];
    }

    /** Nom et description affichés pour une juridiction (ou au niveau national). @return array{sigle: string, nom: string} */
    public static function branding(?Institution $institution = null): array
    {
        $national = self::national();

        return [
            'sigle' => $institution?->app_sigle ?: $national['sigle'],
            'nom' => $institution?->app_nom ?: $national['nom'],
        ];
    }

    /** Applique à la configuration en cours le nom de la juridiction (ou le nom national) et le message de bienvenue. */
    public static function apply(?Institution $institution = null): void
    {
        $defaults = self::defaults();
        $b = self::branding($institution);
        config(['sigaci.sigle' => $b['sigle'], 'sigaci.nom' => $b['nom']]);
        $bienvenue = $institution ? "Bienvenue au {$institution->nom} !" : "Bienvenue sur {$b['sigle']} !";
        config(['sigaci.information' => str_replace([':bienvenue', ':sigle'], [$bienvenue, $b['sigle']], $defaults['information'])]);
    }
}
