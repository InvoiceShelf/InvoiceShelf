<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        $companies = $this->visibleCompanies($request);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'contact_name' => $this->contact_name,
            'company_name' => $this->company_name,
            'website' => $this->website,
            'enable_portal' => $this->enable_portal,
            'currency_id' => $this->currency_id,
            'facebook_id' => $this->facebook_id,
            'google_id' => $this->google_id,
            'github_id' => $this->github_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'avatar' => $this->avatar,
            'is_owner' => $this->isOwner(),
            'manages_installation' => $this->managesInstallation(),
            'roles' => $this->roles,
            'formatted_created_at' => $this->formattedCreatedAt,
            'currency' => $this->when($this->currency()->exists(), function () {
                return new CurrencyResource($this->currency);
            }),
            'companies' => $this->when($companies->isNotEmpty(), function () use ($companies) {
                return CompanyResource::collection($companies);
            }),
        ];
    }

    /**
     * The companies the reader may see this person in: all of them on their own
     * account, and otherwise only the ones the two share. Colleagues and
     * the authors of documents are read by people from a single company.
     */
    private function visibleCompanies(Request $request): Collection
    {
        $reader = $request->user();

        if (! $reader instanceof User) {
            return collect();
        }

        if ($reader->is($this->resource)) {
            return $this->resource->companies;
        }

        return $this->resource->companies->whereIn('id', $reader->companies->modelKeys())->values();
    }
}
