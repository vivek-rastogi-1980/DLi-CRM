@if ($client->phone)
    <span class="text-nowrap">
        <a href="tel:{{ $client->phone_normalized ?? $client->phone }}" aria-label="Call {{ $client->phone }}">{{ $client->phone }}</a>
        @if ($client->whatsappUrl())
            <a class="ms-2 whatsapp" href="{{ $client->whatsappUrl() }}" target="_blank" rel="noopener noreferrer" aria-label="Open WhatsApp chat with {{ $client->name }}"><i class="bi bi-whatsapp" aria-hidden="true"></i></a>
        @endif
    </span>
@endif
