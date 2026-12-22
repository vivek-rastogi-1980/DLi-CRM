<?php

namespace App\Enums;

enum ClientStatus: string
{
    case Lead = 'Lead';
    case Active = 'Active';
    case Inactive = 'Inactive';
}
