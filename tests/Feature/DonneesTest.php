<?php

namespace Tests\Feature;

use App\Enums\EquipmentStatus;
use App\Enums\Role;
use App\Models\Consumable;
use App\Models\Equipment;
use App\Models\EquipmentType;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffCategory;
use App\Models\User;
use App\Services\Personnel\PersonnelSetup;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

class DonneesTest extends SigaciTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        PersonnelSetup::applyJuridiction($this->a);
        PersonnelSetup::applyJuridiction($this->b);
        $this->admin = $this->user(Role::AdminInstitution, $this->a);
    }

    private function csv(string $contenu, string $nom = 'donnees.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, $contenu);
    }

    private function deposer(string $type, string $contenu, ?User $u = null): TestResponse
    {
        return $this->actingAs($u ?? $this->admin)->post("/administration/import/$type", ['fichier' => $this->csv($contenu)]);
    }

    private function confirmer(string $type, TestResponse $apercu, ?User $u = null): TestResponse
    {
        return $this->actingAs($u ?? $this->admin)->post("/administration/import/$type/confirmer", ['jeton' => $apercu->viewData('jeton')]);
    }

    private function staff(array $attrs, $inst = null): Staff
    {
        $inst ??= $this->a;
        $cat = StaffCategory::withoutGlobalScopes()->where('institution_id', $inst->id)->where('code', 'greffes')->first();

        return Staff::withoutGlobalScopes()->create($attrs + ['institution_id' => $inst->id, 'staff_category_id' => $cat->id, 'statut' => 'actif']);
    }

    public function test_page_and_rights(): void
    {
        $this->actingAs($this->admin)->get('/administration/import-export')->assertOk()->assertSee('Exporter (Excel)');
        $this->actingAs($this->user(Role::AdminNational))->get('/administration/import-export')->assertOk()->assertSee('Choisissez une juridiction');
        foreach ([Role::Agent, Role::Informaticien, Role::Auditeur] as $role) {
            $this->actingAs($this->user($role))->get('/administration/import-export')->assertForbidden();
            $this->actingAs($this->user($role))->get('/administration/export/personnel')->assertForbidden();
        }
    }

    public function test_export_personnel_is_limited_to_own_institution(): void
    {
        $this->staff(['nom' => 'KOUASSI', 'prenoms' => 'Awa', 'matricule' => '111111A', 'telephone' => '0708091011']);
        $this->staff(['nom' => 'AILLEURS', 'matricule' => '999999Z'], $this->b);

        $csv = $this->actingAs($this->admin)->get('/administration/export/personnel')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('N°;Matricule;Nom;Prénoms;Catégorie', $csv);
        $this->assertStringContainsString('111111A;KOUASSI;Awa;"Personnel des greffes"', $csv);
        $this->assertStringContainsString('"=""0708091011"""', $csv); // téléphone protégé pour Excel
        $this->assertStringNotContainsString('AILLEURS', $csv);
    }

    public function test_preview_writes_nothing_then_confirm_applies(): void
    {
        $existant = $this->staff(['nom' => 'KOUASSI', 'matricule' => '111111A', 'fonction' => 'Greffier']);
        $fichier = "Matricule;Nom;Prénoms;Catégorie;Service;Fonction;Téléphone\n"
            ."111 111 A;KOUASSI;Awa;Personnel des greffes;Greffe civil;Greffier en chef;07 08 09 10 11\n"
            .";YAO;Koffi;Contractuels;;Chauffeur;\n"
            .";;Sans nom;Contractuels;;;\n"
            .";KONE;;Catégorie inconnue;;;\n";

        $apercu = $this->deposer('personnel', $fichier)->assertOk()->assertSee('rien n\'a encore été enregistré', false);
        $this->assertSame(['créée' => 1, 'mise à jour' => 1, 'inchangée' => 0, 'refusée' => 2], $apercu->viewData('resultat')['totaux']);
        $this->assertSame('Greffier', $existant->fresh()->fonction);
        $this->assertSame(1, Staff::withoutGlobalScopes()->where('institution_id', $this->a->id)->count());
        $this->assertFalse(Service::withoutGlobalScopes()->where('nom', 'Greffe civil')->exists());

        $this->confirmer('personnel', $apercu)->assertOk()->assertSee('Import enregistré');
        $existant->refresh();
        $this->assertSame('Greffier en chef', $existant->fonction);
        $this->assertSame('0708091011', $existant->telephone);
        $this->assertSame('Greffe civil', $existant->service->nom);
        $this->assertSame('Chauffeur', Staff::withoutGlobalScopes()->where('nom', 'YAO')->first()->fonction);
        $this->assertDatabaseHas('audit_logs', ['action' => 'donnees.import', 'institution_id' => $this->a->id]);

        // Fiche retrouvée par son N° (colonne de l'export) : rien à changer.
        $encore = $this->deposer('personnel', "N°;Nom;Fonction\n{$existant->id};KOUASSI;Greffier en chef\n");
        $this->assertSame(1, $encore->viewData('resultat')['totaux']['inchangée']);
    }

    public function test_cannot_touch_another_institution(): void
    {
        $ailleurs = $this->staff(['nom' => 'AILLEURS'], $this->b);
        $apercu = $this->deposer('personnel', "N°;Nom\n{$ailleurs->id};PIRATE\n");
        $this->assertSame(1, $apercu->viewData('resultat')['totaux']['refusée']);
        $this->confirmer('personnel', $apercu);
        $this->assertSame('AILLEURS', $ailleurs->fresh()->nom);
    }

    public function test_reads_excel_ansi_files_with_commas(): void
    {
        $fichier = mb_convert_encoding("Service,Agents\nGreffe pénal,0\nSecrétariat,0\n", 'Windows-1252', 'UTF-8');
        $this->confirmer('services', $this->deposer('services', $fichier));
        $this->assertTrue(Service::withoutGlobalScopes()->where('institution_id', $this->a->id)->where('nom', 'Greffe pénal')->exists());
        $this->assertTrue(Service::withoutGlobalScopes()->where('institution_id', $this->a->id)->where('nom', 'Secrétariat')->exists());
    }

    public function test_equipment_import_never_changes_status_or_assignment(): void
    {
        $type = EquipmentType::first();
        $e = $this->equipment($this->a, ['numero_inventaire' => 'TPI-A-0001', 'designation' => 'Ancien', 'statut' => EquipmentStatus::Affecte, 'bureau' => 'B1']);
        $fichier = "N° inventaire;Type;Désignation;Bureau;Statut;Prix (FCFA)\n"
            ."TPI-A-0001;{$type->nom};PC portable;B9;En stock;450 000\n"
            .";{$type->nom};Imprimante neuve;B2;;\n";

        $apercu = $this->deposer('equipements', $fichier);
        $this->assertSame(1, $apercu->viewData('resultat')['totaux']['créée']);
        $this->confirmer('equipements', $apercu);

        $e->refresh();
        $this->assertSame('PC portable', $e->designation);
        $this->assertSame(450000, $e->prix_achat);
        $this->assertSame(EquipmentStatus::Affecte, $e->statut);
        $this->assertSame('B1', $e->bureau);
        $neuf = Equipment::withoutGlobalScopes()->where('designation', 'Imprimante neuve')->first();
        $this->assertSame(EquipmentStatus::EnStock, $neuf->statut);
        $this->assertNotEmpty($neuf->numero_inventaire);
        $this->assertDatabaseHas('equipment_movements', ['equipment_id' => $neuf->id, 'type' => 'reception']);
    }

    public function test_consumable_stock_changes_only_through_movements(): void
    {
        $c = Consumable::withoutGlobalScopes()->create(['institution_id' => $this->a->id, 'reference' => 'HP-85A', 'designation' => 'Toner', 'categorie' => 'toner', 'stock' => 4, 'seuil_alerte' => 2]);
        $fichier = "Référence;Désignation;Catégorie;Stock\nHP-85A;Toner HP 85A;Toner;40\nCAN-728;Toner Canon;toner;6\n";
        $apercu = $this->deposer('consommables', $fichier);
        $this->assertStringContainsString('Stock non modifié', collect($apercu->viewData('resultat')['lignes'])->pluck('remarque')->join(' '));
        $this->confirmer('consommables', $apercu);

        $this->assertSame(4, $c->fresh()->stock);
        $this->assertSame('Toner HP 85A', $c->fresh()->designation);
        $nouveau = Consumable::withoutGlobalScopes()->where('reference', 'CAN-728')->first();
        $this->assertSame(6, $nouveau->stock);
        $this->assertDatabaseHas('consumable_movements', ['consumable_id' => $nouveau->id, 'sens' => 'entree', 'quantite' => 6]);
    }

    public function test_missing_columns_and_expired_preview(): void
    {
        $this->deposer('personnel', "Colonne;Autre\na;b\n")->assertSessionHasErrors('fichier');
        $this->actingAs($this->admin)->post('/administration/import/personnel/confirmer', ['jeton' => '9b2f2c4e-7d4a-4c1e-9a43-1e2b3c4d5e6f'])
            ->assertRedirect('/administration/import-export');
    }

    public function test_national_admin_imports_for_chosen_institution(): void
    {
        $nat = $this->user(Role::AdminNational);
        $r = $this->actingAs($nat)->post('/administration/import/services', ['fichier' => $this->csv("Service\nParquet\n"), 'institution' => $this->b->id]);
        $this->confirmer('services', $r, $nat);
        $this->assertTrue(Service::withoutGlobalScopes()->where('institution_id', $this->b->id)->where('nom', 'Parquet')->exists());
        $this->assertFalse(Service::withoutGlobalScopes()->where('institution_id', $this->a->id)->where('nom', 'Parquet')->exists());
    }
}
