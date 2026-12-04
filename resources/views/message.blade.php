@php
    $message = $getRecord();
    $image = $message->type === \Yeknava\SimpleTicketing\SimpleTicketMessage::TYPE_IMAGE;
@endphp

<div style="overflow-wrap: anywhere">
    @if ($message->attachment_path)
        @php
            $url = filament()->getCurrentPanel()->route('support-tickets.attachment', [
                'ticket' => $message->ticket_id,
                'message' => $message,
                ... (filament()->getTenant() ? ['tenant' => filament()->getTenant()] : []),
            ]);
        @endphp
        @if ($message->body !== $message->attachment_name)
            <p style="white-space: pre-wrap; margin-block-end: 0.75rem">{{ $message->body }}</p>
        @endif
        @if ($image)
            <a href="{{ $url }}" target="_blank" rel="noopener">
                <img src="{{ $url }}" alt="{{ $message->attachment_name }}" loading="lazy"
                     style="max-inline-size: 100%; max-block-size: 18rem; border-radius: 0.5rem">
            </a>
        @else
            <x-filament::button tag="a" :href="$url" icon="heroicon-o-arrow-down-tray" color="gray" size="sm">
                {{ $message->attachment_name }}
            </x-filament::button>
        @endif
    @elseif ($message->type !== null && \Illuminate\Support\Str::isUrl($message->body, ['http', 'https']))
        <x-filament::button tag="a" :href="$message->body" target="_blank" rel="noopener noreferrer"
                            icon="heroicon-o-arrow-top-right-on-square" color="gray" size="sm">
            {{ __('simple-ticketing::tickets.message_types.' . $message->type) }}
        </x-filament::button>
    @else
        <p style="white-space: pre-wrap">{{ $message->body }}</p>
    @endif
</div>
