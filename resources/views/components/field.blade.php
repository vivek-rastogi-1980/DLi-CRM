@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'id' => null, 'options' => null, 'rows' => null, 'star' => null, 'fresh' => false])
@php
    $id ??= 'field-'.$name;
    // A fresh field ignores what was typed in another form on the same page.
    $current = $type === 'password' ? null : ($fresh ? $value : old($name, $value));
    $current = is_array($current) ? null : $current;
    $error = $fresh ? '' : $errors->first($name);
    $attributes = $attributes->merge([
        'id' => $id,
        'name' => $name,
        'aria-describedby' => $id.'-help',
    ])->class([$options !== null ? 'form-select' : 'form-control', 'is-invalid' => $error !== '']);
@endphp
<div class="mb-3">
    <label for="{{ $id }}" @class(['form-label', 'required' => $star ?? $required])>{{ $label }}</label>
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
        <div class="text-danger small" data-error-for="{{ $name }}">{{ $error }}</div>
        @if ($hint)
            <div class="form-text">{{ $hint }}</div>
        @endif
    </div>
</div>
