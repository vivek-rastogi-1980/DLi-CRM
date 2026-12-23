<?php

namespace App\Console\Commands;

use App\Enums\ImportStatus;
use App\Models\Import;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanUpImports extends Command
{
    protected $signature = 'crm:clean-up-imports';

    protected $description = 'Delete uploaded files, and the rows of imports that were never started, after 24 hours.';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $limit = now()->subHours(config('crm.import.expire_hours'));

        Import::whereNotNull('stored_path')->where('created_at', '<', $limit)->each(function (Import $import) use ($disk) {
            $disk->delete($import->stored_path);
            $import->stored_path = null;

            // An import that has started keeps its rows and can still be finished.
            if (in_array($import->status, [ImportStatus::Uploaded, ImportStatus::Checked], true)) {
                $import->rows()->delete();
                $import->status = ImportStatus::Expired;
            }
            $import->save();
        });

        // Files that no import refers to, for example after a failed upload.
        $known = Import::whereNotNull('stored_path')->pluck('stored_path')->flip();
        foreach ($disk->files('imports') as $file) {
            if (! $known->has($file) && $disk->lastModified($file) < $limit->getTimestamp()) {
                $disk->delete($file);
            }
        }

        return self::SUCCESS;
    }
}
