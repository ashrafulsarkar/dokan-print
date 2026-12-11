<?php

namespace App\Services\Files;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

/**
 * Server-side page count check with smalot/pdfparser (§14-2). Pure PHP. Large files are
 * not parsed (kept within the shared-hosting time/memory budget); the browser's count is
 * then kept and marked unverified.
 */
class PdfInspector
{
    private const MAX_PARSE_BYTES = 25 * 1024 * 1024;

    /**
     * @return array{page_count: int|null, verified: bool, encrypted: bool}
     */
    public function inspect(string $absolutePath, ?int $browserCount = null): array
    {
        $head = (string) @file_get_contents($absolutePath, false, null, 0, 1024 * 64);
        $tail = (string) @file_get_contents($absolutePath, false, null, max(0, filesize($absolutePath) - 1024 * 64));

        if (str_contains($head, '/Encrypt') || str_contains($tail, '/Encrypt')) {
            return ['page_count' => $browserCount, 'verified' => false, 'encrypted' => true];
        }

        if (filesize($absolutePath) > self::MAX_PARSE_BYTES) {
            return ['page_count' => $browserCount, 'verified' => false, 'encrypted' => false];
        }

        try {
            $config = new Config;
            $config->setRetainImageContent(false);
            $config->setDecodeMemoryLimit(32 * 1024 * 1024);
            $count = count((new Parser([], $config))->parseFile($absolutePath)->getPages());

            return $count > 0
                ? ['page_count' => $count, 'verified' => true, 'encrypted' => false]
                : ['page_count' => $browserCount, 'verified' => false, 'encrypted' => false];
        } catch (\Throwable $e) {
            $encrypted = str_contains(strtolower($e->getMessage()), 'secured');

            return ['page_count' => $browserCount, 'verified' => false, 'encrypted' => $encrypted];
        }
    }
}
