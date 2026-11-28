<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\SansEspaces;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SansEspaces;

    /** Enregistré sans espaces (trait SansEspaces). */
    protected array $sansEspaces = ['matricule'];

    protected $fillable = [
        'institution_id', 'service_id', 'name', 'email', 'password', 'matricule', 'fonction', 'bureau', 'role', 'active', 'must_change_password',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'locked_until' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function equipments(): HasMany
    {
        return $this->hasMany(Equipment::class, 'assigned_user_id');
    }

    public function staff(): HasOne
    {
        return $this->hasOne(Staff::class);
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Utilisateurs visibles par l'utilisateur connecté (même cloisonnement que les données). */
    public function scopeVisibleTo($query, User $viewer)
    {
        return $viewer->role->isCrossInstitution() ? $query : $query->where('institution_id', $viewer->institution_id);
    }
}
