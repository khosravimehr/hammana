<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Production-safe reference data. Demo accounts are only added locally:
     *   php artisan db:seed --class=DemoSeeder
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            LegalDocumentsSeeder::class,
            LocationsSeeder::class,
            ProfileAttributesSeeder::class,
            QuestionnaireSeeder::class,
            MembershipPackageSeeder::class,
            CounselingDocumentTypesSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
