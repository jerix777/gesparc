<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Staff;
use App\Models\User;
use App\Support\Espaces;

class SansEspacesTest extends SigaciTestCase
{
    public function test_helper_removes_every_kind_of_space(): void
    {
        $this->assertSame('123456A', Espaces::retirer("12 34\u{00A0}56\u{202F}A\t"));
        $this->assertSame('0102030405/0708091011', Espaces::retirer('01 02 03 04 05 / 07 08 09 10 11'));
        $this->assertNull(Espaces::retirer('   '));
        $this->assertNull(Espaces::retirer(null));
    }

    public function test_models_store_matricule_and_phone_without_spaces(): void
    {
        $s = Staff::withoutGlobalScopes()->create(['institution_id' => $this->a->id, 'nom' => 'AGENT', 'matricule' => '123 456 A', 'telephone' => '07 08 09 10 11']);
        $this->assertSame('123456A', $s->fresh()->matricule);
        $this->assertSame('0708091011', $s->fresh()->telephone);

        $u = User::factory()->create(['matricule' => " 654\u{00A0}321 B "]);
        $this->assertSame('654321B', $u->fresh()->matricule);

        $this->a->update(['telephone' => '27 31 63 00 00']);
        $this->assertSame('2731630000', $this->a->fresh()->telephone);
    }

    public function test_forms_check_uniqueness_on_the_stored_matricule(): void
    {
        $admin = $this->user(Role::AdminNational);
        User::factory()->create(['matricule' => '111222C']);
        $this->actingAs($admin)->post('/administration/utilisateurs', [
            'name' => 'Autre', 'email' => 'autre@exemple.ci', 'matricule' => '111 222 C', 'role' => Role::Agent->value,
            'institution_id' => $this->a->id, 'password' => 'motdepasse123',
        ])->assertSessionHasErrors('matricule');

        $this->actingAs($admin)->post('/administration/utilisateurs', [
            'name' => 'Nouveau', 'email' => 'nouveau@exemple.ci', 'matricule' => '333 444 D', 'role' => Role::Agent->value,
            'institution_id' => $this->a->id, 'password' => 'motdepasse123',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'nouveau@exemple.ci', 'matricule' => '333444D']);
    }
}
