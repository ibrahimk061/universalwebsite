<?php

namespace App\Http\Requests\Api\V1\Orders;

use App\Domain\Orders\Services\OrderPlacementService;
use App\Domain\Orders\Services\PlaceOrderData;
use App\Domain\Shipping\Services\BangladeshGeo;
use App\Support\Phone\BangladeshPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** POST /orders (docs/API_CONTRACT.md §5). No price fields are accepted. */
class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'min:2', 'max:120'],
            'customer.phone' => ['required', 'string', 'max:20'],
            'customer.email' => ['nullable', 'email:rfc', 'max:191'],
            'address' => ['required', 'array'],
            'address.district' => ['required', 'string', 'max:64'],
            'address.police_station' => ['required', 'string', 'max:64'],
            'address.address_line' => ['required', 'string', 'min:5', 'max:255'],
            'address.landmark' => ['nullable', 'string', 'max:255'],
            'shipping_method_id' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::in(OrderPlacementService::PAYMENT_METHODS)],
            'customer_note' => ['nullable', 'string', 'max:500'],
            'expected_total' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if (BangladeshPhone::normalize($this->string('customer.phone')->toString()) === null) {
                $validator->errors()->add('customer.phone', 'Enter a valid Bangladeshi mobile number, e.g. 01XXXXXXXXX.');
            }
            $district = BangladeshGeo::district($this->string('address.district')->toString());
            if ($district === null) {
                $validator->errors()->add('address.district', 'Choose a district from the list.');
            } elseif (BangladeshGeo::policeStation($district, $this->string('address.police_station')->toString()) === null) {
                $validator->errors()->add('address.police_station', 'Choose a police station from the list.');
            }
        }];
    }

    public function toData(): PlaceOrderData
    {
        $district = (string) BangladeshGeo::district($this->string('address.district')->toString());

        return new PlaceOrderData(
            name: trim($this->string('customer.name')->toString()),
            phone: (string) BangladeshPhone::normalize($this->string('customer.phone')->toString()),
            email: $this->filled('customer.email') ? strtolower(trim($this->string('customer.email')->toString())) : null,
            district: $district,
            policeStation: (string) BangladeshGeo::policeStation($district, $this->string('address.police_station')->toString()),
            addressLine: trim($this->string('address.address_line')->toString()),
            landmark: $this->filled('address.landmark') ? trim($this->string('address.landmark')->toString()) : null,
            shippingMethodId: $this->integer('shipping_method_id'),
            paymentMethod: $this->string('payment_method')->toString(),
            customerNote: $this->filled('customer_note') ? trim($this->string('customer_note')->toString()) : null,
            expectedTotal: $this->integer('expected_total'),
            ipAddress: $this->ip(),
            userAgent: $this->userAgent(),
        );
    }
}
