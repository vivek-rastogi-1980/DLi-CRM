@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'id' => null, 'options' => null, 'rows' => null])
@php
    $id ??= 'field-'.$name;
    $current = $type === 'password' ? null : old($name, $value);
    $attributes = $attributes->merge([
        'id' => $id,
        'name' => $name,
        'aria-describedby' => $id.'-help',
    ])->class([$options !== null ? 'form-select' : 'form-control', 'is-invalid' => $errors->has($name)]);
@endphp
<div class="mb-3">
    <label for="{{ $id }}" @class(['form-label', 'required' => $required])>{{ $label }}</label>
    @if ($options !== null)
        <select {{ $attributes }} @required($required)>
            {{ $slot }}
            @foreach ($options as $key => $text)
                <option value="{{ $key }}" @selected((string) $current === (string) $key)>{{ $text }}</option>
            @endforeach
        </select>
    @elseif ($rows)
        <textarea {{ $attributes }} rows="{{ $rows }}" @required($required)>{{ $current }}</textarea>
    @else
        <input {{ $attributes }} type="{{ $type }}" value="{{ $current }}" @required($required)>
    @endif
    <div id="{{ $id }}-help">
        <div class="text-danger small" data-error-for="{{ $name }}">{{ $errors->first($name) }}</div>
        @if ($hint)
            <div class="form-text">{{ $hint }}</div>
        @endif
    </div>
</div>
