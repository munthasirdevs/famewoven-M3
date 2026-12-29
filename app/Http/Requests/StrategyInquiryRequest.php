<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StrategyInquiryRequest extends FormRequest
{
    public const GOALS = [
        'ecommerce-sales' => 'Increase sales',
        'new-launch' => 'Launch a product or feature',
        'ugc-ads' => 'Create videos for paid ads',
        'brand-awareness' => 'Reach a new audience',
        'app-installs' => 'Get more signups or installs',
        'not-sure' => 'Not sure yet',
    ];

    public const BUDGETS = [
        'Not Sure Yet',
        'Under $2K',
        '$2K to $5K',
        '$5K to $10K',
        '$10K to $20K',
        '$20K+',
    ];

    protected function prepareForValidation(): void
    {
        if ($this->routeIs('collaboration.brand')) {
            $this->mergeIfMissing(['goal' => 'not-sure', 'budget' => 'Not Sure Yet']);
        }
    }

    public function rules(): array
    {
        $public = $this->routeIs('contact.store', 'collaboration.brand');

        return [
            'name' => 'required|string|max:255',
            'company_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:50',
            'goal' => $public ? ['required', 'string', Rule::in(array_keys(self::GOALS))] : 'required|string|max:255',
            'budget' => $public ? ['required', 'string', Rule::in(self::BUDGETS)] : 'required|string|max:255',
            'service' => ['nullable', 'string', Rule::in(array_keys(config('service_catalog')))],
            'submission_id' => $public ? ['nullable', 'uuid'] : ['exclude'],
            'details' => 'required|string',
        ];
    }
}
