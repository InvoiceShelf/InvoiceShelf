<?php

namespace App\Domains\Accounts\Http\Controllers\Company;

use App\Domains\Accounts\Application\RoleGrantWriter;
use App\Domains\Accounts\Http\Requests\RoleRequest;
use App\Domains\Accounts\Http\Resources\RoleResource;
use App\Domains\Accounts\Models\User;
use App\Platform\Http\Controller;
use App\Support\SafeOrderBy;
use Illuminate\Http\Request;
use Silber\Bouncer\Database\Role;
use Silber\Bouncer\Database\Titles\RoleTitle;

/**
 * The roles a company defines for its own members.
 *
 * Every action is owner-only by way of the role policy. None of the queries or
 * writes below name a company: roles sit inside the Bouncer scope that the
 * bouncer middleware derived from the `company` header, and reads and writes
 * alike inherit it. The listing also forces the header company explicitly: a
 * `company_id` parameter is ignored rather than allowed to widen the scope.
 */
class RolesController extends Controller
{
    /**
     * Machine-readable key reported when a role is still held by someone.
     */
    private const IN_USE_ERROR = 'role_attached_to_users';

    /**
     * Human-readable counterpart of the in-use key.
     */
    private const IN_USE_MESSAGE = 'Roles Attached to user';

    public function __construct(private readonly RoleGrantWriter $grants) {}

    /**
     * Every role visible in the active scope.
     *
     * SafeOrderBy, not orderBy(): the field/direction are request input
     * and a raw orderBy() is a blind-SQLi sink in the ORDER BY clause.
     * The scope is always the active company from the header -- a
     * company_id parameter must not list another company's roles.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Role::class);

        $query = Role::query()->where('scope', $request->header('company'));

        if ($request->has('orderByField')) {
            SafeOrderBy::apply($query, $request['orderByField'], $request['orderBy'] ?? 'desc');
        }

        return RoleResource::collection($query->get());
    }

    /**
     * Define a role and settle its abilities in one go.
     */
    public function store(RoleRequest $request)
    {
        $this->authorize('create', Role::class);

        $role = Role::query()->create($request->getRolePayload());

        $this->grants->sync($role, array_column($request->abilities, 'ability'));

        return RoleResource::make($role);
    }

    /**
     * One role with its current grants.
     */
    public function show(Role $role)
    {
        $this->authorize('view', $role);

        return RoleResource::make($role);
    }

    /**
     * Rename a role and rewrite its grants. The title is derived from the name
     * again, as Bouncer does on create, so the member pickers show the new one.
     */
    public function update(RoleRequest $request, Role $role)
    {
        $this->authorize('update', $role);

        $role->fill($request->getRolePayload());
        $role->title = RoleTitle::from($role)->toString();
        $role->save();

        $this->grants->sync($role, array_column($request->abilities, 'ability'));

        return RoleResource::make($role);
    }

    /**
     * Drop a role, unless somebody in this company still holds it.
     */
    public function destroy(Role $role)
    {
        $this->authorize('delete', $role);

        if (User::whereIs($role->name)->exists()) {
            return respondJson(self::IN_USE_ERROR, self::IN_USE_MESSAGE);
        }

        $role->delete();

        return response()->json(['success' => true]);
    }
}
