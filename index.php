<?php
declare(strict_types=1);

// Hostinger Git deployments place this repository in public_html. The actual
// web entry point remains in public/ so application code stays non-public.
require __DIR__ . '/public/index.php';
