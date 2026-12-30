<?php

namespace Tests;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

/**
 * A basic assert example.
 */
function assertExample(): void
{
    test()->assertTrue(true);
}

/**
 * A second company on the installation, with an owner who runs nothing else.
 *
 * @return array{0: Company, 1: User}
 */
function otherCompany(string $name = 'Other Company'): array
{
    $owner = User::factory()->create(['role' => 'user']);
    $company = Company::factory()->create([
        'name' => $name,
        'slug' => Str::slug($name),
        'owner_id' => $owner->id,
    ]);
    $company->setupDefaultData();

    $owner->companies()->attach($company->id);
    BouncerFacade::scope()->to($company->id);
    BouncerFacade::sync($owner)->roles(['super admin']);

    return [$company, $owner];
}

/**
 * Send the next requests as this user, acting in this company.
 */
function actingInCompany(User $user, Company $company): void
{
    Sanctum::actingAs($user, ['*']);
    test()->withHeaders(['company' => (string) $company->id]);
}
