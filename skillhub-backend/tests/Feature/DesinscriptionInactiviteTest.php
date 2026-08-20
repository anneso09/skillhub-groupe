<?php

namespace Tests\Feature;

use App\Http\Controllers\FormationController;
use App\Models\Enrollment;
use App\Models\Formation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;


class DesinscriptionInactiviteTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_inscription_inactive_depuis_31_jours_est_supprimee(): void
    {
        $formateur = User::create([
            'nom' => 'Formateur',
            'prenom' => 'Test',
            'email' => 'formateur@test.com',
            'password' => bcrypt('password'),
            'role' => 'formateur',
        ]);

        $apprenant = User::create([
            'nom' => 'Apprenant',
            'prenom' => 'Test',
            'email' => 'apprenant@test.com',
            'password' => bcrypt('password'),
            'role' => 'apprenant',
        ]);

        $formation = Formation::create([
            'titre' => 'Formation Test',
            'description' => 'Formation pour le test de désinscription',
            'categorie' => 'Test',
            'nombre_vues' => 0,
            'niveau' => 'Débutant',
            'formateur_id' => $formateur->id,
        ]);

        $inscription = Enrollment::create([
            'utilisateur_id' => $apprenant->id,
            'formation_id' => $formation->id,
            'progression' => 0,
            'last_activity_at' => now()->subDays(31),
        ]);

        $this->artisan('app:desinscription-inactivite')
            ->expectsOutput('1 désinscription(s) effectuée(s).')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('enrollments', [
            'id' => $inscription->id,
        ]);
    }
    public function test_l_acces_a_une_formation_met_a_jour_la_derniere_activite(): void
{
    $formateur = User::create([
        'nom' => 'Formateur',
        'prenom' => 'Test',
        'email' => 'formateur2@test.com',
        'password' => bcrypt('password'),
        'role' => 'formateur',
    ]);

    $apprenant = User::create([
        'nom' => 'Apprenant',
        'prenom' => 'Test',
        'email' => 'apprenant2@test.com',
        'password' => bcrypt('password'),
        'role' => 'apprenant',
    ]);

    $formation = Formation::create([
        'titre' => 'Formation Test Activité',
        'description' => 'Formation pour tester la dernière activité',
        'categorie' => 'Test',
        'nombre_vues' => 0,
        'niveau' => 'Débutant',
        'formateur_id' => $formateur->id,
    ]);

    $ancienneActivite = now()->subDays(10);

    $inscription = Enrollment::create([
        'utilisateur_id' => $apprenant->id,
        'formation_id' => $formation->id,
        'progression' => 20,
        'last_activity_at' => $ancienneActivite,
    ]);

    // Simule le middleware JWT en injectant l'ID
    // de l'utilisateur connecté dans la Request.
    $request = Request::create(
        "/api/formations/{$formation->id}",
        'GET'
    );

    $request->merge([
        'auth_user_id' => $apprenant->id,
    ]);

    // Appel direct de la méthode show()
    $controller = new FormationController();
    $controller->show($request, $formation->id);

    $inscription->refresh();

    // L'activité doit maintenant être récente.
    $this->assertNotNull($inscription->last_activity_at);
    $this->assertTrue(
        $inscription->last_activity_at->isAfter($ancienneActivite)
    );
}
}