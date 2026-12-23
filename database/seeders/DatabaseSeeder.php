<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Companies\Actions\CreateCompany;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Seeder;

/** Made-up people and companies for local work. Never real customer data. */
final class DatabaseSeeder extends Seeder
{
    public function run(CreateCompany $createCompany): void
    {
        $sunil = User::factory()->create(['name' => 'Sunil', 'email' => 'sunil@example.com']);
        $createCompany->handle($sunil, 'Sample IT Services');
    }
}
