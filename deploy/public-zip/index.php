<?php

declare(strict_types=1);

const PAYLOAD = 'workflowcraft-app.zip';
const RECEIPT = 'workflowcraft-app.zip.sha256';

function isWithin(string $path, string $parent): bool
{
    return $path === $parent || str_starts_with($path, $parent.DIRECTORY_SEPARATOR);
}

function privatePath(): string
{
    $public = realpath(__DIR__);
    if (preg_match('~^(/home[0-9]*/[^/]+)/~D', $public, $match)) {
        $home = $match[1];
    } else {
        $home = dirname($public);
    }
    $override = getenv('WORKFLOWCRAFT_PRIVATE_PATH');
    $path = $override ?: $home.'/.workflowcraft-'.substr(hash('sha256', $public), 0, 16);
    $parent = realpath(dirname($path));
    if ($parent === false || basename($path) === '.' || basename($path) === '..') {
        throw new RuntimeException('The parent of the private installation directory must exist.');
    }
    $path = $parent.DIRECTORY_SEPARATOR.basename($path);
    if (isWithin($path, $public) || preg_match('~[/\\\\](?:public_html|www|htdocs)(?:[/\\\\]|$)~i', $path) || is_link($path)) {
        throw new RuntimeException('Choose a private application directory outside the web root.');
    }

    return $path;
}

function extractPackage(string $staging): void
{
    $archive = __DIR__.'/'.PAYLOAD;
    $receipt = @file_get_contents(__DIR__.'/'.RECEIPT);
    if (! is_file($archive) || ! is_string($receipt) || ! preg_match('/^([a-f0-9]{64})\s/', $receipt, $expected)
        || ! hash_equals($expected[1], hash_file('sha256', $archive))) {
        throw new RuntimeException('The installation bundle is incomplete or damaged.');
    }

    $zip = new ZipArchive;
    if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
        throw new RuntimeException('The application package cannot be opened.');
    }

    try {
        $expanded = 0;
        if ($zip->numFiles > 30000) {
            throw new RuntimeException('The application package contains too many files.');
        }
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $file = $zip->statIndex($index);
            $name = $file['name'];
            $zip->getExternalAttributesIndex($index, $system, $attributes);
            $expanded += $file['size'];
            if (preg_match('~(^/|[\\\\:\x00]|(?:^|/)\.\.(?:/|$))~', $name)
                || (($attributes >> 16) & 0170000) === 0120000 || $expanded > 350 * 1024 * 1024) {
                throw new RuntimeException('The application package contains an invalid path or is too large.');
            }
        }
        if (! $zip->extractTo($staging)) {
            throw new RuntimeException('The application package could not be extracted.');
        }
    } finally {
        $zip->close();
    }
}

function origin(string $input): string
{
    $url = rtrim(trim($input), '/');
    $parts = parse_url($url);
    $secure = ($parts['scheme'] ?? '') === 'https';
    $loopback = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && in_array($parts['host'] ?? '', ['localhost', '127.0.0.1'], true) && ($parts['scheme'] ?? '') === 'http';
    if ((! $secure && ! $loopback) || ! filter_var($url, FILTER_VALIDATE_URL)
        || array_diff(array_keys($parts ?: []), ['scheme', 'host', 'port'])
        || ! preg_match('~^https?://[A-Za-z0-9.-]+(?::[0-9]+)?$~D', $url)) {
        throw new RuntimeException('Enter the HTTPS origin for this domain, without a path.');
    }

    return $url;
}

