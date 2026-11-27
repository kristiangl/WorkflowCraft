<?php

return [
    // GitHub repository that publishes signed WorkflowCraft releases.
    'repository' => env('WORKFLOWCRAFT_REPOSITORY', 'kristiangl/WorkflowCraft'),

    'api' => rtrim(env('WORKFLOWCRAFT_RELEASE_API', 'https://api.github.com'), '/'),

    // Optional read-only token for private release repositories.
    'token' => env('WORKFLOWCRAFT_RELEASE_TOKEN'),

    // Ed25519 public keys (base64) trusted to sign releases. Keep earlier keys during a rotation.
    // In-app updates stay disabled until at least one key is listed.
    'public_keys' => [
        '0JWBwk1ZoZLJ5nXaWoZxbYQIlbeQBWoPHZgPEClaALk=',
    ],

    'backup_path' => env('WORKFLOWCRAFT_BACKUP_PATH'),
];
