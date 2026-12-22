@extends('layouts.app')
@use('App\Enums\ImportStatus')
@use('App\Support\Format')
@section('title', 'Import clients')

@section('content')
    @include('imports.steps', ['step' => 1])

    @error('file') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror

    <form class="panel panel-body mb-4" action="{{ route('imports.store') }}" method="post" enctype="multipart/form-data" data-upload data-max-mb="{{ config('crm.import.max_file_kb') / 1024 }}">
        @csrf
        <input type="file" name="file" id="import-file" class="visually-hidden" accept=".xlsx,.xls,.csv">
        <label class="drop-zone" for="import-file" data-drop-zone>
            <i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i>
            <strong>Drag and drop your Excel file here, or click to browse</strong>
            <span class="text-secondary">.xlsx, .xls or .csv, up to {{ config('crm.import.max_file_kb') / 1024 }} MB and {{ number_format(config('crm.import.max_rows')) }} rows</span>
        </label>
        <div class="upload-file" data-file hidden>
            <i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i>
            <div class="flex-grow-1 min-w-0">
                <div class="fw-semibold text-truncate" data-file-name></div>
                <div class="small text-secondary"><span data-file-size></span><span data-file-state></span></div>
                <div class="progress mt-2" role="progressbar" aria-label="Upload progress" aria-valuemin="0" aria-valuemax="100" data-progress hidden><div class="progress-bar"></div></div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-remove>Remove</button>
        </div>
        <div class="text-danger mt-2" role="alert" data-upload-error hidden></div>
        <div class="d-flex flex-wrap align-items-center gap-3 mt-3">
            <button class="btn btn-primary" data-upload-button disabled>Upload and continue</button>
            <a href="{{ route('imports.template') }}"><i class="bi bi-download" aria-hidden="true"></i> Download a sample file</a>
        </div>
    </form>

    <section class="panel" aria-label="Import history">
        <div class="panel-head"><h2>Import history</h2></div>
        @if ($imports->isEmpty())
            <div class="empty"><strong>No imports yet</strong>Files you import will be listed here.</div>
        @else
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>File</th><th>Date</th>@if (auth()->user()->isAdmin())<th>Imported by</th>@endif<th>Status</th><th class="text-end">Created</th><th class="text-end">Updated</th><th class="text-end">Skipped</th><th class="text-end">Failed</th></tr></thead>
                    <tbody>
                        @foreach ($imports as $import)
                            <tr>
                                <td class="text-break"><a href="{{ route('imports.show', $import) }}">{{ $import->original_filename }}</a></td>
                                <td class="text-nowrap num">{{ Format::dateTime($import->created_at) }}</td>
                                @if (auth()->user()->isAdmin())<td>{{ $import->user->name }}</td>@endif
                                <td><span @class(['tag', 'tag-good' => $import->status === ImportStatus::Completed, 'tag-warn' => $import->status === ImportStatus::Importing])>{{ in_array($import->status, [ImportStatus::Uploaded, ImportStatus::Checked]) ? 'Not started' : $import->status->label() }}</span></td>
                                @foreach (['created', 'updated', 'skipped', 'failed'] as $count)
                                    <td class="text-end num">{{ $import->$count }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
    <div class="mt-3">{{ $imports->links() }}</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/import.js') }}?v={{ filemtime(public_path('js/import.js')) }}"></script>
@endpush
