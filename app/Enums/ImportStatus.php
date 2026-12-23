<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Uploaded = 'uploaded';
    case Checked = 'checked';
    case Importing = 'importing';
    case Completed = 'completed';
    case Undone = 'undone';
    // An upload that was never finished and has been cleaned up.
    case Expired = 'expired';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
