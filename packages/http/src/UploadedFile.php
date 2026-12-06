<?php

declare(strict_types=1);

namespace Corevia\Http;

/** Created only from PHP's server-side upload record, never from request JSON. */
final readonly class UploadedFile
{
    public function __construct(private string $temporary, private int $error, private int $size) {}

    public function image(string $directory): string
    {
        if (
            $this->error !== UPLOAD_ERR_OK ||
            $this->size < 1 ||
            $this->size > 32768 ||
            !is_uploaded_file($this->temporary)
        ) {
            throw new \InvalidArgumentException('Upload a PNG, JPEG or WebP image up to 32KiB.');
        }
        $info = @getimagesize($this->temporary);
        $extension = match ($info['mime'] ?? '') {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => null
        };
        if (
            $extension === null ||
            $info[0] < 1 ||
            $info[1] < 1 ||
            $info[0] > 1024 ||
            $info[1] > 1024
        ) {
            throw new \InvalidArgumentException(
                'Logo must be a PNG, JPEG or WebP image at most 1024 × 1024 pixels.'
            );
        }
        if (
            is_link($directory) ||
            (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory))
        ) {
            throw new \RuntimeException('Cannot create private branding storage.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        $target = $directory . '/' . $name;
        if (!move_uploaded_file($this->temporary, $target) || !chmod($target, 0600)) {
            throw new \RuntimeException('Cannot store the validated image.');
        }
        return $name;
    }
}
