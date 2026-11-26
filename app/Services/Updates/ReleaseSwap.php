<?php

namespace App\Services\Updates;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Filesystem steps for replacing an installation with a prepared release. Every step uses
 * rename() within one filesystem, so each move is near-instant and can be undone.
 */
class ReleaseSwap
{
    /**
     * Move installation-owned items (configuration, storage, database) from one tree to another.
     * Release copies of those paths in the destination are discarded first. On failure, the items
     * already moved are put back before the exception is rethrown.
     *
     * @param  list<string>  $items  paths relative to both trees
     */
    public static function carry(string $from, string $to, array $items): void
    {
        $moved = [];
        try {
            foreach ($items as $item) {
                $source = $from.'/'.$item;
                if (! file_exists($source) && ! is_link($source)) {
                    continue;
                }
                $target = $to.'/'.$item;
                if (file_exists($target) || is_link($target)) {
                    self::delete($target);
                }
                if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0755, true)) {
                    throw new RuntimeException("Could not prepare {$item}.");
                }
                if (! @rename($source, $target)) {
                    throw new RuntimeException("Could not move {$item}.");
                }
                $moved[] = $item;
            }
        } catch (RuntimeException $exception) {
            foreach (array_reverse($moved) as $item) {
                @rename($to.'/'.$item, $from.'/'.$item);
            }
            throw $exception;
        }
    }

    public static function delete(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        if (! is_dir($path)) {
            return;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() && ! $file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($path);
    }

    public static function rename(string $from, string $to): void
    {
        if (! @rename($from, $to)) {
            throw new RuntimeException('Could not move '.basename($from).' to '.$to.'.');
        }
    }
}
