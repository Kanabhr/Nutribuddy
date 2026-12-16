<?php

namespace App\Http\Controllers\Frontend\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\Account\DeleteAddressRequest;
use App\Http\Requests\Frontend\Account\SetDefaultAddressRequest;
use App\Http\Requests\Frontend\StoreAddressRequest;
use App\Http\Requests\Frontend\UpdateAddressRequest;
use App\Models\CustomerAddress;
use App\Services\Access\CustomerAddressService;
use App\Services\Checkout\StateCityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserAddressController extends Controller
{
    public function index(Request $request)
    {
        $addresses = CustomerAddress::where('user_id', $request->user()->id)
            ->latest()
            ->get();

        if ($request->wantsJson()) {
            return response()->json(['data' => $addresses]);
        }

        return view('frontend.account.profile', ['savedAddresses' => $addresses]);
    }

    public function create(StateCityService $stateCityService)
    {
        $states = $stateCityService->checkoutStates();

        return view('frontend.account.address-create', compact('states'));
    }

    public function edit(Request $request, CustomerAddress $address, StateCityService $stateCityService)
    {
        abort_unless((int) $address->user_id === (int) $request->user()->id, 403);

        $states = $stateCityService->checkoutStates();
        $stateInfo = $stateCityService->resolveStateInfo($address->state);
        $selectedState = $stateInfo['name'] ?? (string) $address->state;
        $selectedStateCode = $stateInfo['code'] ?? '';
        $initialCities = $selectedStateCode !== ''
            ? ($stateCityService->checkoutCitiesForState($selectedStateCode) ?? [])
            : [];

        return view('frontend.account.address-edit', compact(
            'address',
            'states',
            'selectedState',
            'selectedStateCode',
            'initialCities'
        ));
    }

    public function update(UpdateAddressRequest $request, CustomerAddress $address): JsonResponse
    {
        abort_unless((int) $address->user_id === (int) $request->user()->id, 403);

        $validated = $request->validated();
        $address->update($validated);
        $request->user()?->syncNameFromInput($address->full_name);
        $request->user()?->syncEmailIfEmpty($address->email);

        return response()->json(['message' => 'Address updated.']);
    }

    public function store(StoreAddressRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $validated['user_id'] = $request->user()->id;
        $validated['country'] = $validated['country'] ?? 'India';
        $validated['email'] = ($validated['email'] ?? null) ?: $request->user()->email;

        // Prevent duplicate addresses by checking unique combination
        $address = CustomerAddress::firstOrCreate(
            [
                'user_id'        => $validated['user_id'],
                'phone'          => $validated['phone'],
                'address_line_1' => $validated['address_line_1'],
                'postal_code'    => $validated['postal_code'],
            ],
            $validated
        );

        $request->user()?->syncNameFromInput($address->full_name);
        $request->user()?->syncEmailIfEmpty($address->email);

        return response()->json(['data' => $address], $address->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(DeleteAddressRequest $request, CustomerAddress $address): JsonResponse
    {
        $address->delete();

        return response()->json(['message' => 'Address deleted.']);
    }

    public function setDefault(SetDefaultAddressRequest $request, CustomerAddress $address, CustomerAddressService $addresses): JsonResponse
    {
        $addresses->setDefault((int) $request->user()->id, (int) $address->id);

        return response()->json(['message' => 'Default address updated.']);
    }
}
