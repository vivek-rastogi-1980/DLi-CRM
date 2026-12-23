@extends('layouts.app')
@section('title', 'Match columns')

@section('content')
    @include('imports.steps', ['step' => 2])

    @if (count($sheets) > 1)
        <form method="get" class="panel panel-body mb-3 d-flex flex-wrap align-items-center gap-2">
            <label for="sheet" class="form-label mb-0">Sheet to import</label>
            <select name="sheet" id="sheet" class="form-select w-auto" data-auto-submit>
                @foreach ($sheets as $name)
                    <option @selected($name === $sheet)>{{ $name }}</option>
                @endforeach
            </select>
            <noscript><button class="btn btn-outline-secondary">Show</button></noscript>
        </form>
    @endif

    @if ($problem)
        <div class="alert alert-warning" role="alert">{{ $problem }}</div>
        <a class="btn btn-outline-secondary" href="{{ route('imports.index') }}">Upload another file</a>
    @else
        <form method="post" action="{{ route('imports.match', $import) }}" class="panel" data-mapping>
            @csrf
            <input type="hidden" name="sheet" value="{{ $sheet }}">
            <div class="panel-head">
                <h2>{{ $import->original_filename }}</h2>
                <span class="text-secondary">Check each match, or choose "Ignore this column".</span>
            </div>
            <div>
                <table class="table mapping-table">
                    <thead><tr><th>Column in your file</th><th>First values</th><th>Save as</th></tr></thead>
                    <tbody>
                        @foreach ($headers as $column => $header)
                            <tr>
                                <td class="fw-semibold">{{ $header }}</td>
                                <td class="text-secondary example-cell">
                                    @foreach ($examples as $row)
                                        <div class="text-truncate">{{ $row[$column] ?? '' }}</div>
                                    @endforeach
                                </td>
                                <td>
                                    <select name="fields[{{ $column }}]" class="form-select" aria-label="Save {{ $header }} as" data-field>
                                        <option value="">Ignore this column</option>
                                        @foreach ($fields as $field => $label)
                                            <option value="{{ $field }}" @selected(old("fields.$column", $mapping[$column] ?? '') === $field)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="panel-body border-top">
                <p class="text-danger" role="alert" data-mapping-error>{{ $errors->first('fields') ?: $errors->first() }}</p>
                <button class="btn btn-primary">Check the rows</button>
                <a class="btn btn-outline-secondary" href="{{ route('imports.index') }}">Upload another file</a>
            </div>
        </form>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('js/import.js') }}?v={{ filemtime(public_path('js/import.js')) }}"></script>
@endpush
