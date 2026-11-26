<?php

// Verifies a downloaded release with the keys trusted by THIS installation:
//   php deploy/verify-release.php vX.Y.Z workflowcraft-app.zip workflowcraft-app.zip.sig
// Exit 0: verified. Exit 3: this installation trusts no keys yet. Other codes: verification failed.

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use App\Support\ReleaseSignature;

[, $tag, $zip, $sig] = $argv + [null, null, null, null];
$keys = (require __DIR__.'/../config/updates.php')['public_keys'];
if ($keys === []) {
    fwrite(STDERR, "This installation has no release-signing keys, so the signature was not checked.\n");
    exit(3);
}
if (! is_string($tag) || ! is_string($zip) || ! is_file($zip) || ! is_string($sig) || ! is_file($sig)) {
    fwrite(STDERR, "The release signature is missing.\n");
    exit(1);
}
if (! ReleaseSignature::verify($tag, hash_file('sha256', $zip), (string) file_get_contents($sig), $keys)) {
    fwrite(STDERR, "The release signature is invalid.\n");
    exit(1);
}

fwrite(STDOUT, "Signature verified for {$tag}.\n");
