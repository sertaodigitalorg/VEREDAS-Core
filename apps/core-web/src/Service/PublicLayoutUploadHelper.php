<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Shared validation helpers for uploaded institutional images and text inputs.
 */
final class PublicLayoutUploadHelper
{
    public static function readText(mixed $raw, int $max): ?string
    {
        if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) {
            return null;
        }
        $text = trim($raw);

        return '' !== $text && mb_strlen($text) <= $max && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text) ? $text : null;
    }

    public static function readImage(mixed $upload): ?string
    {
        if (!$upload instanceof UploadedFile || !$upload->isValid() || $upload->getSize() > 1024 * 1024) {
            return null;
        }

        $bytes = $upload->getContent();
        $dimensions = @getimagesizefromstring($bytes);
        if (false === $dimensions || !in_array($dimensions['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)
            || $dimensions[0] < 1 || $dimensions[1] < 1 || $dimensions[0] > 2048 || $dimensions[1] > 2048
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $dimensions['mime']
        ) {
            return null;
        }

        return 'data:'.$dimensions['mime'].';base64,'.base64_encode($bytes);
    }
}
