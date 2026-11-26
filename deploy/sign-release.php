<?php

// Signs a built application ZIP:  WORKFLOWCRAFT_SIGNING_KEY=... php deploy/sign-release.php vX.Y.Z path/to/workflowcraft-app.zip
// Writes path/to/workflowcraft-app.zip.sig and checks it against the public keys this version trusts.

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use App\Support\ReleaseSignature;

[, $tag, $zip] = $argv + [null, null, null];
$secret = getenv('WORKFLOWCRAFT_SIGNING_KEY');
if (! is_string($tag) || ! preg_match('/^v\d+\.\d+\.\d+$/D', $tag) || ! is_string($zip) || ! is_file($zip)) {
    fwrite(STDERR, "Usage: php deploy/sign-release.php vMAJOR.MINOR.PATCH workflowcraft-app.zip\n");
    exit(2);
}
if (! $secret) {
    fwrite(STDERR, "Set WORKFLOWCRAFT_SIGNING_KEY to sign this release.\n");
    exit(1);
}

$keys = (require __DIR__.'/../config/updates.php')['public_keys'];
$sha = hash_file('sha256', $zip);
$signature = ReleaseSignature::sign($tag, $sha, $secret);
if (! ReleaseSignature::verify($tag, $sha, $signature, $keys)) {
    fwrite(STDERR, "The signing key does not match any public key in config/updates.php.\n");
    exit(1);
}

file_put_contents($zip.'.sig', $signature."\n");
fwrite(STDOUT, "Signed {$tag}.\n");
