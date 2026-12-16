<?php

namespace Database\Seeders;

use App\Facades\Hashids;
use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use App\Space\InstallUtils;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Silber\Bouncer\BouncerFacade;

class UsersTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // No known default password: until the wizard finishes, anyone who
        // knew it had a super-admin login on a half-installed instance.
        // The wizard sets the real password in its account step; set
        // INSTALL_ADMIN_PASSWORD to choose the seeded one explicitly.
        $password = env('INSTALL_ADMIN_PASSWORD') ?: Str::password();

        if (isset($this->command) && ! env('INSTALL_ADMIN_PASSWORD')) {
            $this->command->warn("Generated installer admin password for admin@invoiceshelf.com: {$password}");
        }

        $user = User::create([
            'email' => 'admin@invoiceshelf.com',
            'name' => 'Jane Doe',
            'role' => 'super admin',
            'password' => $password,
        ]);

        $company = Company::create([
            'name' => 'xyz',
            'owner_id' => $user->id,
            'slug' => 'xyz',
        ]);

        $company->unique_hash = Hashids::connection(Company::class)->encode($company->id);
        $company->save();
        $company->setupDefaultData();
        $user->companies()->attach($company->id);
        BouncerFacade::scope()->to($company->id);

        $user->assign('super admin');

        Setting::setSetting('profile_complete', 0);
        // Set version.
        InstallUtils::setCurrentVersion();
    }
}
