<?php

namespace Tests\Feature;

use App\Enums\Position;
use App\Enums\Role;
use App\Models\Setting;
use App\Models\Staff;
use App\Models\StaffPosition;
use App\Models\User;

class SettingsTest extends SigaciTestCase
{
    /** Agent dont la fiche porte la fonction de président (« chef »). */
    private function president(): User
    {
        $user = $this->user(Role::Agent);
        $staff = Staff::withoutGlobalScopes()->create(['institution_id' => $this->a->id, 'user_id' => $user->id, 'nom' => 'PRESIDENT', 'prenoms' => 'Test']);
        StaffPosition::withoutGlobalScopes()->create(['institution_id' => $this->a->id, 'staff_id' => $staff->id, 'position' => Position::Chef]);

        return $user;
    }

    public function test_default_name_and_institution_welcome(): void
    {
        $this->get('/connexion')->assertOk()->assertSee('<b>SIGACI</b>', false);
        $this->actingAs($this->user(Role::Agent))->get('/mon-espace')->assertOk()
            ->assertSee('– SIGACI</title>', false)->assertSee("Bienvenue au {$this->a->nom} ! Toutes les démarches");
        $this->actingAs($this->user(Role::AdminNational))->get('/tableau-de-bord')->assertOk()
            ->assertSee('Bienvenue sur SIGACI ! Toutes les démarches');
    }

    public function test_national_admin_renames_the_application(): void
    {
        $admin = $this->user(Role::AdminNational);
        $this->actingAs($admin)->get('/administration/parametres')->assertOk()->assertSee('communs à toutes les juridictions');
        $this->actingAs($admin)->put('/administration/parametres', ['sigle' => 'Gestion Du Personnel', 'nom' => ''])
            ->assertRedirect('/administration/parametres');

        $this->assertSame('Gestion Du Personnel', Setting::national()['sigle']);
        $this->assertSame("Système Intégré de Gestion et d'Administration de Côte d'Ivoire", Setting::national()['nom']);
        auth()->logout();
        $this->get('/connexion')->assertOk()->assertSee('<b>Gestion Du Personnel</b>', false);
        $this->actingAs($this->user(Role::Agent))->get('/mon-espace')
            ->assertSee('– Gestion Du Personnel</title>', false)->assertDontSee('<b>SIGACI</b>', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'parametres.modification']);

        // Au niveau national, le nom est obligatoire.
        $this->actingAs($admin)->put('/administration/parametres', ['sigle' => ''])->assertSessionHasErrors('sigle');
    }

    public function test_institution_admin_and_president_rename_their_institution_only(): void
    {
        Setting::store(['sigle' => 'National']);
        foreach ([$this->user(Role::AdminInstitution), $this->president()] as $i => $u) {
            $sigle = "Juridiction A $i";
            $this->actingAs($u)->get('/administration/parametres')->assertOk()->assertSee('Réglages propres à '.$this->a->nom);
            $this->actingAs($u)->put('/administration/parametres', ['sigle' => $sigle, 'nom' => 'Gestion du tribunal A'])
                ->assertRedirect('/administration/parametres');
            $this->assertSame($sigle, $this->a->fresh()->app_sigle);

            // Les agents de A voient le nom de leur juridiction, ceux de B le nom national.
            $this->actingAs($this->user(Role::Agent, $this->a))->get('/mon-espace')
                ->assertSee("<b>$sigle</b>", false)->assertSee('Gestion du tribunal A');
            $this->actingAs($this->user(Role::Agent, $this->b))->get('/mon-espace')
                ->assertSee('<b>National</b>', false)->assertDontSee($sigle);
        }
        $this->assertSame('National', Setting::national()['sigle']); // le niveau national n'a pas changé
        $this->assertDatabaseHas('audit_logs', ['action' => 'parametres.modification', 'institution_id' => $this->a->id]);

        // Vide : la juridiction reprend le nom national.
        $this->actingAs($this->user(Role::AdminInstitution))->put('/administration/parametres', ['sigle' => '', 'nom' => '']);
        $this->assertNull($this->a->fresh()->app_sigle);
        $this->actingAs($this->user(Role::Agent, $this->a))->get('/mon-espace')->assertSee('<b>National</b>', false);
    }

    public function test_visitors_see_the_name_of_the_vitrine_institution(): void
    {
        $this->a->update(['app_sigle' => 'Portail A']);
        config(['vitrine.institution' => $this->a->code]);
        $this->get('/connexion')->assertOk()->assertSee('<b>Portail A</b>', false);
    }

    public function test_others_cannot_change_settings(): void
    {
        foreach ([Role::Auditeur, Role::Agent, Role::Informaticien] as $role) {
            $u = $this->user($role);
            $this->actingAs($u)->get('/administration/parametres')->assertForbidden();
            $this->actingAs($u)->put('/administration/parametres', ['sigle' => 'X'])->assertForbidden();
        }
        $this->assertSame('SIGACI', Setting::national()['sigle']);
        $this->assertNull($this->a->fresh()->app_sigle);
    }
}
