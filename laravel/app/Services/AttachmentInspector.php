<?php

namespace App\Services;

use ZipArchive;

/**
 * Decides what an uploaded file really is from its bytes, never from its name.
 * Accepts PDF, DWG, DXF, XLSX, XLS, DOCX, JPG, PNG and ZIP. Refuses macros, programs, nested archives and zip bombs.
 */
class AttachmentInspector
{
    private const EXECUTABLE = ['exe', 'dll', 'com', 'bat', 'cmd', 'scr', 'msi', 'ps1', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'hta', 'jar', 'sh', 'app', 'apk', 'lnk', 'cpl', 'pif', 'reg', 'php', 'phtml', 'phar'];

    private const MACRO = ['xlsm', 'xltm', 'xlam', 'docm', 'dotm', 'pptm', 'ppsm', 'potm'];

    private const ARCHIVE = ['zip', 'rar', '7z', 'gz', 'tgz', 'tar', 'bz2', 'xz', 'cab', 'iso'];

    private const MAX_ENTRIES = 500;

    private const MAX_EXPANDED = 300 * 1024 * 1024;

    private const MAX_RATIO = 100;

    /** @return array{0: ?string, 1: ?string} [type, problem]: exactly one of them is null */
    public function inspect(string $path): array
    {
        $size = (int) @filesize($path);
        if ($size === 0) {
            return [null, 'empty'];
        }
        $head = (string) file_get_contents($path, false, null, 0, 4096);

        return match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => @getimagesize($path) ? ['jpg', null] : [null, 'broken'],
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => @getimagesize($path) ? ['png', null] : [null, 'broken'],
            (bool) preg_match('/^AC10[0-9]{2}/', $head) => ['dwg', null],
            str_starts_with($head, 'AutoCAD Binary DXF') => ['dxf', null],
            str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") => $this->ole($path),
            str_starts_with($head, "PK\x03\x04") => $this->zip($path),
            str_starts_with($head, 'MZ'), str_starts_with($head, "\x7FELF"), str_starts_with($head, '#!') => [null, 'executable'],
            $this->looksLikeDxf($head) => ['dxf', null],
            // Last of all: some PDFs start with a few stray bytes, but a ZIP or a program that merely contains this text is not a PDF.
            str_contains(substr($head, 0, 1024), '%PDF-') => ['pdf', null],
            default => [null, 'type'],
        };
    }

    /** Returns [status, detail] using a ClamAV socket when one is configured. */
    public function scan(string $path): array
    {
        $socket = config('redecor.clamav_socket');
        if (! $socket) {
            return ['unscanned', ''];
        }
        $conn = @stream_socket_client(str_contains($socket, '://') ? $socket : 'unix://'.$socket, $code, $error, 5);
        if (! $conn) {
            return ['error', mb_substr("ClamAV: {$error}", 0, 200)];
        }
        stream_set_timeout($conn, 60);
        // The scanner hangs up when a file is over its own limit. What it said before that is still the answer.
        $send = fn (string $bytes) => @fwrite($conn, $bytes) === strlen($bytes);
        $file = fopen($path, 'rb');
        $open = $send("zINSTREAM\0");
        while ($open && ! feof($file)) {
            $chunk = (string) fread($file, 65536);
            $open = $chunk === '' || $send(pack('N', strlen($chunk)).$chunk);
        }
        $open && $send(pack('N', 0));
        $answer = trim((string) @stream_get_contents($conn), "\0\n ");
        fclose($file);
        fclose($conn);

        return match (true) {
            str_ends_with($answer, 'FOUND') => ['infected', mb_substr($answer, 0, 200)],
            str_ends_with($answer, 'OK') => ['clean', ''],
            default => ['error', mb_substr($answer, 0, 200)],
        };
    }

    private function looksLikeDxf(string $head): bool
    {
        return (bool) preg_match('/^\s*(999\s[^\n]*\n\s*)*0\s*\r?\n\s*SECTION\s*\r?\n/', $head);
    }

    /** Old Office files: only Excel workbooks without VBA. */
    private function ole(string $path): array
    {
        $raw = (string) file_get_contents($path);
        $wide = fn (string $s) => mb_convert_encoding($s, 'UTF-16LE', 'ASCII');
        if (str_contains($raw, $wide('_VBA_PROJECT')) || str_contains($raw, '_VBA_PROJECT') || str_contains($raw, $wide('Macros'))) {
            return [null, 'macro'];
        }

        return str_contains($raw, $wide('Workbook')) || str_contains($raw, $wide('Book')) ? ['xls', null] : [null, 'type'];
    }

    private function zip(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return [null, 'broken'];
        }
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return [null, 'bomb'];
            }
            $names = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $name = str_replace('\\', '/', $entry['name']);
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $names[] = $name;
                if (str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)|^[A-Za-z]:#', $name)) {
                    return [null, 'path'];
                }
                if (basename(strtolower($name)) === 'vbaproject.bin' || in_array($ext, self::MACRO, true)) {
                    return [null, 'macro'];
                }
                if (in_array($ext, self::EXECUTABLE, true)) {
                    return [null, 'executable'];
                }
                if (in_array($ext, self::ARCHIVE, true)) {
                    return [null, 'archive'];
                }
                $total += $entry['size'];
                if ($total > self::MAX_EXPANDED || ($entry['comp_size'] > 0 && $entry['size'] / $entry['comp_size'] > self::MAX_RATIO && $entry['size'] > 1024 * 1024)) {
                    return [null, 'bomb'];
                }
            }
            if (in_array('[Content_Types].xml', $names, true)) {
                return match (true) {
                    in_array('xl/workbook.xml', $names, true) => ['xlsx', null],
                    in_array('word/document.xml', $names, true) => ['docx', null],
                    default => [null, 'type'],
                };
            }

            return ['zip', null];
        } finally {
            $zip->close();
        }
    }
}
