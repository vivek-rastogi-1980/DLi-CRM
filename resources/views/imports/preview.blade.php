@extends('layouts.app')
@section('title', 'Preview')

@php
    $valid = $counts['valid'] ?? 0;
    $duplicate = $counts['duplicate'] ?? 0;
    $invalid = $counts['invalid'] ?? 0;
@endphp

@section('content')
    @include('imports.steps', ['step' => 3])

    <div class="stat-row mb-3">
        <div class="stat"><span>Ready to import</span><strong>{{ number_format($valid) }}</strong></div>
        <div class="stat"><span>Duplicates</span><strong>{{ number_format($duplicate) }}</strong></div>
        <div class="stat"><span>Rows with a problem</span><strong @class(['text-danger' => $invalid])>{{ number_format($invalid) }}</strong></div>
    </div>

    <section class="panel mb-3" aria-label="Preview">
        <div class="panel-head">
            <h2>{{ $import->total > $rows->count() ? 'First '.$rows->count().' of '.number_format($import->total).' rows' : 'All '.$rows->count().' rows' }}</h2>
            <span class="text-secondary">Nothing has been saved yet.</span>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Row</th><th>Check</th>@foreach ($fields as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($rows as ['row' => $row, 'data' => $data])
                        <tr>
                            <td class="num text-secondary">{{ $row->row_number }}</td>
                            <td class="check-cell">
                                <span @class(['tag', 'tag-good' => $row->check_result === 'valid', 'tag-warn' => $row->check_result === 'duplicate', 'tag-bad' => $row->check_result === 'invalid'])>{{ ['valid' => 'Ready', 'duplicate' => 'Duplicate', 'invalid' => 'Problem'][$row->check_result] }}</span>
                                @if ($row->error_message) <div class="small text-secondary">{{ $row->error_message }}</div> @endif
                            </td>
                            @foreach ($fields as $field => $label)
                                <td class="preview-cell"><div>{{ $field === 'created_on' ? (App\Support\Format::date(App\Support\Format::parseSheetDate($data[$field] ?? '')) ?: ($data[$field] ?? '')) : ($data[$field] ?? '') }}</div></td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <form method="post" action="{{ route('imports.start', $import) }}" class="panel panel-body" data-import-options>
        @csrf
        <div class="row g-4">
            <fieldset class="col-md-6">
                <legend class="h2">Duplicates</legend>
                @foreach ([
                    'skip' => ['Skip them', 'Leave saved clients as they are.'],
                    'update' => ['Update the saved client', 'Fills in cells that have a value. Empty cells never erase anything.'],
                    'create' => ['Create anyway', 'Adds a second client with the same phone or email.'],
                ] as $value => [$label, $help])
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="duplicates" value="{{ $value }}" id="duplicates-{{ $value }}" @checked(old('duplicates', 'skip') === $value)>
                        <label class="form-check-label" for="duplicates-{{ $value }}">{{ $label }}<span class="d-block small text-secondary">{{ $help }}</span></label>
                    </div>
                @endforeach
                @unless (auth()->user()->isAdmin())
                    <p class="small text-secondary mb-0">Clients that already exist outside your own list are always skipped.</p>
                @endunless
            </fieldset>
            @if (auth()->user()->isAdmin())
                <fieldset class="col-md-6">
                    <legend class="h2">Owner of the new clients</legend>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="assign" value="one" id="assign-one" @checked(old('assign', 'one') === 'one')>
                        <label class="form-check-label" for="assign-one">One person</label>
                    </div>
                    <div class="assign-choice" data-assign="one">
                        <select name="owner_id" class="form-select" aria-label="Owner">
                            <option value="">Choose a person</option>
                            @foreach ($owners as $owner)
                                <option value="{{ $owner->id }}" @selected((int) old('owner_id') === $owner->id)>{{ $owner->name }}</option>
                            @endforeach
                        </select>
                        <div class="text-danger small">{{ $errors->first('owner_id') }}</div>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="assign" value="split" id="assign-split" @checked(old('assign') === 'split')>
                        <label class="form-check-label" for="assign-split">Split evenly between several people</label>
                    </div>
                    <div class="assign-choice" data-assign="split">
                        @foreach ($owners as $owner)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="owner_ids[]" value="{{ $owner->id }}" id="split-{{ $owner->id }}" @checked(in_array($owner->id, (array) old('owner_ids', [])))>
                                <label class="form-check-label" for="split-{{ $owner->id }}">{{ $owner->name }}</label>
                            </div>
                        @endforeach
                        <div class="text-danger small">{{ $errors->first('owner_ids') }}</div>
                    </div>
                    @if (isset($fields['owner_email']))
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="assign" value="column" id="assign-column" @checked(old('assign') === 'column')>
                            <label class="form-check-label" for="assign-column">Use the Owner email column<span class="d-block small text-secondary">Rows with an empty owner email go to you.</span></label>
                        </div>
                    @endif
                </fieldset>
            @endif
        </div>
        <hr>
        <button class="btn btn-primary">Import {{ number_format($import->total) }} {{ str('row')->plural($import->total) }}</button>
        <a class="btn btn-outline-secondary" href="{{ route('imports.columns', $import) }}">Back to columns</a>
    </form>
@endsection
