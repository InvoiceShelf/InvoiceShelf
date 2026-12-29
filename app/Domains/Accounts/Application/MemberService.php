<?php

namespace App\Domains\Accounts\Application;

use App\Domains\Accounts\Contracts\MemberReferencesCleaner;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Silber\Bouncer\BouncerFacade;

/**
 * Every write behind the member endpoints: filing a staff account, pointing it
 * at a set of companies, and erasing one outright.
 *
 * A submitted membership list is authoritative rather than additive — a company
 * left off the list is detached — and each entry names the single role the
 * account is to hold inside that company, displacing whatever it held there
 * before.
 *
 * Roles are handed out inside each company's own Bouncer scope, which is put
 * back afterwards, so this works the same from a company request and from the
 * super administrator's, which has none. Leaving a company takes the role held
 * there with it.
 */
class MemberService
{
    public function __construct(
        private readonly MemberReferencesCleaner $memberReferencesCleaner,
        private readonly AccessRevoker $accessRevoker,
    ) {}

    /**
     * File a new account and place it in the listed companies.
     *
     * Its language preference is written as the sentinel `default`, so the new
     * member reads the app in whatever language their company is set to rather
     * than in a frozen copy of the language whoever added them was using.
     *
     * @param  array<string, mixed>  $attributes
     * @param  iterable<int, array{id: int, role: string}>  $companies
     */
    public function create(array $attributes, iterable $companies): User
    {
        $member = User::create($attributes);

        $member->setSettings(['language' => 'default']);

        $memberships = collect($companies);

        $member->companies()->sync($memberships->pluck('id'));

        $this->grantRoles($member, $memberships);

        return $member;
    }

    /**
     * Overwrite an account and re-point it at the listed companies.
     *
     * Only memberships in the companies the caller manages are replaced: one of
     * those left off the list is detached, and the roles held there are left
     * behind, since the role sync below only visits companies still on the
     * list. Memberships in any other company stay as they are.
     *
     * @param  array<string, mixed>  $attributes
     * @param  iterable<int, array{id: int, role: string}>  $companies
     * @param  array<int, int>  $managedCompanyIds
     */
    public function update(User $user, array $attributes, iterable $companies, array $managedCompanyIds): User
    {
        $user->update($attributes);

        $memberships = collect($companies);

        $elsewhere = $user->companies()
            ->whereNotIn('companies.id', $managedCompanyIds)
            ->pluck('companies.id');

        $changes = $user->companies()->sync($elsewhere->merge($memberships->pluck('id'))->unique()->values());

        foreach ($changes['detached'] as $companyId) {
            $this->leave($user, (int) $companyId);
        }

        $this->grantRoles($user, $memberships);

        return $user;
    }

    /**
     * Take the named members out of one company.
     *
     * An account that exists only for this company is erased. One that is more
     * than that company's own (a super administrator, a member of another
     * company, the owner of one) only loses the membership and the role here:
     * a company's owner has no say over the rest.
     *
     * @param  array<int, int|string>  $ids
     */
    public function removeFromCompany(array $ids, int $companyId): void
    {
        $ownerId = (int) Company::query()->whereKey($companyId)->value('owner_id');

        DB::transaction(function () use ($ids, $companyId, $ownerId): void {
            foreach (User::query()->whereIn('id', $ids)->whereKeyNot($ownerId)->get() as $member) {
                if (! $this->existsBeyond($member, $companyId)) {
                    $this->delete([$member->id]);

                    continue;
                }

                $member->companies()->detach($companyId);
                $this->leave($member, $companyId);
            }
        });

        BouncerFacade::refresh();
    }

    /**
     * Erase the named accounts, one after another.
     *
     * An id naming nobody is skipped rather than reported. Everything the
     * account authored outlives it: invoices, estimates, contacts, recurring
     * invoices, expenses, payments and catalog entries are left standing with
     * no author against them, and only the preferences rows, the single
     * sign-on links and the account itself actually go.
     *
     * @param  array<int, int|string>  $ids
     */
    public function delete(array $ids): bool
    {
        foreach ($ids as $id) {
            $member = User::find($id);

            if ($member === null) {
                continue;
            }

            $this->memberReferencesCleaner->clear($member);

            $this->accessRevoker->revokeUser($member->id);

            if ($member->settings()->exists()) {
                $member->settings()->delete();
            }

            // No database constraint does this: single sign-on links go with their user.
            $member->ssoIdentities()->delete();

            $member->delete();
        }

        return true;
    }

    /**
     * End what a member held inside a company they were just detached from:
     * access granted to outside clients there, and their role, or an
     * invitation back would restore the old role next to the new one.
     */
    private function leave(User $member, int $companyId): void
    {
        $this->accessRevoker->revokeCompany($member->id, $companyId);

        BouncerFacade::scope()->onceTo($companyId, function () use ($member): void {
            BouncerFacade::sync($member)->roles([]);
        });
    }

    /**
     * Whether the account is more than a member of this one company.
     */
    private function existsBeyond(User $member, int $companyId): bool
    {
        return $member->isSuperAdmin()
            || $member->companies()->where('companies.id', '<>', $companyId)->exists()
            || Company::query()->where('owner_id', $member->id)->whereKeyNot($companyId)->exists();
    }

    /**
     * Give the account exactly the one role each company named, discarding any
     * role it already held in that company.
     *
     * @param  Collection<int, array{id: int, role: string}>  $memberships
     */
    private function grantRoles(User $member, Collection $memberships): void
    {
        foreach ($memberships as $membership) {
            BouncerFacade::scope()->onceTo((int) $membership['id'], function () use ($member, $membership): void {
                BouncerFacade::sync($member)->roles([$membership['role']]);
            });
        }

        BouncerFacade::refresh();
    }
}
