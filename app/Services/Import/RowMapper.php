<?php

namespace App\Services\Import;

use App\Enums\ClientStatus;
use App\Models\Client;
use App\Support\Format;
use App\Support\PhoneNumber;

/** Turns the cells of one spreadsheet row into client data, and checks it. */
class RowMapper
{
    private const MAX_LENGTHS = [
        'name' => 255, 'company' => 255, 'phone' => 50, 'whatsapp' => 50, 'email' => 255, 'city' => 100,
        'address' => 2000, 'source' => 100, 'notes' => 10000,
    ];

    /**
     * @param  array<int, string>  $cells
     * @param  array<int|string, string>  $fields  Field for each matched column
     * @return array{data: array<string, string>, errors: list<string>} Data holds only the cells that are not empty
     */
    public function map(array $cells, array $fields): array
    {
        $data = [];
        foreach ($fields as $column => $field) {
            $value = trim($cells[$column] ?? '');
            if ($value !== '') {
                $data[$field] = $value;
            }
        }

        $errors = $this->check($data);

        if (isset($data['status'])) {
            $data['status'] = self::status($data['status'])?->value ?? $data['status'];
        }
        foreach (['email', 'owner_email'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = Client::normalizeEmail($data[$field]);
            }
        }

        return ['data' => $data, 'errors' => $errors];
    }

    /**
     * @param  array<string, string>  $data
     * @return list<string>
     */
    private function check(array $data): array
    {
        $errors = [];

        if (! isset($data['name'])) {
            $errors[] = 'Name is missing.';
        }
        if (! isset($data['phone']) && ! isset($data['email'])) {
            $errors[] = 'Phone and email are both missing.';
        }
        foreach (['phone' => 'phone', 'whatsapp' => 'WhatsApp'] as $field => $label) {
            if (isset($data[$field]) && PhoneNumber::normalize($data[$field]) === null) {
                $errors[] = PhoneNumber::lostDigits($data[$field])
                    ? "Excel shortened the {$label} number to {$data[$field]}, so some digits are lost."
                    : "\"{$this->short($data[$field])}\" is not a full {$label} number.";
            }
        }
        if (isset($data['email']) && ! filter_var($data['email'], FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE)) {
            $errors[] = "\"{$this->short($data['email'])}\" is not a valid email.";
        }
        if (isset($data['status']) && ! self::status($data['status'])) {
            $errors[] = "\"{$this->short($data['status'])}\" is not a status. Use Lead, Active or Inactive.";
        }
        if (isset($data['created_on'])) {
            $date = Format::parseSheetDate($data['created_on']);
            if (! $date) {
                $errors[] = "\"{$this->short($data['created_on'])}\" is not a date in DD/MM/YYYY form.";
            } elseif ($date->toDateString() > Format::now()->toDateString()) {
                $errors[] = 'Date added is in the future.';
            }
        }
        foreach (self::MAX_LENGTHS as $field => $length) {
            if (mb_strlen($data[$field] ?? '') > $length) {
                $errors[] = ColumnMatcher::FIELDS[$field]." is longer than {$length} characters.";
            }
        }

        return $errors;
    }

    private static function status(string $value): ?ClientStatus
    {
        return ClientStatus::tryFrom(ucfirst(mb_strtolower($value)));
    }

    private function short(string $value): string
    {
        return str($value)->limit(40)->toString();
    }
}
