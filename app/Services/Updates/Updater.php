<?php

namespace App\Services\Updates;

use App\Support\ReleaseSignature;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * In-app updates for release installations on SQLite.
 *
 * download → extract (in batches) → install runs on the current version. install moves the
 * installation's configuration, storage and database into the extracted release and swaps the
 * folders. The first request served by the new version calls completePending(), which runs
 * migrations and leaves maintenance mode, or restores the previous version and database.
 *
 * Keep the pending-file location and completePending() working in every future release:
 * the version being replaced relies on the new version to finish the job.
 */
class Updater
{
    public const APP_ASSET = 'workflowcraft-app.zip';

    private const EXTRACT_BATCH = 1500;

    private const MAX_DOWNLOAD = 300 * 1024 * 1024;

    private const MAX_EXPANDED = 500 * 1024 * 1024;

    public function __construct(private ?string $app = null)
    {
        $this->app = rtrim($app ?? base_path(), '/');
    }

    public function currentVersion(): ?string
    {
        $version = is_file($this->app.'/.workflowcraft-version') ? trim((string) file_get_contents($this->app.'/.workflowcraft-version')) : '';

        return preg_match('/^v\d+\.\d+\.\d+$/D', $version) ? $version : null;
    }

    /** @return list<string> reasons in-app updates are unavailable on this installation */
    public function blockers(): array
    {
        $reasons = [];
        if (config('updates.public_keys') === []) {
            $reasons[] = 'This version has no release-signing keys, so updates cannot be verified.';
        }
        if (! function_exists('sodium_crypto_sign_verify_detached') || ! class_exists(ZipArchive::class)) {
            $reasons[] = 'Enable the PHP sodium and ZIP extensions.';
        }
        if (is_dir($this->app.'/.git')) {
            $reasons[] = 'This installation is a Git checkout. Update it with Git or deploy/update.sh.';
        } elseif ($this->currentVersion() === null) {
            $reasons[] = 'This installation was not installed from a release. Update it once with deploy/update-zip.sh.';
        }
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $reasons[] = 'In-app updates support SQLite installations. Use the command-line updater for MySQL or MariaDB.';
        }
        if (! is_writable($this->app) || ! is_writable(dirname($this->app))) {
            $reasons[] = 'The web server cannot write to the application folder and the folder that contains it.';
        }
        $backups = $this->backupRoot();
        if ($backups === $this->app || str_starts_with($backups.'/', $this->app.'/')) {
            $reasons[] = 'Keep the backup folder outside the application folder.';
        }

