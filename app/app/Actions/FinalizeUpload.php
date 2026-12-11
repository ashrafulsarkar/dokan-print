<?php

namespace App\Actions;

use App\Enums\UploadKind;
use App\Models\Upload;
use App\Services\Files\FileStore;
use App\Services\Files\PdfInspector;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Runs once all chunks are joined (§14): checks the real MIME type, stores the extra files
 * the browser made (mask, final photo, thumbnail) and checks PDF page counts. Everything
 * happens inside the request — pure PHP, no queue, no binaries.
 */
class FinalizeUpload
{
    public const PHOTO_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'];

    public const DOCUMENT_MIMES = [
        'application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif',
        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    private const EXTRA_LIMIT_BYTES = 6 * 1024 * 1024;

    public function __construct(private FileStore $files, private PdfInspector $pdf) {}

    /**
     * @param  array{mask?: UploadedFile|null, final?: UploadedFile|null, thumb?: UploadedFile|null,
     *     photo_params?: mixed, warnings?: mixed, page_count?: mixed, preset_id?: mixed}  $extras
     */
    public function handle(Upload $upload, array $extras = []): Upload
    {
        $mime = $this->resolveMime($upload);
        $allowed = $upload->kind === UploadKind::Photo ? self::PHOTO_MIMES : self::DOCUMENT_MIMES;

        if (! in_array($mime, $allowed, true)) {
            $this->files->disk()->deleteDirectory($this->files->uploadDir($upload->id));
            $upload->delete();

            throw ValidationException::withMessages(['file' => __('upload.unsupported')]);
        }

        $meta = [];
        $dir = $this->files->uploadDir($upload->id);

        foreach (['mask' => 'png', 'final' => 'jpg', 'thumb' => 'jpg'] as $key => $ext) {
            $file = $extras[$key] ?? null;

            if ($file instanceof UploadedFile && $file->isValid() && $file->getSize() <= self::EXTRA_LIMIT_BYTES) {
                $meta["{$key}_path"] = $file->storeAs($dir, "{$key}.{$ext}", 'local');
            }
        }

        if ($upload->kind === UploadKind::Photo) {
            $meta['photo_params'] = $this->decodeJson($extras['photo_params'] ?? null);
            $meta['warnings'] = $this->decodeJson($extras['warnings'] ?? null) ?? [];
            $meta['processed'] = is_array($meta['photo_params']);
        }

        if ($mime === 'application/pdf') {
            $browserCount = is_numeric($extras['page_count'] ?? null) ? max(1, (int) $extras['page_count']) : null;
            $result = $this->pdf->inspect($this->files->absolute($upload->path), $browserCount);

            if ($result['encrypted']) {
                $this->files->disk()->deleteDirectory($dir);
                $upload->delete();

                throw ValidationException::withMessages(['file' => __('upload.pdf_password')]);
            }

            $meta['page_count'] = $result['page_count'];
            $meta['page_count_verified'] = $result['verified'];
        }

        $upload->forceFill(['mime' => $mime, 'meta' => $meta, 'completed_at' => now()])->save();

        return $upload;
    }

    /** finfo reports DOCX as a zip and old DOC as CDF; recognise them properly. */
    private function resolveMime(Upload $upload): string
    {
        $mime = $this->files->mime($upload->path);
        $ext = strtolower(pathinfo($upload->original_name, PATHINFO_EXTENSION));

        if (in_array($mime, ['application/zip', 'application/octet-stream'], true) && $ext === 'docx' && $this->isDocx($upload->path)) {
            return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }

        if (in_array($mime, ['application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office'], true) && $ext === 'doc') {
            return 'application/msword';
        }

        return $mime;
    }

    private function isDocx(string $path): bool
    {
        if (! class_exists(\ZipArchive::class)) {
            return true;
        }

        $zip = new \ZipArchive;

        if ($zip->open($this->files->absolute($path)) !== true) {
            return false;
        }

        $ok = $zip->locateName('word/document.xml') !== false;
        $zip->close();

        return $ok;
    }

    private function decodeJson(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || strlen($value) > 20000) {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }
}