function install(string $private, string $url): void
{
    if (! class_exists(ZipArchive::class) || ! extension_loaded('pdo_sqlite') || ! extension_loaded('mbstring')) {
        throw new RuntimeException('Enable PHP ZIP, PDO SQLite and mbstring before installing.');
    }
    $lock = fopen($private.'.lock', 'c');
    if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Another installation is running.');
    }

    try {
        if (file_exists($private)) {
            throw new RuntimeException('The private installation location already exists.');
        }
        $staging = $private.'.install-'.bin2hex(random_bytes(6));
        umask(0077);
        if (! mkdir($staging, 0700)) {
            throw new RuntimeException('The hosting account cannot create the private application directory.');
        }
        extractPackage($staging);
        file_put_contents($staging.'/.htaccess', "Require all denied\n");
        $environment = "APP_NAME=WorkflowCraft\nAPP_ENV=production\nAPP_DEBUG=false\nAPP_URL=".$url
            ."\nAPP_KEY=base64:".base64_encode(random_bytes(32))
            ."\nDB_CONNECTION=sqlite\nSESSION_DRIVER=database\nSESSION_SECURE_COOKIE="
            .(str_starts_with($url, 'https:') ? 'true' : 'false')."\n";
        if (file_put_contents($staging.'/.env', $environment) === false || ! touch($staging.'/database/database.sqlite')) {
            throw new RuntimeException('Could not initialise the private configuration.');
        }

        require $staging.'/vendor/autoload.php';
        $app = require $staging.'/bootstrap/app.php';
        $kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
        if ($kernel->call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException('Database initialisation failed. Check the PHP error log and the private staging directory.');
        }
        $app['db']->disconnect();
        if (! rename($staging, $private)) {
            throw new RuntimeException('Could not move the prepared application into the private directory.');
        }
    } finally {
        fclose($lock);
    }
}

function serveAsset(string $private): bool
{
    $path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    $types = ['css' => 'text/css', 'js' => 'text/javascript', 'woff2' => 'font/woff2', 'png' => 'image/png', 'ico' => 'image/x-icon', 'txt' => 'text/plain'];
    $type = $types[pathinfo($path, PATHINFO_EXTENSION)] ?? null;
    if (! $type || ! preg_match('~^/[a-zA-Z0-9_./-]+$~D', $path) || str_contains($path, '/.')) {
        return false;
    }
    $public = realpath($private.'/public');
    $file = realpath($public.$path);
    if (! $file || ! isWithin($file, $public) || ! is_file($file)) {
        return false;
    }
    header('Content-Type: '.$type);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=300');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        readfile($file);
    }

    return true;
}

try {
    $private = privatePath();
    if (is_file($private.'/.env') && is_file($private.'/public/index.php')) {
        if (! serveAsset($private)) {
            require $private.'/public/index.php';
        }
        exit;
    }

    session_start();
    header('Cache-Control: no-store');
    $_SESSION['workflowcraft_install_csrf'] ??= bin2hex(random_bytes(32));
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (! is_string($_POST['_token'] ?? null) || ! hash_equals($_SESSION['workflowcraft_install_csrf'], $_POST['_token'])) {
            http_response_code(419);
            throw new RuntimeException('Reload the installer and try again.');
        }
        install($private, origin((string) ($_POST['origin'] ?? '')));
        unset($_SESSION['workflowcraft_install_csrf']);
        header('Location: /setup', true, 303);
        exit;
    }
} catch (Throwable $exception) {
    http_response_code(503);
    $message = $exception instanceof RuntimeException ? $exception->getMessage() : 'Installation failed. Check the PHP error log.';
    error_log('WorkflowCraft installer: '.$exception::class);
}

$escape = static fn (string $text) => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en-AU">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install WorkflowCraft</title>
<style>
:root{font:16px system-ui,sans-serif;color:#162438;background:#f4f7f8}
main{max-width:560px;margin:8vh auto;padding:30px;background:white;border:1px solid #dee7eb;border-radius:16px}
header{background:#101c2d;color:white;padding:14px 18px;border-radius:10px;font-size:22px;font-weight:750;letter-spacing:-.04em}
header span{color:#75e5bb} p{line-height:1.55} label{display:grid;gap:8px;font-weight:650}
input,button{font:inherit;padding:10px;border:1px solid #dee7eb;border-radius:8px}
button{margin-top:16px;background:#126654;color:white;border:0;cursor:pointer}
.alert{padding:10px;border-radius:8px;background:#fff0f3;color:#8b253e}
</style>
<main>
<header>Workflow<span>Craft</span></header>
<h1>Install WorkflowCraft</h1>
<p>Set up the application and SQLite database in a private directory on this host.</p>
<?php if (isset($message)): ?><p class="alert" role="alert"><?= $escape($message) ?></p><?php endif; ?>
<?php if (isset($_SESSION['workflowcraft_install_csrf'])): ?>
<form method="post">
    <input type="hidden" name="_token" value="<?= $escape($_SESSION['workflowcraft_install_csrf']) ?>">
    <label>Site origin <input type="url" name="origin" placeholder="https://work.example.com" required></label>
    <button type="submit">Install WorkflowCraft</button>
</form>
<?php endif; ?>
</main>
</html>
