<?php

namespace App\Services\Files;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * All customer files live on the private "local" disk (storage/app/private) under random
 * UUID names (§15). Nothing is ever exposed through a public URL.
 */
class FileStore
{
    public function disk(): Filesystem
    {
        return Storage::disk('local');
    }

    public function orderDir(int $shopId, int $orderId): string
    {
        return "shops/{$shopId}/orders/{$orderId}";
    }

    /** Photos kept with the customer's consent (§8.11), outside the 24-hour order folder. */
    public function savedDir(int $shopId): string
    {
        return "shops/{$shopId}/saved";
    }

    public function copy(string $from, string $to): string
    {
        $this->disk()->copy($from, $to);

        return $to;
    }

    public function uploadDir(string $uploadId): string
    {
        return "uploads/{$uploadId}";
    }

    public function newPath(string $dir, string $extension): string
    {
        return trim($dir, '/').'/'.Str::uuid()->toString().'.'.ltrim($extension, '.');
    }

    public function absolute(string $path): string
    {
        return $this->disk()->path($path);
    }

    public function put(string $path, string $contents): string
    {
        $this->disk()->put($path, $contents);

        return $path;
    }

    public function move(string $from, string $to): string
    {
        $this->disk()->move($from, $to);

        return $to;
    }

    public function delete(?string ...$paths): void
    {
        $paths = array_values(array_filter($paths));

        if ($paths) {
            $this->disk()->delete($paths);
        }
    }

    public function exists(?string $path): bool
    {
        return $path !== null && $this->disk()->exists($path);
    }

    public function sha256(string $path): string
    {
        return hash_file('sha256', $this->absolute($path));
    }

    /** Detect the real MIME type from content, never the extension (§14-1). */
    public function mime(string $path): string
    {
        return (new \finfo(FILEINFO_MIME_TYPE))->file($this->absolute($path)) ?: 'application/octet-stream';
    }

    public static function extensionFor(string $mime): string
    {
        return match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/heic', 'image/heif' => 'heic',
            'image/webp' => 'webp',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            default => 'bin',
        };
    }
}
