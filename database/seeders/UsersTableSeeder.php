<?php

namespace Database\Seeders;

use App\Domains\Accounts\Application\CompanyService;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Facades\Hashids;
use App\Platform\Operations\Installation\Application\InstallationState;
use App\Platform\Operations\Models\Setting;
use App\Support\Hashids\HashidConnection;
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
        // The wizard signs in with its own token (no password needed) and
        // sets the real credentials in its account step. Set
        // INSTALL_ADMIN_PASSWORD (config installer.headless.admin_password)
        // to choose the seeded password explicitly.
        $explicitPassword = config('installer.headless.admin_password');
        $password = $explicitPassword ?: Str::password();

        if (isset($this->command) && ! $explicitPassword) {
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

        $company->unique_hash = Hashids::connection(HashidConnection::Company->value)->encode($company->id);
        $company->save();
        app(CompanyService::class)->setupDefaults($company);
        $user->companies()->attach($company->id);
        BouncerFacade::scope()->to($company->id);

        $user->assign('owner');

        Setting::setSetting('profile_complete', 0);
        // Set version.
        InstallationState::setCurrentVersion();
    }
}
