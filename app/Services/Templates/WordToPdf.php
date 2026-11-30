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
        foreach (array_filter([config('documents.soffice'), '/usr/bin/soffice', '/usr/local/bin/soffice', '/usr/lib/libreoffice/program/soffice',
            '/Applications/LibreOffice.app/Contents/MacOS/soffice']) as $candidate) {
            if (@is_file($candidate) && @is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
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
