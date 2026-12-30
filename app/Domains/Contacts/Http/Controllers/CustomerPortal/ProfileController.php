<?php

namespace App\Domains\Contacts\Http\Controllers\CustomerPortal;

use App\Domains\Accounts\Models\Company;
use App\Domains\Contacts\Application\CustomerService;
use App\Domains\Contacts\Contracts\CustomerAvatarManager;
use App\Domains\Contacts\Http\Requests\CustomerPortal\CustomerProfileRequest;
use App\Domains\Contacts\Http\Resources\CustomerPortal\CustomerResource;
use App\Platform\Http\Controller;
use App\Support\CustomerSession;
use App\Support\Media\SafeFileName;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private readonly CustomerService $customerService,
        private readonly CustomerAvatarManager $customerAvatarManager,
    ) {}

    public function updateProfile(Company $company, CustomerProfileRequest $request)
    {
        $customer = auth('customer')->user();

        $customer = $this->customerService->updateProfile(
            customer: $customer,
            attributes: $request->customerAttributes(),
            shippingAddress: $request->shippingAddress(),
            billingAddress: $request->billingAddress(),
        );
        CustomerSession::remember($customer);

        if ((bool) $request->validated('is_customer_avatar_removed', false)) {
            $this->customerAvatarManager->clear($customer);
        }

        $avatar = $request->file('customer_avatar');

        if ($avatar) {
            $this->customerAvatarManager->replace(
                $customer,
                $avatar->getPathname(),
                SafeFileName::forUpload($avatar),
            );
        }

        return CustomerResource::make($customer);
    }

    public function getUser(Request $request)
    {
        return CustomerResource::make(auth('customer')->user());
    }
}
