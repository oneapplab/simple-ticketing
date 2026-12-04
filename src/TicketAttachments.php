<?php

namespace Yeknava\SimpleTicketing;

use Closure;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

final class TicketAttachments
{
    public static function disk(): string
    {
        return config('simple-ticketing.attachments_disk', 'local');
    }

    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const FILE_TYPES = [
        'application/pdf',
        'text/plain',
        'text/csv',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public static function maxKilobytes(): int
    {
        return min(10240, (int) floor(UploadedFile::getMaxFilesize() / 1024));
    }

    /** @param Closure(string, ?string): SimpleTicketMessage $send */
    public function send(array $data, Closure $send): SimpleTicketMessage
    {
        /** @var TemporaryUploadedFile|null $attachment */
        $attachment = $data['attachment'] ?? null;
        if ($attachment === null) {
            return $send($data['body'], null);
        }

        $name = preg_replace('~[\x00-\x1F\x7F/\\\\]~u', '_', $attachment->getClientOriginalName());
        $name = Str::limit($name ?: 'attachment', 240, '');
        $body = filled($data['body'] ?? null) ? $data['body'] : $name;
        $path = 'support-ticket-attachments/' . Str::uuid();
        $disk = Storage::disk(self::disk());
        $stream = $attachment->readStream();
        if (! is_resource($stream)) {
            throw new RuntimeException('Unable to store the ticket attachment.');
        }

        try {
            if (! $disk->put($path, $stream)) {
                throw new RuntimeException('Unable to store the ticket attachment.');
            }

            return (new SimpleTicketMessage)->getConnection()->transaction(function () use ($data, $body, $name, $path, $send): SimpleTicketMessage {
                $message = $send($body, $data['type']);
                $message->forceFill([
                    'attachment_path' => $path,
                    'attachment_name' => $name,
                ])->saveOrFail();

                return $message;
            });
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        } finally {
            fclose($stream);
        }
    }
}
