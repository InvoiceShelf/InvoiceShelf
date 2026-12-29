<?php

namespace App\Domains\Accounts\Http\Controllers\Admin;

use App\Domains\Accounts\Application\CompanyService;
use App\Domains\Accounts\Contracts\CompanyAddressWriter;
use App\Domains\Accounts\Http\Requests\AdminCompanyRequest;
use App\Domains\Accounts\Http\Requests\CompaniesRequest;
use App\Domains\Accounts\Http\Resources\CompanyResource;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\RolePreset;
use App\Domains\Accounts\Models\User;
use App\Platform\Http\Controller;
use App\Support\SafeOrderBy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Silber\Bouncer\Database\Role;

class CompaniesController extends Controller
{
    public function __construct(
        private readonly CompanyService $companyService,
        private readonly CompanyAddressWriter $companyAddressWriter,
    ) {}

    public function index(Request $request)
    {
        $companies = Company::query()
            ->with(['owner', 'address'])
            ->when($request->has('search'), function ($query) use ($request) {
                $query->where('name', 'like', '%'.$request->search.'%');
            })
            ->when($request->has('orderByField') && $request->has('orderBy'), function ($query) use ($request) {
                SafeOrderBy::apply($query, $request->orderByField, $request->orderBy, 'name');
            }, function ($query) {
                $query->orderBy('name', 'asc');
            })
            ->paginate($request->input('limit', 10));

        return CompanyResource::collection($companies);
    }

    public function show(Company $company)
    {
        $company->load(['owner', 'address']);

        return new CompanyResource($company);
    }

    /**
     * A new company for any user on the installation, who becomes its owner.
     */
    public function create(AdminCompanyRequest $request): JsonResponse
    {
        $company = DB::transaction(function () use ($request): Company {
            $company = $this->companyService->createFor(
                User::query()->findOrFail($request->validated('owner_id')),
                $request->companyAttributes(),
                (int) $request->validated('currency'),
            );

            if ($request->validated('address')) {
                $this->companyAddressWriter->upsert($company, $request->validated('address'));
            }

            return $company;
        });

        return (new CompanyResource($company->load(['owner', 'address'])))->response()->setStatusCode(201);
    }

    /**
     * The company's details, and its owner: a new one joins the company with
     * the owner role, whether or not they were a member before.
     */
    public function update(AdminCompanyRequest $request, Company $company)
    {
        DB::transaction(function () use ($request, $company): void {
            $company->update($request->companyAttributes());

            if ((int) $request->validated('owner_id') !== (int) $company->owner_id) {
                $this->companyService->transferOwnership(
                    $company,
                    User::query()->findOrFail($request->validated('owner_id')),
                );
            }

            if ($request->validated('address')) {
                $this->companyAddressWriter->upsert($company, $request->validated('address'));
            }
        });

        $company->load(['owner', 'address']);

        return new CompanyResource($company);
    }

    public function store(CompaniesRequest $request)
    {
        $this->authorize('create company');

        $company = $this->companyService->createFor(
            $request->user(),
            $request->getCompanyPayload(),
            (int) $request->validated('currency'),
        );

        if ($request->address) {
            $this->companyAddressWriter->upsert($company, $request->validated('address'));
        }

        return new CompanyResource($company);
    }

    public function destroy(Request $request)
    {
        $company = Company::query()->find($request->header('company'));

        $this->authorize('delete company', $company);

        if ($company->name !== $request->input('name')) {
            return respondJson(
                'company_name_must_match_with_given_name',
                'Company name must match with given name'
            );
        }

        $this->companyService->delete($company);

        return response()->json([
            'success' => true,
        ]);
    }

    public function userCompanies(Request $request)
    {
        return CompanyResource::collection($request->user()->companies);
    }

    /**
     * The roles a user can hold in a company, for the super administrator's
     * membership picker: Owner, then the presets, then the company's own.
     */
    public function roles(Company $company): JsonResponse
    {
        $roles = Role::query()->withoutGlobalScopes()
            ->where('scope', $company->id)
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'title' => $role->title ?? $role->name,
                'preset' => RolePreset::keyFromRoleName($role->name),
            ])
            ->sortBy(fn (array $role) => [
                $role['preset'] === RolePreset::OWNER ? 0 : ($role['preset'] !== null ? 1 : 2),
                mb_strtolower($role['title']),
            ])
            ->values();

        return response()->json(['data' => $roles]);
    }
}
