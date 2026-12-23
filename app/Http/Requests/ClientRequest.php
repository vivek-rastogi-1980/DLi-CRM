<?php

namespace App\Http\Requests;

use App\Enums\ClientStatus;
use App\Support\Format;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked before validation, so that a rep cannot tell another rep's client from a missing one.
        if ($client = $this->route('client')) {
            Gate::authorize('update', $client);
        }

        return true;
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'phone' => ['bail', 'nullable', 'required_without:email', 'string', 'max:50', $this->phoneRule()],
            'whatsapp' => ['bail', 'nullable', 'string', 'max:50', $this->phoneRule()],
            'email' => ['nullable', 'required_without:phone', 'string', 'email', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:2000'],
            'source' => ['nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'required', Rule::enum(ClientStatus::class)],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];

        if ($this->user()->isAdmin()) {
            $rules['owner_id'] = ['sometimes', 'required', 'integer', $this->ownerRule()];
        }

        if ($this->isMethod('post') && $this->boolean('create_deal')) {
            $rules += [
                'deal_title' => ['required', 'string', 'max:255'],
                'deal_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
                'deal_expected_close_date' => ['nullable', 'date_format:Y-m-d'],
                'deal_next_action' => ['required', 'string', 'max:255'],
                'deal_next_action_at' => ['required', 'date_format:Y-m-d H:i,Y-m-d\TH:i'],
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'phone.required_without' => 'Enter a phone number or an email.',
            'email.required_without' => 'Enter a phone number or an email.',
        ];
    }

    public function attributes(): array
    {
        return [
            'whatsapp' => 'WhatsApp number',
            'owner_id' => 'owner',
            'deal_title' => 'deal title',
            'deal_value' => 'deal value',
            'deal_expected_close_date' => 'expected close date',
            'deal_next_action' => 'next action',
            'deal_next_action_at' => 'next action date',
        ];
    }

    /** @return array<string, mixed> */
    public function clientData(): array
    {
        return collect($this->validated())
            ->only(['name', 'company', 'phone', 'whatsapp', 'email', 'city', 'address', 'source', 'status', 'notes'])
            ->all();
    }

    /** @return array<string, mixed>|null */
    public function dealData(): ?array
    {
        if (! $this->boolean('create_deal')) {
            return null;
        }

        return [
            'title' => $this->validated('deal_title'),
            'value' => $this->validated('deal_value') ?? 0,
            'expected_close_date' => $this->validated('deal_expected_close_date'),
            'next_action' => $this->validated('deal_next_action'),
            'next_action_at' => Format::parseLocal($this->validated('deal_next_action_at')),
        ];
    }

    private function phoneRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (PhoneNumber::normalize($value) === null) {
                $fail('Enter a full phone number, such as 98765 43210.');
            }
        };
    }

    /** Only active users can be given clients, but an unchanged owner is always accepted. */
    private function ownerRule(): mixed
    {
        $current = $this->route('client')?->owner_id;

        return Rule::exists('users', 'id')->where(fn ($query) => $query
            ->where(fn ($query) => $query->where('is_active', true)->when($current, fn ($query) => $query->orWhere('id', $current))));
    }
}
