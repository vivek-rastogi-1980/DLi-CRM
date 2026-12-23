@extends('layouts.app')
@use('App\Enums\ImportStatus')
@use('App\Support\Format')
@section('title', $import->status === ImportStatus::Importing ? 'Importing' : 'Import result')

@section('content')
    @if ($import->status === ImportStatus::Importing)
        @include('imports.steps', ['step' => 4])
        @can('process', $import)
            <section class="panel panel-body" data-run="{{ route('imports.batch', $import) }}">
                <h2>{{ $import->original_filename }}</h2>
                <p role="status" data-run-status>Starting</p>
                <div class="progress mb-3" role="progressbar" aria-label="Import progress" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar"></div></div>
                <p class="text-secondary mb-0">Keep this page open. If it closes, open the import again from the history and it will carry on.</p>
                <button class="btn btn-primary mt-3" data-run-retry hidden>Try again</button>
            </section>
        @else
            <div class="panel panel-body">{{ $import->user->name }} has not finished this import. {{ number_format($import->processed()) }} of {{ number_format($import->total) }} rows are done.</div>
        @endcan
    @else
        <div class="stat-row mb-3">
            @foreach (['created' => 'Created', 'updated' => 'Updated', 'skipped' => 'Skipped', 'failed' => 'Failed'] as $field => $label)
                <div class="stat"><span>{{ $label }}</span><strong @class(['text-danger' => $field === 'failed' && $import->failed])>{{ number_format($import->$field) }}</strong></div>
            @endforeach
        </div>

        <section class="panel panel-body mb-3" aria-label="Summary">
            <p class="mb-1"><strong>{{ $import->original_filename }}</strong>, {{ number_format($import->total) }} rows</p>
            <p class="text-secondary">
                Imported by {{ $import->user->name }} on {{ Format::dateTime($import->created_at) }}.
                @if ($import->undone_at) Undone by {{ $import->undoneBy->name }} on {{ Format::dateTime($import->undone_at) }}. @endif
            </p>
            <div class="d-flex flex-wrap gap-2">
                @if ($import->failed)
                    <a class="btn btn-outline-secondary" href="{{ route('imports.failed-rows', $import) }}"><i class="bi bi-download" aria-hidden="true"></i> Download failed rows</a>
                @endif
                <a class="btn btn-outline-secondary" href="{{ route('clients.index') }}">Go to clients</a>
                <a class="btn btn-outline-secondary" href="{{ route('imports.index') }}">Import another file</a>
                @if ($import->status === ImportStatus::Completed && $import->created + $import->updated > 0)
                    @can('undo', $import)
                        <form method="post" action="{{ route('imports.undo', $import) }}" data-confirm="Undo this import? {{ $import->created }} created clients will be deleted and {{ $import->updated }} updated ones will get their old details back. Clients that changed since then are left alone." data-confirm-action="Undo import">
                            @csrf
                            <button class="btn btn-outline-danger">Undo this import</button>
                        </form>
                    @endcan
                @endif
            </div>
        </section>

        @if ($left->isNotEmpty())
            <section class="panel mb-3" aria-label="Clients left alone">
                <div class="panel-head"><h2>Left alone, because they changed after the import</h2></div>
                <ul class="deal-list">
                    @foreach ($left as $row)
                        <li><span class="flex-grow-1">@if ($row->client->trashed()) {{ $row->client->name }} @else <a href="{{ route('clients.show', $row->client) }}">{{ $row->client->name }}</a> @endif</span><span class="text-secondary">{{ $row->error_message }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($problems->isNotEmpty())
            <section class="panel" aria-label="Rows not imported">
                <div class="panel-head">
                    <h2>Rows that were not imported</h2>
                    @if ($import->failed + $import->skipped > $problems->count()) <span class="text-secondary">Showing the first {{ $problems->count() }}</span> @endif
                </div>
                <div class="table-responsive">
                    <table class="table">
                        <thead><tr><th>Row</th><th>Result</th><th>Reason</th><th>First cells</th></tr></thead>
                        <tbody>
                            @foreach ($problems as $row)
                                <tr>
                                    <td class="num">{{ $row->row_number }}</td>
                                    <td><span @class(['tag', 'tag-bad' => $row->status->value === 'failed'])>{{ ucfirst($row->status->value) }}</span></td>
                                    <td class="reason-cell">{{ $row->error_message }}</td>
                                    <td class="text-secondary preview-cell"><div>{{ collect($row->raw_data)->filter()->take(3)->implode(', ') }}</div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('js/import.js') }}?v={{ filemtime(public_path('js/import.js')) }}"></script>
@endpush
