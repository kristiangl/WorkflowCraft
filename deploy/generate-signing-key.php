<?php

// Creates a release-signing key pair. Runs anywhere PHP has the sodium extension:  php generate-signing-key.php
// Add the secret key to GitHub as the Actions secret WORKFLOWCRAFT_SIGNING_KEY and the public key to config/updates.php.

declare(strict_types=1);

if (! function_exists('sodium_crypto_sign_keypair')) {
    fwrite(STDERR, "Enable the PHP sodium extension.\n");
    exit(1);
}

$pair = sodium_crypto_sign_keypair();
fwrite(STDOUT, "Public key (add to config/updates.php):\n".base64_encode(sodium_crypto_sign_publickey($pair))."\n\n");
fwrite(STDOUT, "Secret key (GitHub Actions secret WORKFLOWCRAFT_SIGNING_KEY, never commit it):\n".base64_encode(sodium_crypto_sign_secretkey($pair))."\n");
