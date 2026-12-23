<?php

/*
|--------------------------------------------------------------------------
| CRM settings
|--------------------------------------------------------------------------
|
| Regional defaults and business settings, kept in one place. Times are
| stored in the database in UTC and shown in the time zone below.
|
*/

return [

    'timezone' => 'Asia/Kolkata',

    // PHP date formats used on screen, and the matching Excel format.
    'date_format' => 'd/m/Y',
    'datetime_format' => 'd/m/Y, g:i A',
    'excel_date_format' => 'dd/mm/yyyy',

    'currency' => 'INR',
    'currency_symbol' => '₹',

    'phone_country_code' => '91',
    // Number of digits in a national phone number, without the leading 0.
    'phone_national_length' => 10,

    // Suggested client sources. Any other text is accepted too.
    'sources' => [
        'Referral',
        'Website',
        'Phone',
        'WhatsApp',
        'Exhibition',
        'Social media',
        'Other',
    ],

    'per_page' => 25,

    // Most cards drawn in one pipeline column. Totals always cover every deal.
    'board_cards_per_stage' => 100,

    'import' => [
        'max_file_kb' => 10 * 1024,
        'max_rows' => 5000,
        // Rows handled in each request while importing.
        'batch_size' => 100,
        // An unfinished upload is deleted after this many hours.
        'expire_hours' => 24,
        // Largest size a workbook may unpack to, as protection against zip bombs.
        'max_unpacked_mb' => 200,
    ],

];
