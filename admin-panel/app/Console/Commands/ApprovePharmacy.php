<?php

namespace App\Console\Commands;

use App\Models\Restaurant;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;

class ApprovePharmacy extends Command
{
    protected $signature = 'pharmacy:approve
        {restaurant : Restaurant (store) id}
        {--license= : Drug licence number}
        {--pharmacist= : Pharmacist name}
        {--registration= : Pharmacist registration number}
        {--revoke : Remove pharmacy approval instead}';

    protected $description = 'Approve (or revoke) a store as a verified pharmacy that can receive prescription requests';

    public function handle(): int
    {
        $restaurant = Restaurant::find($this->argument('restaurant'));
        if (! $restaurant) {
            $this->error('Restaurant not found.');

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $restaurant->update(['pharmacy_verified_at' => null]);
            $this->info("Pharmacy approval revoked for #{$restaurant->id} {$restaurant->name}.");

            return self::SUCCESS;
        }

        $license = $this->option('license') ?: $restaurant->drug_license_number;
        $pharmacist = $this->option('pharmacist') ?: $restaurant->pharmacist_name;
        if (blank($license) || blank($pharmacist)) {
            $this->error('A drug licence number (--license) and pharmacist name (--pharmacist) are required.');

            return self::FAILURE;
        }

        $restaurant->update([
            'service_type' => 'pharmacy',
            'drug_license_number' => $license,
            'pharmacist_name' => $pharmacist,
            'pharmacist_registration_no' => $this->option('registration') ?: $restaurant->pharmacist_registration_no,
            'pharmacy_verified_at' => now(),
        ]);

        Role::findOrCreate('pharmacist', 'web');
        $restaurant->owner?->assignRole('pharmacist');

        $this->info("Approved #{$restaurant->id} {$restaurant->name} as a pharmacy. Owner can now sign in with the pharmacist role.");

        return self::SUCCESS;
    }
}
