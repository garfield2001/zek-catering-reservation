<?php

namespace App\Http\Requests\ReservationRequest;

use App\Services\ReservationRequest\PhilippineMobileNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SendCustomerTrackingVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'max:32'],
            'mobile_number' => ['required', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || app(PhilippineMobileNumber::class)->normalize($value) === null) {
                    $fail('Enter a valid Philippine mobile number, such as 09171234567.');
                }
            }],
        ];
    }
}