        return $reasons;
    }

    /** @return array{tag: string, name: string, notes: string, published_at: ?string, newer: bool, assets: array<string, array{url: string, download: string, size: int}>}|null */
    public function latest(bool $refresh = false): ?array
    {
        $key = 'workflowcraft.latest-release';
        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addMinutes(10), function () {
            try {
                $response = $this->github()->get(config('updates.api').'/repos/'.config('updates.repository').'/releases/latest');
            } catch (\Illuminate\Http\Client\ConnectionException) {
                throw new RuntimeException('GitHub could not be reached from this server. The host may block outgoing connections; try again shortly or ask your host.');
            }
            if (in_array($response->status(), [401, 403], true)) {
                throw new RuntimeException(config('updates.token')
                    ? 'GitHub refused the release token in WORKFLOWCRAFT_RELEASE_TOKEN. Check it has read access to '.config('updates.repository').' and has not expired.'
                    : 'GitHub refused the request, possibly a rate limit. Try again in an hour.');
            }
            if ($response->status() === 404) {
                throw new RuntimeException(config('updates.token')
                    ? 'No published release was found in '.config('updates.repository').', or the token cannot read it.'
                    : 'No published release was found. If '.config('updates.repository').' is a private repository, add a read-only GitHub token to .env as WORKFLOWCRAFT_RELEASE_TOKEN.');
            }
            if (! $response->ok()) {
                throw new RuntimeException('GitHub answered with an error ('.$response->status().'). Try again shortly.');
            }
            $tag = (string) $response->json('tag_name');
            if (! preg_match('/^v\d+\.\d+\.\d+$/D', $tag)) {
                return null;
            }
            $assets = [];
            foreach ((array) $response->json('assets') as $asset) {
                $assets[(string) ($asset['name'] ?? '')] = [
                    'url' => (string) ($asset['url'] ?? ''), 'download' => (string) ($asset['browser_download_url'] ?? ''), 'size' => (int) ($asset['size'] ?? 0),
                ];
            }

            return [
                'tag' => $tag, 'name' => (string) $response->json('name'), 'notes' => mb_substr((string) $response->json('body'), 0, 20000),
                'published_at' => $response->json('published_at'), 'assets' => $assets,
                'newer' => $this->isNewer($tag),
            ];
        });
    }

    public function isNewer(string $tag): bool
    {
        $current = $this->currentVersion();

        return $current !== null && version_compare(ltrim($tag, 'v'), ltrim($current, 'v'), '>');
    }

    public function state(): ?array
    {
        $file = $this->work().'/state.json';
        $state = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($state) ? $state : null;
    }

    /** Download the release and check its checksum and signature. */
    public function download(string $tag): array
    {
        $this->assertReady();
        $release = $this->latest(true);
        if (! $release || $release['tag'] !== $tag || ! $this->isNewer($tag)) {
            throw new RuntimeException('That release is no longer the latest newer version. Check for updates again.');
        }
        foreach ([self::APP_ASSET, self::APP_ASSET.'.sha256', self::APP_ASSET.'.sig'] as $name) {
            if (! isset($release['assets'][$name])) {
                throw new RuntimeException($name === self::APP_ASSET.'.sig'
                    ? 'This release is not signed. Install it with the command-line updater if you trust it.'
                    : "The release is missing {$name}.");
            }
        }
        if ($release['assets'][self::APP_ASSET]['size'] > self::MAX_DOWNLOAD) {
            throw new RuntimeException('The release download is unexpectedly large.');
        }

        $this->cancel();
        $work = $this->work();
        $zip = $work.'/'.self::APP_ASSET;
        $this->fetch($release['assets'][self::APP_ASSET], $zip);
        $receipt = $this->fetchText($release['assets'][self::APP_ASSET.'.sha256']);
        $signature = $this->fetchText($release['assets'][self::APP_ASSET.'.sig']);

        $sha = hash_file('sha256', $zip);
        if (! preg_match('/^([a-f0-9]{64})\s/', $receipt, $expected) || ! hash_equals($expected[1], $sha)) {
            @unlink($zip);
            throw new RuntimeException('The download did not match its checksum. Try again.');
        }
        if (! ReleaseSignature::verify($tag, $sha, $signature, config('updates.public_keys'))) {
            @unlink($zip);
            throw new RuntimeException('The release signature is invalid. Nothing was installed.');
        }

        return $this->saveState(['tag' => $tag, 'sha256' => $sha, 'step' => 'downloaded', 'next' => 0, 'total' => null]);
    }

    /** Extract the next batch of files into the staging folder. */
    public function extract(): array
    {
        $this->assertReady();
        $state = $this->state();
        if (! $state || ! in_array($state['step'], ['downloaded', 'extracting'], true)) {
            throw new RuntimeException('Download the release first.');
        }
        $zipPath = $this->work().'/'.self::APP_ASSET;
        if (! is_file($zipPath) || ! hash_equals($state['sha256'], hash_file('sha256', $zipPath))) {
            throw new RuntimeException('The downloaded release changed. Download it again.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The release ZIP cannot be opened.');
        }
        try {
            $staging = $this->staging();
            if ($state['step'] === 'downloaded') {
                $this->inspect($zip);
                ReleaseSwap::delete($staging);
                if (! mkdir($staging, 0755)) {
                    throw new RuntimeException('Could not create the staging folder beside the application.');
                }
                $state['total'] = $zip->numFiles;
            }

            $names = [];
            for ($index = $state['next']; $index < min($state['next'] + self::EXTRACT_BATCH, $zip->numFiles); $index++) {
                $names[] = $zip->getNameIndex($index);
            }
            if ($names && ! $zip->extractTo($staging, $names)) {
                throw new RuntimeException('Extraction failed. Check the free disk space.');
            }
            $state['next'] += count($names);
        } finally {
            $zip->close();
        }

        if ($state['next'] >= $state['total']) {
            $marker = $staging.'/.workflowcraft-version';
            if (! is_file($marker) || trim((string) file_get_contents($marker)) !== $state['tag'] || ! is_file($staging.'/vendor/autoload.php')) {
                throw new RuntimeException('The extracted release is incomplete or has the wrong version.');
            }
            $state['step'] = 'extracted';
        } else {
            $state['step'] = 'extracting';
        }

        return $this->saveState($state);
    }

    /**
     * Back up the database, then swap the extracted release into place. After this returns, the
     * files on disk belong to the new version, so the caller must respond without loading more code.
     */
    public function install(): array
    {
        $this->assertReady();
        $state = $this->state();
        if (! $state || $state['step'] !== 'extracted' || ! is_dir($this->staging())) {
            throw new RuntimeException('Prepare the release before installing it.');
        }

        $lock = fopen($this->work().'/install.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another update is running.');
        }

        $from = $this->currentVersion();
        $backup = $this->backupRoot().'/'.gmdate('Ymd\THis\Z').'-'.$from.'-to-'.$state['tag'];
        if (! is_dir($this->backupRoot()) && ! mkdir($this->backupRoot(), 0700, true) || ! mkdir($backup, 0700)) {
            throw new RuntimeException('Could not create the backup folder.');
        }

        $this->maintenance(true);
        $items = $this->persistentItems();
        $carried = false;
        $moved = false;
        try {
            $database = $this->databaseItem();
            if ($database !== null) {
                $this->snapshot($backup.'/database.sqlite');
            }
            @unlink($this->work().'/'.self::APP_ASSET);
            $pending = [
                'from' => $from, 'to' => $state['tag'], 'backup' => $backup, 'previous' => $backup.'/application',
                'items' => $items, 'database' => $database, 'started_at' => now()->toIso8601String(),
            ];
            @unlink($this->work().'/state.json');
            $this->releaseDatabase();

            ReleaseSwap::carry($this->app, $this->staging(), $items);
            $carried = true;
            $pendingFile = $this->staging().'/'.$this->pendingPath();
            if (file_put_contents($pendingFile, json_encode($pending, JSON_PRETTY_PRINT)) === false) {
                throw new RuntimeException('Could not record the pending update.');
            }
            ReleaseSwap::rename($this->app, $pending['previous']);
            $moved = true;
            ReleaseSwap::rename($this->staging(), $this->app);
        } catch (Throwable $exception) {
            if ($moved && ! is_dir($this->app)) {
                @rename($backup.'/application', $this->app);
            }
            if ($carried) {
                @unlink($this->staging().'/'.$this->pendingPath());
                ReleaseSwap::carry($this->staging(), $this->app, $items);
            }
            $this->saveState($state);
            $this->maintenance(false);
            throw new RuntimeException('The update stopped before changing the installation: '.$exception->getMessage(), 0, $exception);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        return ['from' => $from, 'to' => $state['tag'], 'backup' => $backup];
    }

    /**
     * Run by the first request after a swap. Returns null when nothing is pending, 'completed'
     * after migrations, or 'rolled_back' after restoring the previous version.
     */
    public function completePending(): ?string
    {
        $file = $this->app.'/'.$this->pendingPath();
        if (! is_file($file)) {
            return null;
        }

        $lock = fopen(dirname($file).'/complete.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            return null;
        }
        try {
            if (! is_file($file)) {
                return null;
            }
            $pending = json_decode((string) file_get_contents($file), true);
            if (! is_array($pending)) {
                @unlink($file);

                return null;
            }

            try {
                $this->migrate();
            } catch (Throwable $exception) {
                report($exception);
                $this->rollBack($pending, $exception->getMessage());

                return 'rolled_back';
            }

            @unlink($file);
            $this->clearCompiledViews();
            $this->writeResult(['status' => 'completed', 'from' => $pending['from'], 'to' => $pending['to'],
                'backup' => $pending['backup'], 'finished_at' => now()->toIso8601String()]);
            $this->maintenance(false);
            Cache::forget('workflowcraft.latest-release');

            return 'completed';
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function result(): ?array
    {
        $file = $this->work().'/result.json';
        $result = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($result) ? $result : null;
    }

    public function cancel(): void
    {
        @unlink($this->work().'/state.json');
        @unlink($this->work().'/'.self::APP_ASSET);
        ReleaseSwap::delete($this->staging());
    }

    public function staging(): string
    {
        return $this->app.'.update';
    }

    public function backupRoot(): string
    {
        return rtrim((string) (config('updates.backup_path') ?: dirname($this->app).'/workflowcraft-backups'), '/');
    }

    protected function maintenance(bool $down): void
    {
        $down ? Artisan::call('down', ['--retry' => 60, '--refresh' => 15]) : Artisan::call('up');
    }

    protected function migrate(): void
    {
        if (Artisan::call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException(trim(Artisan::output()) ?: 'Migrations failed.');
        }
    }

    /** Close the database so its file can be moved or replaced. */
    protected function releaseDatabase(): void
    {
        DB::disconnect();
    }

    protected function snapshot(string $target): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('VACUUM INTO '.$pdo->quote($target));
        if (! is_file($target) || ! filesize($target)) {
            throw new RuntimeException('The database backup is empty.');
        }
    }

    private function rollBack(array $pending, string $reason): void
    {
        $this->releaseDatabase();
        if ($pending['database'] !== null && is_file($pending['backup'].'/database.sqlite')) {
            foreach (['', '-wal', '-shm'] as $suffix) {
                @unlink($this->app.'/'.$pending['database'].$suffix);
            }
            copy($pending['backup'].'/database.sqlite', $this->app.'/'.$pending['database']);
        }
        @unlink($this->app.'/'.$this->pendingPath());

        ReleaseSwap::carry($this->app, $pending['previous'], $pending['items']);
        ReleaseSwap::rename($this->app, $pending['backup'].'/failed-'.$pending['to']);
        ReleaseSwap::rename($pending['previous'], $this->app);

        $this->clearCompiledViews();
        $this->writeResult(['status' => 'rolled_back', 'from' => $pending['from'], 'to' => $pending['to'],
            'backup' => $pending['backup'], 'message' => mb_substr($reason, 0, 2000), 'finished_at' => now()->toIso8601String()]);
        @unlink($this->app.'/storage/framework/down');
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /**
     * Compiled Blade views travel with storage/ into the other version. Their files are newer than the
     * release's templates, so Laravel would keep serving the old pages; remove them so they rebuild.
     */
    private function clearCompiledViews(): void
    {
        foreach (glob($this->app.'/storage/framework/views/*.php') ?: [] as $compiled) {
            @unlink($compiled);
        }
    }

    /** @return list<string> */
    private function persistentItems(): array
    {
        $items = ['.env', '.htaccess', 'storage'];
        if (($database = $this->databaseItem()) !== null) {
            array_push($items, $database, $database.'-wal', $database.'-shm');
        }

        return $items;
    }

    /** The SQLite file's path inside the installation, or null when it lives elsewhere. */
    protected function databaseItem(): ?string
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return null;
        }
        $path = realpath((string) DB::connection()->getConfig('database'));

        return $path && str_starts_with($path, $this->app.'/') ? substr($path, strlen($this->app) + 1) : null;
    }

    private function inspect(ZipArchive $zip): void
    {
        if ($zip->numFiles < 1 || $zip->numFiles > 30000) {
            throw new RuntimeException('The release ZIP has an unexpected number of files.');
        }
        $expanded = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $file = $zip->statIndex($index);
            $zip->getExternalAttributesIndex($index, $system, $attributes);
            $expanded += $file['size'];
            if (preg_match('~(^/|[\\\\:\x00]|(?:^|/)\.\.(?:/|$))~', $file['name'])
                || (($attributes >> 16) & 0170000) === 0120000 || $expanded > self::MAX_EXPANDED) {
                throw new RuntimeException('The release ZIP contains an unsafe path or is too large.');
            }
        }
    }

    private function assertReady(): void
    {
        @set_time_limit(300);
        if ($reasons = $this->blockers()) {
            throw new RuntimeException($reasons[0]);
        }
    }

    private function github()
    {
        $request = Http::withHeaders(['User-Agent' => 'WorkflowCraft-Updater', 'Accept' => 'application/vnd.github+json'])->timeout(30);

        return config('updates.token') ? $request->withToken(config('updates.token')) : $request;
    }

    private function fetch(array $asset, string $target): void
    {
        $response = config('updates.token')
            ? $this->github()->withHeaders(['Accept' => 'application/octet-stream'])->timeout(240)->sink($target)->get($asset['url'])
            : Http::withHeaders(['User-Agent' => 'WorkflowCraft-Updater'])->timeout(240)->sink($target)->get($asset['download']);
        if (! $response->successful()) {
            @unlink($target);
            throw new RuntimeException('The release download failed. Try again.');
        }
    }

    private function fetchText(array $asset): string
    {
        $target = tempnam($this->work(), 'asset-');
        try {
            $this->fetch($asset, $target);

            return (string) file_get_contents($target, false, null, 0, 4096);
        } finally {
            @unlink($target);
        }
    }

    private function saveState(array $state): array
    {
        file_put_contents($this->work().'/state.json', json_encode($state, JSON_PRETTY_PRINT), LOCK_EX);

        return $state;
    }

    private function writeResult(array $result): void
    {
        $work = $this->work();
        file_put_contents($work.'/result.json', json_encode($result, JSON_PRETTY_PRINT), LOCK_EX);
    }

    private function pendingPath(): string
    {
        return 'storage/app/private/updates/pending.json';
    }

    private function work(): string
    {
        $work = $this->app.'/storage/app/private/updates';
        if (! is_dir($work) && ! mkdir($work, 0700, true)) {
            throw new RuntimeException('Could not create the update work folder.');
        }

        return $work;
    }
}
