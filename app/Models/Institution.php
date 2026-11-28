<?php

namespace App\Models;

use App\Models\Concerns\SansEspaces;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Institution extends Model
{
    use HasFactory, SansEspaces;

    /** Enregistré sans espaces (trait SansEspaces). */
    protected array $sansEspaces = ['telephone'];

    protected $fillable = ['code', 'nom', 'categorie', 'ville', 'telephone', 'active', 'app_sigle', 'app_nom'];

    protected $casts = ['active' => 'boolean'];

    public function services(): HasMany
    {
        return $this->hasMany(Service::class)->orderBy('nom');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function equipments(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }
}
