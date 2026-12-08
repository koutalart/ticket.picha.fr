<?php

declare(strict_types=1);

namespace HiEvents\Http\Request\Sms;

use HiEvents\Http\Request\BaseRequest;

class SubscribeToSmsListRequest extends BaseRequest
{
    public function rules(): array
    {
        if ($this->filled('website')) {
            return ['website' => ['nullable']];
        }

        return [
            'first_name' => ['required', 'string', 'max:100', 'not_regex:/[<>]/'],
            'phone' => ['required', 'string', 'max:25'],
            'source' => ['nullable', 'string', 'max:100'],
            'consent' => ['required', 'accepted'],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'consent.required' => __('Please accept to receive SMS.'),
            'consent.accepted' => __('Please accept to receive SMS.'),
        ];
    }
}
