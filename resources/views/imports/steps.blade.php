<ol class="steps mb-3" aria-label="Import steps">
    @foreach (['Upload', 'Match columns', 'Preview', 'Import'] as $index => $label)
        <li @class(['done' => $index + 1 < $step, 'current' => $index + 1 === $step]) @if ($index + 1 === $step) aria-current="step" @endif>
            <span class="num">{{ $index + 1 }}</span> {{ $label }}
        </li>
    @endforeach
</ol>
