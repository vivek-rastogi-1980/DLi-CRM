<?php

namespace App\Http\Controllers;

use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Exceptions\ImportFileException;
use App\Models\Import;
use App\Models\User;
use App\Services\Import\ColumnMatcher;
use App\Services\Import\ImportChecker;
use App\Services\Import\ImportProcessor;
use App\Services\Import\ImportUndoer;
use App\Services\Import\RowMapper;
use App\Services\Import\SheetReader;
use App\Services\SheetWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    private const PREVIEW_ROWS = 20;

    public function index(Request $request): View
    {
        return view('imports.index', [
            'imports' => Import::visibleTo($request->user())
                ->where('status', '!=', ImportStatus::Expired)
                ->with('user')->latest('id')->paginate(config('crm.per_page')),
        ]);
    }

    public function template(SheetWriter $writer): StreamedResponse
    {
        $fields = collect(ColumnMatcher::FIELDS)->except('owner_email');

        return $writer->download('client-import-template.xlsx', $fields->mapWithKeys(fn ($label) => [$label => 'text'])->all(), [
            ['Asha Verma', 'Verma Textiles', '98765 43210', '91234 56780', 'asha@example.com', 'Surat', '12 Ring Road', 'Referral', 'Lead', '15/01/2026', 'Prefers a call after 4 PM'],
            ['Rahul Nair', 'Nair Foods', '+91 91234 56781', '', '', 'Kochi', '', 'Exhibition', 'Active', '20/01/2026', ''],
        ]);
    }

    /** Step 1: upload. */
    public function store(Request $request, SheetReader $reader): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:'.config('crm.import.max_file_kb')],
        ], [
            'file.required' => 'Choose a file first.',
            'file.max' => 'The file is larger than '.(config('crm.import.max_file_kb') / 1024).' MB.',
            'file.uploaded' => 'The file did not arrive. It may be larger than this server allows.',
        ]);

        $file = $request->file('file');
        $this->orFail(fn () => $reader->check($file), 'file');

        $name = Str::random(40).'.'.strtolower($file->getClientOriginalExtension());
        $import = new Import([
            'original_filename' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
            'stored_path' => $file->storeAs('imports', $name, 'local'),
            'status' => ImportStatus::Uploaded,
        ]);
        $import->user_id = $request->user()->id;
        $import->save();

        return response()->json(['redirect' => route('imports.columns', $import)]);
    }

    /** Step 2: match columns. */
    public function columns(Request $request, Import $import, SheetReader $reader, ColumnMatcher $matcher): View|RedirectResponse
    {
        Gate::authorize('process', $import);
        if ($redirect = $this->redirectUnlessEditable($import)) {
            return $redirect;
        }

        $path = Storage::disk('local')->path($import->stored_path);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $sheets = $this->orFail(fn () => $reader->sheetNames($path, $extension), 'file');
        $sheet = $request->string('sheet')->toString() ?: $import->sheet_name;
        $sheet = in_array($sheet, $sheets, true) ? $sheet : $sheets[0];

        $content = ['headers' => [], 'rows' => []];
        $problem = null;
        try {
            $content = $reader->read($path, $extension, $sheet, previewOnly: true);
        } catch (ImportFileException $error) {
            $problem = $error->getMessage();
        }

        $saved = $import->sheet_name === $sheet ? ($import->column_mapping['fields'] ?? null) : null;

        return view('imports.columns', [
            'import' => $import,
            'sheets' => $sheets,
            'sheet' => $sheet,
            'headers' => $content['headers'],
            'examples' => array_slice($content['rows'], 0, 3),
            'mapping' => $saved ?? $matcher->guess($content['headers']),
            'fields' => $this->fieldsFor($request->user()),
            'problem' => $problem,
        ]);
    }

    public function match(Request $request, Import $import, ImportChecker $checker): RedirectResponse
    {
        Gate::authorize('process', $import);
        if ($redirect = $this->redirectUnlessEditable($import)) {
            return $redirect;
        }

        $request->validate([
            'sheet' => ['required', 'string', 'max:255'],
            'fields' => ['required', 'array', 'max:60'],
            'fields.*' => ['nullable', Rule::in(array_keys($this->fieldsFor($request->user())))],
        ]);

        $fields = collect($request->input('fields'))->filter()
            ->mapWithKeys(fn (string $field, int|string $column) => [(int) $column => $field]);

        if ($repeated = $fields->duplicates()->first()) {
            throw ValidationException::withMessages(['fields' => ColumnMatcher::FIELDS[$repeated].' is matched to more than one column.']);
        }
        if (! $fields->contains('name')) {
            throw ValidationException::withMessages(['fields' => 'Match a column to Name.']);
        }
        if (! $fields->contains('phone') && ! $fields->contains('email')) {
            throw ValidationException::withMessages(['fields' => 'Match a column to Phone or Email.']);
        }

        $this->orFail(fn () => $checker->check($import, $request->input('sheet'), $fields->all()), 'fields');

        return redirect()->route('imports.preview', $import);
    }

    /** Step 3: preview and options. */
    public function preview(Request $request, Import $import, RowMapper $mapper): View|RedirectResponse
    {
        Gate::authorize('process', $import);
        if ($import->status !== ImportStatus::Checked) {
            return $this->redirectUnlessEditable($import) ?? redirect()->route('imports.columns', $import);
        }

        $fields = $import->column_mapping['fields'];
        $rows = $import->rows()->orderBy('row_number')->limit(self::PREVIEW_ROWS)->get()
            ->map(fn ($row) => ['row' => $row, 'data' => $mapper->map($row->raw_data, $fields)['data']]);

        return view('imports.preview', [
            'import' => $import,
            'rows' => $rows,
            'fields' => array_intersect_key(ColumnMatcher::FIELDS, array_flip($fields)),
            'counts' => $import->rows()->toBase()->groupBy('check_result')->selectRaw('check_result, count(*) as total')->pluck('total', 'check_result'),
            'owners' => $request->user()->isAdmin() ? User::active()->orderBy('name')->get() : collect(),
        ]);
    }

    public function start(Request $request, Import $import): RedirectResponse
    {
        Gate::authorize('process', $import);

        $rules = ['duplicates' => ['required', Rule::in(['skip', 'update', 'create'])]];
        if ($request->user()->isAdmin()) {
            $activeUser = Rule::exists('users', 'id')->where('is_active', true);
            $modes = in_array('owner_email', $import->column_mapping['fields'] ?? [], true) ? ['one', 'split', 'column'] : ['one', 'split'];
            $rules += [
                'assign' => ['required', Rule::in($modes)],
                'owner_id' => ['nullable', 'required_if:assign,one', 'integer', $activeUser],
                'owner_ids' => ['nullable', 'required_if:assign,split', 'array'],
                'owner_ids.*' => ['integer', 'distinct', $activeUser],
            ];
        }

        $options = $request->validate($rules, [
            'owner_id.required_if' => 'Choose who gets the clients.',
            'owner_ids.required_if' => 'Choose at least one person to split the clients between.',
        ]);
        if (isset($options['owner_id'])) {
            $options['owner_id'] = (int) $options['owner_id'];
        }
        if (isset($options['owner_ids'])) {
            $options['owner_ids'] = array_map(intval(...), array_values($options['owner_ids']));
        }

        // Only the first of two clicks gets past this, whatever their timing.
        Import::whereKey($import->id)->where('status', ImportStatus::Checked)
            ->update(['status' => ImportStatus::Importing, 'options' => $options]);

        return redirect()->route('imports.show', $import);
    }

    /** Step 4: save one batch. The page calls this until nothing is left. */
    public function batch(Import $import, ImportProcessor $processor): JsonResponse
    {
        Gate::authorize('process', $import);
        $import = $processor->runBatch($import);

        return response()->json([
            'done' => $import->status !== ImportStatus::Importing,
            'processed' => $import->processed(),
            'total' => $import->total,
            ...$import->only(['created', 'updated', 'skipped', 'failed']),
        ]);
    }

    public function show(Import $import): View|RedirectResponse
    {
        Gate::authorize('view', $import);

        if (in_array($import->status, [ImportStatus::Uploaded, ImportStatus::Checked], true)) {
            return Gate::allows('process', $import)
                ? redirect()->route($import->status === ImportStatus::Checked ? 'imports.preview' : 'imports.columns', $import)
                : redirect()->route('imports.index')->with('error', 'This import has not been started yet.');
        }

        return view('imports.show', [
            'import' => $import->load('user', 'undoneBy'),
            'problems' => $import->rows()
                ->whereIn('status', [ImportRowStatus::Failed, ImportRowStatus::Skipped])
                ->orderBy('row_number')->limit(50)->get(),
            'left' => $import->status === ImportStatus::Undone
                ? $import->rows()->with('client')->whereIn('status', [ImportRowStatus::Created, ImportRowStatus::Updated])->orderBy('row_number')->get()->unique('client_id')
                : collect(),
        ]);
    }

    public function failedRows(Import $import, SheetWriter $writer): StreamedResponse
    {
        Gate::authorize('view', $import);

        $headers = $import->column_mapping['headers'] ?? [];
        $columns = ['Row' => 'text', 'Reason' => 'text'];
        foreach ($headers as $column => $header) {
            // Two columns can have the same heading, which an array key cannot.
            $columns[isset($columns[$header]) ? "{$header} ({$column})" : $header] = 'text';
        }

        $rows = $import->rows()->where('status', ImportRowStatus::Failed)->orderBy('row_number')->lazyById(500)
            ->map(fn ($row) => [
                $row->row_number,
                $row->error_message,
                ...array_map(fn ($column) => $row->raw_data[$column] ?? '', array_keys($headers)),
            ]);

        return $writer->download("failed-rows-import-{$import->id}.xlsx", $columns, $rows);
    }

    public function undo(Request $request, Import $import, ImportUndoer $undoer): RedirectResponse
    {
        Gate::authorize('undo', $import);

        if ($import->status !== ImportStatus::Completed) {
            return redirect()->route('imports.show', $import)->with('error', 'This import cannot be undone.');
        }

        $result = $undoer->undo($import, $request->user());

        return redirect()->route('imports.show', $import)->with('success', $result['left'] === 0
            ? "The import has been undone for {$result['undone']} ".str('client')->plural($result['undone']).'.'
            : "The import has been undone for {$result['undone']} ".str('client')->plural($result['undone']).". {$result['left']} changed since then and were left alone. They are listed below.");
    }

    /** @return array<string, string> */
    private function fieldsFor(User $user): array
    {
        return $user->isAdmin() ? ColumnMatcher::FIELDS : array_diff_key(ColumnMatcher::FIELDS, ['owner_email' => true]);
    }

    /** Columns can be matched only before the import starts and while the file still exists. */
    private function redirectUnlessEditable(Import $import): ?RedirectResponse
    {
        if (! in_array($import->status, [ImportStatus::Uploaded, ImportStatus::Checked], true)) {
            return $import->status === ImportStatus::Expired
                ? redirect()->route('imports.index')->with('error', 'This upload has expired. Please upload the file again.')
                : redirect()->route('imports.show', $import);
        }

        return $import->stored_path && Storage::disk('local')->exists($import->stored_path)
            ? null
            : redirect()->route('imports.index')->with('error', 'This upload has expired. Please upload the file again.');
    }

    private function orFail(callable $action, string $field): mixed
    {
        try {
            return $action();
        } catch (ImportFileException $error) {
            throw ValidationException::withMessages([$field => $error->getMessage()]);
        }
    }
}
