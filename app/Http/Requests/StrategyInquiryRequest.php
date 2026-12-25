<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StrategyInquiryRequest extends FormRequest
{
    public const GOALS = [
        'ecommerce-sales' => 'Drive Direct E-Commerce Revenue & Orders',
        'new-launch' => 'Launch a New Collection, Product, or Menu',
        'ugc-ads' => 'Produce UGC Video Assets for Paid Ad Testing',
        'brand-awareness' => 'Saturate Market with Creator Social Proof',
        'app-installs' => 'Acquire App Users / Qualified Signups',
        'not-sure' => 'Not sure yet',
    ];

    public const BUDGETS = [
        'Not sure yet', 'Under $2,000', '$2,000 to $5,000',
        '$5,000 to $10,000', '$10,000 to $20,000', '$20,000+',
    ];

    public function rules(): array
    {
        $public = $this->routeIs('contact.store');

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
