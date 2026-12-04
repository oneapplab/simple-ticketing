<?php

namespace Yeknava\SimpleTicketing\Filament;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yeknava\SimpleTicketing\SimpleTicketMessage;
use Yeknava\SimpleTicketing\TicketAttachments;

final class TicketAttachmentController
{
    public function __invoke(Request $request): StreamedResponse
    {
        $ticket = TicketResource::getEloquentQuery()->findOrFail($request->route('ticket'));
        TicketResource::authorizeView($ticket);
        $message = SimpleTicketMessage::query()->whereBelongsTo($ticket, 'ticket')->findOrFail($request->route('message'));

        $disk = Storage::disk(TicketAttachments::disk());
        $path = $message->getAttribute('attachment_path');
        abort_unless($path && $disk->exists($path), 404);

        $mime = $disk->mimeType($path);
        $inline = $message->getAttribute('type') === SimpleTicketMessage::TYPE_IMAGE
            && in_array($mime, TicketAttachments::IMAGE_TYPES, true);

        return $disk->response($path, $message->getAttribute('attachment_name'), [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => $inline ? $mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ], $inline ? 'inline' : 'attachment');
    }
}
