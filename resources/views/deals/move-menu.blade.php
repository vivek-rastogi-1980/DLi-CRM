<div class="dropdown">
    <button type="button" @class(['btn', 'btn-sm move-button' => $compact ?? false, 'btn-outline-secondary' => ! ($compact ?? false)]) data-bs-toggle="dropdown" aria-expanded="false" aria-label="Move {{ $deal->title }} to another stage">
        @if ($compact ?? false) <i class="bi bi-three-dots-vertical" aria-hidden="true"></i> @else Move to <i class="bi bi-chevron-down" aria-hidden="true"></i> @endif
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li><h3 class="dropdown-header">Move to</h3></li>
        @foreach (App\Enums\DealStage::cases() as $stage)
            @if ($stage !== $deal->stage)
                <li><button type="button" class="dropdown-item" data-move-to="{{ $stage->value }}">{{ $stage->value }}</button></li>
            @endif
        @endforeach
    </ul>
</div>
