<?php

use App\Domains\Accounts\Application\CompanyService;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * Administration → Companies: any super administrator opens companies and
 * hands them to any user, whether or not they own or belong to one themselves.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->company = Company::query()->firstOrFail();
    $this->secondAdmin = User::factory()->create(['role' => 'super admin']);
    $this->stranger = User::factory()->create(['role' => 'user']);
});

/**
 * @return list<string>
 */
function companyRolesOf(User $user, int $companyId): array
{
    return BouncerFacade::scope()->onceTo($companyId, fn () => $user->fresh()->getRoles()->values()->all());
}

test('a second super admin without a company can open one', function () {
    Sanctum::actingAs($this->secondAdmin, ['*']);

    $id = postJson('api/v1/companies', ['name' => 'Second Ltd', 'currency' => 1, 'address' => ['country_id' => 1]])
        ->assertCreated()
        ->json('data.id');

    expect(Company::query()->findOrFail($id)->owner_id)->toBe($this->secondAdmin->id)
        ->and($this->secondAdmin->fresh()->hasCompany($id))->toBeTrue()
        ->and(companyRolesOf($this->secondAdmin, $id))->toBe(['owner']);

    // And it can be worked in straight away.
    getJson('api/v1/customers', ['company' => $id])->assertOk();
});

test('a user who neither owns the company nor is a super admin still cannot open one', function () {
    $this->stranger->companies()->attach($this->company->id);
    Sanctum::actingAs($this->stranger, ['*']);

    postJson('api/v1/companies', ['name' => 'Nope Ltd', 'currency' => 1, 'address' => ['country_id' => 1]], ['company' => $this->company->id])
        ->assertForbidden();
});

test('a super admin opens a company for another user', function () {
    Sanctum::actingAs($this->secondAdmin, ['*']);

    $id = postJson('api/v1/super-admin/companies', [
        'name' => 'Handed Over Ltd',
        'owner_id' => $this->stranger->id,
        'currency' => 3,
        'vat_id' => 'DE123',
        'address' => ['city' => 'Berlin', 'country_id' => null],
    ])->assertCreated()
        ->assertJsonPath('data.owner.id', $this->stranger->id)
        ->json('data.id');

    $company = Company::query()->with('address')->findOrFail($id);

    expect($company->vat_id)->toBe('DE123')
        ->and($company->slug)->toBe('handed-over-ltd')
        ->and($company->unique_hash)->not->toBeEmpty()
        ->and($company->address->city)->toBe('Berlin')
        ->and((int) CompanySetting::getSetting('currency', $id))->toBe(3)
        ->and($this->stranger->fresh()->hasCompany($id))->toBeTrue()
        ->and(companyRolesOf($this->stranger, $id))->toBe(['owner'])
        ->and($this->secondAdmin->fresh()->hasCompany($id))->toBeFalse();
});

test('opening a company needs a free name, a real owner and a real currency', function () {
    Sanctum::actingAs($this->secondAdmin, ['*']);

    postJson('api/v1/super-admin/companies', ['name' => $this->company->name, 'owner_id' => 999999, 'currency' => 999999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'owner_id', 'currency']);
});

test('only a super admin reaches it', function () {
    Sanctum::actingAs($this->stranger, ['*']);

    postJson('api/v1/super-admin/companies', ['name' => 'X Ltd', 'owner_id' => $this->stranger->id, 'currency' => 1])
        ->assertForbidden();
});

test('a company handed to another user is theirs to open and run', function () {
    Sanctum::actingAs($this->secondAdmin, ['*']);
    $formerOwner = User::query()->findOrFail($this->company->owner_id);

    putJson("api/v1/super-admin/companies/{$this->company->id}", [
        'name' => $this->company->name,
        'owner_id' => $this->stranger->id,
    ])->assertOk()->assertJsonPath('data.owner.id', $this->stranger->id);

    expect($this->stranger->fresh()->hasCompany($this->company->id))->toBeTrue()
        ->and(companyRolesOf($this->stranger, $this->company->id))->toBe(['owner'])
        ->and($formerOwner->fresh()->hasCompany($this->company->id))->toBeTrue();

    Sanctum::actingAs($this->stranger->fresh(), ['*']);

    getJson('api/v1/bootstrap', ['company' => $this->company->id])
        ->assertOk()
        ->assertJsonPath('current_company.id', $this->company->id)
        ->assertJsonPath('current_user.is_owner', true);
    getJson('api/v1/customers', ['company' => $this->company->id])->assertOk();
});

test('a member who becomes the owner trades their old role for the owner role', function () {
    $this->stranger->companies()->attach($this->company->id);
    BouncerFacade::scope()->onceTo($this->company->id, fn () => $this->stranger->assign('preset:read-only'));

    app(CompanyService::class)->transferOwnership($this->company, $this->stranger);

    expect(companyRolesOf($this->stranger, $this->company->id))->toBe(['owner'])
        ->and($this->stranger->companies()->count())->toBe(1);
});

test('the owner picker finds users outside every company', function () {
    Sanctum::actingAs($this->secondAdmin, ['*']);

    getJson('api/v1/super-admin/users?search='.urlencode($this->stranger->email))
        ->assertOk()
        ->assertJsonPath('data.0.id', $this->stranger->id);
});

test('the company list ignores a sort that is not a column', function () {
    Sanctum::actingAs($this->secondAdmin, ['*']);

    getJson('api/v1/super-admin/companies?orderBy=asc&orderByField='.urlencode('(select password from users limit 1)'))
        ->assertOk();
});
