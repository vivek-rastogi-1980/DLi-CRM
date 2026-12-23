@if ($deals->isEmpty())
    <div class="empty"><strong>No deals yet</strong>Add a deal to follow it on the pipeline board.</div>
@else
    <ul class="deal-list">
        @foreach ($deals as $deal)
            <li>
                <div class="flex-grow-1">
                    <a class="fw-semibold" href="{{ route('deals.show', $deal) }}">{{ $deal->title }}</a>
                    <div class="small text-secondary">
                        @if ($deal->next_action)
                            <span @class(['overdue' => $deal->isOverdue()])>{{ $deal->next_action }}, {{ App\Support\Format::dateTime($deal->next_action_at) }}</span>
                        @elseif ($deal->closed_at)
                            {{ $deal->stage->value }} on {{ App\Support\Format::localDate($deal->closed_at) }} by {{ $deal->owner->name }}
                        @endif
                    </div>
                </div>
                <div class="text-end">
                    <div class="num fw-semibold">{{ App\Support\Format::money($deal->value) }}</div>
                    <span class="tag tag-{{ $deal->stage->value }}">{{ $deal->stage->value }}</span>
                </div>
            </li>
        @endforeach
    </ul>
@endif
@if ($deletedDeals->isNotEmpty())
    <details class="panel-body border-top">
        <summary class="text-secondary">Deleted deals ({{ $deletedDeals->count() }})</summary>
        @foreach ($deletedDeals as $deal)
            <form method="post" action="{{ route('deals.restore', $deal) }}" class="d-flex align-items-center gap-3 mt-2">
                @csrf
                <span class="flex-grow-1">{{ $deal->title }}, {{ App\Support\Format::money($deal->value) }}</span>
                <button class="btn btn-sm btn-outline-secondary">Restore</button>
            </form>
        @endforeach
    </details>
@endif
