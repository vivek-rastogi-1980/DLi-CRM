@use('App\Support\Format')
@php
    $canMove = auth()->user()->can('update', $deal);
    $overdue = $deal->isOverdue();
@endphp
<article @class(['deal-card', 'is-overdue' => $overdue, 'is-fixed' => ! $canMove]) data-deal="{{ $deal->id }}" data-stage="{{ $deal->stage->value }}"
    data-url="{{ route('deals.move', $deal) }}" data-title="{{ $deal->title }}" data-value="{{ $deal->value }}">
    <div class="d-flex justify-content-between gap-2">
        <div class="min-w-0">
            <a class="deal-title" href="{{ route('deals.show', $deal) }}" draggable="false">{{ $deal->title }}</a>
            <div class="text-secondary text-truncate">{{ $deal->client->name }}</div>
        </div>
        @if ($canMove)
            @include('deals.move-menu', ['compact' => true])
        @endif
    </div>
    <div class="d-flex justify-content-between gap-2 mt-2">
        <strong class="num">{{ Format::money($deal->value) }}</strong>
        <span class="text-secondary text-truncate">{{ $deal->owner->name }}</span>
    </div>
    @if ($deal->next_action_at)
        <div @class(['deal-next', 'overdue' => $overdue])>
            <i class="bi bi-{{ $overdue ? 'exclamation-circle-fill' : 'alarm' }}" aria-hidden="true"></i>
            {{ $overdue ? 'Overdue:' : 'Next:' }} {{ Format::localDate($deal->next_action_at) }}
        </div>
    @elseif ($deal->closed_at)
        <div class="deal-next">{{ $deal->stage->value }} on {{ Format::localDate($deal->closed_at) }}</div>
    @endif
</article>
