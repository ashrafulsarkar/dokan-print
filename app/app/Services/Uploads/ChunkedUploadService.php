<?php

namespace App\Services\Uploads;

use App\Enums\UploadKind;
use App\Models\Shop;
use App\Models\Upload;
use App\Services\Files\FileStore;
use App\Services\Maintenance\FilePruner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Receives files in 2 MB chunks (§3.1-5) so uploads fit hosting limits and resume on weak
 * connections. Re-sending a chunk is harmless. When the last chunk arrives the parts are
 * joined into one file on the private disk.
 */
class ChunkedUploadService
{
    public function __construct(private FileStore $files) {}

    public function start(Shop $shop, UploadKind $kind, string $name, int $size, int $totalChunks, string $source, ?string $ip): Upload
    {
        $maxBytes = $this->maxBytes($shop);
        $chunk = (int) config('dokanprint.chunk_bytes');

        if ($size < 1 || $size > $maxBytes) {
            throw ValidationException::withMessages(['file' => __('upload.too_large', ['mb' => intdiv($maxBytes, 1024 * 1024)])]);
        }

        if ($totalChunks < 1 || $totalChunks !== (int) ceil($size / $chunk)) {
            throw ValidationException::withMessages(['total_chunks' => 'Invalid chunk count.']);
        }

        // The shop's own computer (counter folder) has a device token and is trusted.
        if ($source !== 'counter') {
            $this->ensureRoom($shop, $size, $ip);
        }

        return Upload::create([
            'shop_id' => $shop->id,
            'kind' => $kind,
            'source' => $source,
            'original_name' => mb_substr(basename($name), 0, 200),
            'size_bytes' => $size,
            'total_chunks' => $totalChunks,
            'ip' => $ip,
        ]);
    }

    /**
     * Anyone can upload without an account, so files waiting for an order may only take a
     * limited part of the disk: per visitor, per shop and in total. Abandoned ones are
     * cleared first, in case the cron job has not done it.
     */
    public function ensureRoom(Shop $shop, int $size, ?string $ip): void
    {
        if ($this->hasRoom($shop, $size, $ip)) {
            return;
        }

        app(FilePruner::class)->pruneUploads();

        if (! $this->hasRoom($shop, $size, $ip)) {
            throw ValidationException::withMessages(['file' => __('upload.no_room')]);
        }
    }

    private function hasRoom(Shop $shop, int $size, ?string $ip): bool
    {
        $waiting = fn () => Upload::withoutGlobalScopes()->whereNull('order_item_id');
        $fits = fn ($query, string $limit) => (int) $query->sum('size_bytes') + $size
            <= (int) config('dokanprint.waiting_uploads_mb.'.$limit) * 1024 * 1024;

        return ($ip === null || $fits($waiting()->where('ip', $ip), 'visitor'))
            && $fits($waiting()->where('shop_id', $shop->id), 'shop')
            && $fits($waiting(), 'total');
    }

    /** Store one chunk; returns true when every chunk has arrived and the file is joined. */
    public function receive(Upload $upload, int $index, UploadedFile $chunk): bool
    {
        if ($upload->completed_at) {
            return true;
        }

        if ($index < 0 || $index >= $upload->total_chunks) {
            throw ValidationException::withMessages(['chunk_index' => 'Invalid chunk index.']);
        }

        $chunkBytes = (int) config('dokanprint.chunk_bytes');
        $expected = $index === $upload->total_chunks - 1
            ? $upload->size_bytes - $chunkBytes * ($upload->total_chunks - 1)
            : $chunkBytes;

        if ($chunk->getSize() !== $expected) {
            throw ValidationException::withMessages(['chunk' => 'Chunk size mismatch.']);
        }

        $this->files->disk()->putFileAs($upload->chunkDir(), $chunk, "{$index}.part");

        $received = count($this->files->disk()->files($upload->chunkDir()));
        DB::table('uploads')->where('id', $upload->id)->update(['received_chunks' => $received, 'updated_at' => now()]);
        $upload->received_chunks = $received;

        if ($received < $upload->total_chunks) {
            return false;
        }

        $this->assemble($upload);

        return true;
    }

    private function assemble(Upload $upload): void
    {
        $target = $this->files->uploadDir($upload->id).'/source.part';
        $this->files->disk()->makeDirectory(dirname($target));
        $out = fopen($this->files->absolute($target), 'wb');

        for ($i = 0; $i < $upload->total_chunks; $i++) {
            $in = fopen($this->files->absolute($upload->chunkDir()."/{$i}.part"), 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
        }

        fclose($out);
        $this->files->disk()->deleteDirectory($upload->chunkDir());

        if (filesize($this->files->absolute($target)) !== $upload->size_bytes) {
            $this->files->delete($target);
            throw ValidationException::withMessages(['file' => 'Upload incomplete, please retry.']);
        }

        $mime = $this->files->mime($target);
        $final = $this->files->uploadDir($upload->id).'/source.'.FileStore::extensionFor($mime);
        $this->files->move($target, $final);

        $upload->forceFill(['path' => $final, 'mime' => $mime])->save();
    }

    public function maxBytes(Shop $shop): int
    {
        // File size limit from the plan (§10.2); the config value when the plan sets none.
        $limit = $shop->plan()->limit('file_size_mb');
        $mb = $limit !== null && $limit > 0 ? $limit : (int) config('dokanprint.default_max_file_mb');

        return $mb * 1024 * 1024;
    }

    /** Delete an upload and every file that belongs to it. */
    public function discard(Upload $upload): void
    {
        $this->files->disk()->deleteDirectory($upload->chunkDir());
        $this->files->disk()->deleteDirectory($this->files->uploadDir($upload->id));
        $upload->delete();
    }
}
