<?php

namespace App\Services\Templates;

/** Converts a Word document to PDF with LibreOffice, when the host has it. */
class WordToPdf
{
    public function binary(): ?string
    {
        if (! function_exists('proc_open')) {
            return null;
        }
        foreach (array_filter([config('documents.soffice'), \App\Models\Organisation::find(\App\Models\Organisation::DEFAULT_ID)?->setting('soffice_path'),
            '/usr/bin/soffice', '/usr/local/bin/soffice', '/usr/lib/libreoffice/program/soffice', '/Applications/LibreOffice.app/Contents/MacOS/soffice']) as $candidate) {
            if (self::looksLikeSoffice($candidate) && @is_file($candidate) && @is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /** Only LibreOffice's own launcher is ever run. */
    public static function looksLikeSoffice(string $path): bool
    {
        return in_array(basename($path), ['soffice', 'soffice.bin', 'libreoffice'], true) && ! str_contains($path, "\0");
    }

    /**
     * Check a path before saving it as the LibreOffice to use: it must be LibreOffice's launcher, and running
     * it with --version must report LibreOffice. Returns a problem to show, or null when it is usable.
     */
    public function check(string $path): ?string
    {
        if (! function_exists('proc_open')) {
            return 'This host does not let PHP run programs (proc_open is disabled), so LibreOffice cannot be used.';
        }
        $real = realpath($path);
        if (! $real || ! self::looksLikeSoffice($path) || ! self::looksLikeSoffice($real) || ! is_file($real) || ! is_executable($real)) {
            return 'Enter the full path to LibreOffice’s soffice program, e.g. /home/you/libreoffice/squashfs-root/opt/libreoffice25.2/program/soffice.';
        }
        $folder = storage_path('app/private/tmp/lo-check-'.bin2hex(random_bytes(6)));
        @mkdir($folder, 0700, true);
        $process = proc_open([$path, '-env:UserInstallation=file://'.$folder, '--version'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes, $folder, ['HOME' => $folder]);
        if (! is_resource($process)) {
            return 'LibreOffice could not be started.';
        }
        stream_set_timeout($pipes[1], 60);
        $output = (string) stream_get_contents($pipes[1], 2000);
        fclose($pipes[1]);
        proc_close($process);
        \App\Services\Updates\ReleaseSwap::delete($folder);

        return str_contains($output, 'LibreOffice') ? null : 'That program did not identify itself as LibreOffice.';
    }

    /** @return string|null the PDF path, or null when conversion is unavailable or failed */
    public function convert(string $docx): ?string
    {
        $binary = $this->binary();
        if (! $binary) {
            return null;
        }
        $folder = dirname($docx);
        $profile = $folder.'/lo-profile';
        @mkdir($profile, 0700, true);
        $process = proc_open([$binary, '-env:UserInstallation=file://'.$profile, '--headless', '--norestore', '--convert-to', 'pdf', '--outdir', $folder, $docx],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $folder, ['HOME' => $folder]);
        if (! is_resource($process)) {
            return null;
        }
        $deadline = time() + 90;
        while (proc_get_status($process)['running'] && time() < $deadline) {
            usleep(200000);
        }
        if (proc_get_status($process)['running']) {
            proc_terminate($process);
        }
        proc_close($process);
        $pdf = $folder.'/'.pathinfo($docx, PATHINFO_FILENAME).'.pdf';

        return is_file($pdf) && filesize($pdf) > 0 ? $pdf : null;
    }
}
