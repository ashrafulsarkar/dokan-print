<?php

namespace App\Services\Channels;

use App\Actions\FinalizeUpload;
use App\Enums\UploadKind;
use App\Models\Shop;
use App\Models\Upload;
use App\Services\Files\FileStore;
use App\Services\Uploads\ChunkedUploadService;
use Illuminate\Validation\ValidationException;

/**
 * A file that arrived by Telegram or WhatsApp becomes a normal finished upload, checked
 * like a browser upload (§14). Photos come without browser processing, so they go to the
 * dashboard fallback (auto_pending) like a customer whose phone could not process them.
 */
class RemoteFileIntake
{
    public function __construct(
        private FileStore $files,
        private FinalizeUpload $finalize,
        private ChunkedUploadService $chunks,
    ) {}

    public function store(Shop $shop, UploadKind $kind, string $name, string $bytes, string $source): Upload
    {
        $max = $this->chunks->maxBytes($shop);

        if (strlen($bytes) > $max) {
            throw ValidationException::withMessages(['file' => __('upload.too_large', ['mb' => intdiv($max, 1024 * 1024)])]);
        }

        $this->chunks->ensureRoom($shop, strlen($bytes), null);

        $name = mb_substr(basename($name) ?: 'file', 0, 200);
        $upload = Upload::withoutGlobalScopes()->create([
            'shop_id' => $shop->id,
            'kind' => $kind,
            'source' => $source,
            'original_name' => $name,
            'size_bytes' => strlen($bytes),
            'total_chunks' => 1,
            'received_chunks' => 1,
        ]);

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: ($kind === UploadKind::Photo ? 'jpg' : 'bin');
        $path = $this->files->put($this->files->uploadDir($upload->id).'/source.'.$ext, $bytes);
        $upload->forceFill(['path' => $path])->save();

        return $this->finalize->handle($upload);
    }
}
