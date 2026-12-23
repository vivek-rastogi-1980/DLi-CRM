<?php

namespace App\Services\Import;

/** Matches column headings in a spreadsheet to client fields. */
class ColumnMatcher
{
    public const FIELDS = [
        'name' => 'Name',
        'company' => 'Company',
        'phone' => 'Phone',
        'whatsapp' => 'WhatsApp number',
        'email' => 'Email',
        'city' => 'City',
        'address' => 'Address',
        'source' => 'Source',
        'status' => 'Status',
        'created_on' => 'Date added',
        'notes' => 'Notes',
        'owner_email' => 'Owner email',
    ];

    private const HEADINGS = [
        'name' => ['name', 'full name', 'client', 'client name', 'customer', 'customer name', 'contact', 'contact name', 'contact person', 'person name', 'lead name', 'party name', 'नाम'],
        'company' => ['company', 'company name', 'business', 'business name', 'firm', 'firm name', 'organisation', 'organization', 'organisation name', 'organization name', 'account name', 'कंपनी'],
        'phone' => ['phone', 'phone no', 'phone number', 'mobile', 'mobile no', 'mobile number', 'mob', 'mob no', 'contact no', 'contact number', 'cell', 'cell no', 'cell number', 'telephone', 'tel', 'tel no', 'ph', 'ph no', 'फोन', 'मोबाइल', 'मोबाइल नंबर'],
        'whatsapp' => ['whatsapp', 'whatsapp no', 'whatsapp number', 'whatsapp mobile', 'whats app', 'whats app no', 'whats app number', 'व्हाट्सएप', 'व्हाट्सएप नंबर'],
        'email' => ['email', 'e mail', 'email id', 'e mail id', 'email address', 'e mail address', 'mail', 'mail id', 'ईमेल'],
        'city' => ['city', 'town', 'location', 'city name', 'शहर'],
        'address' => ['address', 'full address', 'street address', 'postal address', 'पता'],
        'source' => ['source', 'lead source', 'client source', 'reference', 'came from'],
        'status' => ['status', 'client status', 'lead status'],
        'created_on' => ['date', 'date added', 'added on', 'created', 'created on', 'created date', 'lead date', 'enquiry date', 'inquiry date', 'दिनांक'],
        'notes' => ['notes', 'note', 'remarks', 'remark', 'comments', 'comment', 'description', 'requirement'],
        'owner_email' => ['owner email', 'owner', 'assigned to', 'sales rep', 'sales rep email', 'rep email', 'sales person', 'salesperson'],
    ];

    /**
     * @param  array<int, string>  $headers
     * @return array<int, string> Field for each column that was recognised. Each field is used once.
     */
    public function guess(array $headers): array
    {
        $guesses = [];
        foreach ($headers as $column => $header) {
            $heading = self::simplify($header);
            foreach (self::HEADINGS as $field => $names) {
                if ($heading !== '' && in_array($heading, $names, true) && ! in_array($field, $guesses, true)) {
                    $guesses[$column] = $field;
                    break;
                }
            }
        }

        // Without a phone column, the WhatsApp number is the client's phone number.
        $whatsapp = array_search('whatsapp', $guesses, true);
        if ($whatsapp !== false && ! in_array('phone', $guesses, true)) {
            $guesses[$whatsapp] = 'phone';
        }

        return $guesses;
    }

    private static function simplify(string $header): string
    {
        // "Mobile No.*" and "mobile_no" both become "mobile no".
        $text = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower($header));

        return trim($text);
    }
}
