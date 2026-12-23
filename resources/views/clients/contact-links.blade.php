@if ($client->phone || $client->whatsapp)
    <span class="text-nowrap">
        @if ($client->phone)
            <a href="tel:{{ $client->phone_normalized ?? $client->phone }}" aria-label="Call {{ $client->phone }}">{{ $client->phone }}</a>
        @endif
        @if (($showChat ?? true) && $client->whatsappUrl())
            <a @class(['whatsapp', 'ms-2' => $client->phone]) href="{{ $client->whatsappUrl() }}" target="_blank" rel="noopener noreferrer" aria-label="Open WhatsApp chat with {{ $client->name }}">@unless ($client->phone){{ $client->whatsapp }} @endunless<i class="bi bi-whatsapp" aria-hidden="true"></i></a>
        @endif
    </span>
@endif
