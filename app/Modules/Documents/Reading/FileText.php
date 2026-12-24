<?php

declare(strict_types=1);

namespace App\Modules\Documents\Reading;

use Illuminate\Support\Facades\Process;

/** Gets the words out of a PDF or a photo, on our own server. */
final class FileText
{
    public function from(string $file, string $mime): string
    {
        if ($mime !== 'application/pdf') {
            return $this->fromPicture($file);
        }

        $text = Process::timeout(30)->run(['pdftotext', '-layout', '-l', '5', $file, '-'])->output();

        // A scanned PDF holds a picture and almost no words.
        if (mb_strlen(trim($text)) >= 40) {
            return $text;
        }

        $picture = $this->firstPage($file, 200);

        if ($picture === null) {
            return $text;
        }

        try {
            return $this->fromPicture($picture);
        } finally {
            @unlink($picture);
        }
    }

    /** The first page as a picture. The caller removes the file. */
    public function firstPage(string $pdf, int $dpi): ?string
    {
        $out = tempnam(sys_get_temp_dir(), 'page');

        if ($out === false) {
            return null;
        }

        @unlink($out);
        $done = Process::timeout(30)->run(['pdftoppm', '-png', '-singlefile', '-f', '1', '-l', '1', '-r', (string) $dpi, $pdf, $out]);

        return $done->successful() && is_file("{$out}.png") ? "{$out}.png" : null;
    }

    private function fromPicture(string $file): string
    {
        return Process::timeout(60)->env(['OMP_THREAD_LIMIT' => '1'])->run(['tesseract', $file, 'stdout', '-l', 'eng', '--psm', '4'])->output();
    }
}
