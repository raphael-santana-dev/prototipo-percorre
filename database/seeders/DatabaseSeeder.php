<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            UserSeeder::class,
            SystemPermissionsAndFeaturesSeeder::class,
            EtapaSeeder::class,
            StatusInscricaoBaseSeeder::class,
            UnidadesTesteSeeder::class,
            CursosTesteSeeder::class,
            EmpresasSeeder::class,
            Ciclo2026Seeder::class,
            CamposFormularioSeeder::class,
            SystemTaskConfigSeeder::class,
            TemplatesMatriculaSeeder::class,
            AutomacaoMatriculaSeeder::class,
            ComunicacaoTemplatesSeeder::class,
            HelpdeskTemplatesSeeder::class,
            CompanyUsersSeeder::class,
            MaisStatusInscricaoSeeder::class,
            InscricaoRecebidaTemplateSeeder::class,
            // InscricoesSeeder::class,
            ConteudoSeeder::class,
            // CentroCustoSeeder::class,
            // NaturezaSeeder::class,
            PermissoesFeaturesSeeder::class,
            TarefasAclSeeder::class,
            FinanceiroPermissionsSeeder::class,
            MenuPermissionsSeeder::class,
            VincularPermissoesDevSeeder::class,
            AtivarNovasFeaturesSeeder::class,
        ]);
    }
}
