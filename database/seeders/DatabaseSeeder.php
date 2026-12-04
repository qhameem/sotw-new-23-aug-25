<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $this->call([
            RolesAndPermissionsSeeder::class,
            TypeSeeder::class,
            CoreJobSeeder::class,
            CategorySeeder::class,
            UseCaseSeeder::class,
            BroadUseCaseSeeder::class,
            TechStackSeeder::class,
            UserSeeder::class,
            ProductSeeder::class,
            UserProfileSeeder::class,
            VoteSeeder::class,
            AdZoneSeeder::class,
            EmailTemplateSeeder::class,
        ]);
    }
}
