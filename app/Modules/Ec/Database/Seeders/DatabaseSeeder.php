<?php

declare(strict_types=1);

namespace App\Modules\Ec\Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            OrgDemoSeeder::class,
            DemoUserSeeder::class,
            DemoDataSeeder::class,
            AdapterDemoSeeder::class,
            ExtensionDemoSeeder::class,
            TenantSeeder::class,
            DemoCollabSeeder::class,
        ]);
    }
}
