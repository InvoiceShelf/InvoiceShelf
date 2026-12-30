<?php

namespace App\Domains\Accounts\Application;

use App\Domains\Accounts\Contracts\MemberReferencesCleaner;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use Illuminate\Support\Collection;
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
        $this->updateAccount($user, $attributes);

        $memberships = collect($companies);

        $elsewhere = $user->companies()
            ->whereNotIn('companies.id', $managedCompanyIds)
            ->pluck('companies.id');

        $changes = $user->companies()->sync($elsewhere->merge($memberships->pluck('id'))->unique()->values());

        // Access granted to outside clients inside a company the account just
        // left ends with the membership.
        foreach ($changes['detached'] as $companyId) {
            $this->endMembership($user, (int) $companyId);
        }

        $this->grantRoles($user, $memberships);

        return $user;
    }

    /**
     * Take the named accounts out of a company.
     *
     * An account that is of no use anywhere else is erased with it: everything
     * it authored outlives it, left standing with no author, and only the
     * preferences rows, the single sign-on links and the account itself go.
     * One that belongs to another company, owns one or runs the platform only
     * loses this membership. Ids naming nobody, and the caller's own, are
     * skipped.
     *
     * @param  array<int, int|string>  $ids
     */
    public function delete(array $ids, int $companyId, User $by): bool
    {
        foreach ($ids as $id) {
            $member = User::find($id);

            if ($member === null || $member->is($by)) {
                continue;
            }

            if ($this->isNeededOutside($member, $companyId)) {
                $member->companies()->detach($companyId);
                $this->endMembership($member, $companyId);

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

    private function isNeededOutside(User $member, int $companyId): bool
    {
        return $member->isSuperAdmin()
            || $member->companies()->where('companies.id', '<>', $companyId)->exists()
            || Company::query()->where('owner_id', $member->id)->exists();
    }

    /**
     * The account alone. A new password signs it out everywhere else.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateAccount(User $user, array $attributes): void
    {
        $user->update($attributes);

        if ($user->wasChanged('password')) {
            $user->revokeOtherTokens();
            $this->accessRevoker->revokeUser($user->id);
        }
    }

    /**
     * Give the account exactly the one role each company named, discarding any
     * role it already held in that company.
     *
     * @param  Collection<int, array{id: int, role: string}>  $memberships
     */
    private function endMembership(User $user, int $companyId): void
    {
        // Access granted to outside clients inside a company the account just
        // left ends with the membership.
        $this->accessRevoker->revokeCompany($user->id, $companyId);

        // Or an invitation back into the company would restore the old
        // role next to the new one.
        BouncerFacade::scope()->onceTo($companyId, function () use ($user): void {
            BouncerFacade::sync($user)->roles([]);
        });
    }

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
