@if ($deals->isEmpty())
    <div class="empty"><strong>No deals yet</strong>Deals with this client will be listed here.</div>
@else
    <ul class="deal-list">
        @foreach ($deals as $deal)
            <li>
                <div class="flex-grow-1">
                    <div class="fw-semibold">{{ $deal->title }}</div>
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
