<?php

namespace Tests;

use App\Domains\Accounts\Application\CompanyService;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use Laravel\Sanctum\Sanctum;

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
    $company = app(CompanyService::class)->createFor($owner, ['name' => $name], 1);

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
