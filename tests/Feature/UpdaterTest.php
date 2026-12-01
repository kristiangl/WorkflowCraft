<?php

namespace Tests\Feature;

use App\Services\Updates\ReleaseSwap;
use App\Services\Updates\Updater;
use App\Support\ReleaseSignature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class UpdaterTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private string $appPath;

    private array $keys;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/workflowcraft-updater-'.bin2hex(random_bytes(4));
        $this->appPath = $this->root.'/app';
        mkdir($this->appPath.'/storage/app/private', 0755, true);
        mkdir($this->appPath.'/database', 0755, true);
        mkdir($this->appPath.'/storage/framework/views', 0755, true);
        file_put_contents($this->appPath.'/storage/framework/views/compiled-old-page.php', '<?php // stale');
        file_put_contents($this->appPath.'/.workflowcraft-version', "v0.4.0\n");
        file_put_contents($this->appPath.'/.env', "APP_KEY=keep-me\n");
        file_put_contents($this->appPath.'/storage/app/private/receipt.pdf', 'receipt');
        file_put_contents($this->appPath.'/database/database.sqlite', 'old-database');
        $this->keys = ReleaseSignature::generate();
        config(['updates.public_keys' => [$this->keys['public']], 'updates.backup_path' => $this->root.'/backups', 'updates.token' => null]);
    }

    protected function tearDown(): void
    {
        ReleaseSwap::delete($this->root);
        parent::tearDown();
    }

    public function test_signatures_bind_the_tag_and_checksum(): void
    {
        $sha = hash('sha256', 'release');
        $signature = ReleaseSignature::sign('v1.2.3', $sha, $this->keys['secret']);

        $this->assertTrue(ReleaseSignature::verify('v1.2.3', $sha, $signature, [$this->keys['public']]));
        $this->assertFalse(ReleaseSignature::verify('v1.2.4', $sha, $signature, [$this->keys['public']]));
        $this->assertFalse(ReleaseSignature::verify('v1.2.3', hash('sha256', 'other'), $signature, [$this->keys['public']]));
        $this->assertFalse(ReleaseSignature::verify('v1.2.3', $sha, $signature, [ReleaseSignature::generate()['public']]));
        $this->assertFalse(ReleaseSignature::verify('v1.2.3', $sha, 'not a signature', [$this->keys['public']]));
    }

    public function test_a_signed_release_is_installed_and_completed(): void
    {
        $this->fakeRelease('v0.5.0');
        $updater = $this->updater();

        $this->assertSame([], $updater->blockers());
        $this->assertTrue($updater->latest()['newer']);
        $this->prepare($updater, 'v0.5.0');
        $installed = $updater->install();

        $this->assertSame("v0.5.0\n", file_get_contents($this->appPath.'/.workflowcraft-version'));
        $this->assertSame("APP_KEY=keep-me\n", file_get_contents($this->appPath.'/.env'));
        $this->assertSame('receipt', file_get_contents($this->appPath.'/storage/app/private/receipt.pdf'));
        $this->assertSame('old-database', file_get_contents($this->appPath.'/database/database.sqlite'));
        $this->assertFileExists($this->appPath.'/vendor/autoload.php');
        $this->assertFileDoesNotExist($this->appPath.'.update');
        $this->assertSame("v0.4.0\n", file_get_contents($installed['backup'].'/application/.workflowcraft-version'));
        $this->assertSame('old-database', file_get_contents($installed['backup'].'/database.sqlite'));
        $this->assertSame([true], $updater->maintenance);

        $this->assertFileExists($this->appPath.'/storage/framework/views/compiled-old-page.php');
        $this->assertSame('completed', $updater->completePending());
        $this->assertSame('completed', $updater->result()['status']);
        $this->assertFileDoesNotExist($this->appPath.'/storage/framework/views/compiled-old-page.php');
        $this->assertSame([true, false], $updater->maintenance);
        $this->assertNull($updater->completePending());
    }

    public function test_failed_migrations_restore_the_previous_version_and_database(): void
    {
        $this->fakeRelease('v0.5.0');
        $updater = $this->updater();
        $this->prepare($updater, 'v0.5.0');
        $installed = $updater->install();
        file_put_contents($this->appPath.'/database/database.sqlite', 'half-migrated');
        $updater->failMigration = true;

        file_put_contents($this->appPath.'/storage/framework/views/compiled-new-page.php', '<?php // newer release');
        $this->assertSame('rolled_back', $updater->completePending());
        $this->assertSame([], glob($this->appPath.'/storage/framework/views/*.php'));
        $this->assertSame("v0.4.0\n", file_get_contents($this->appPath.'/.workflowcraft-version'));
        $this->assertSame('old-database', file_get_contents($this->appPath.'/database/database.sqlite'));
        $this->assertSame("APP_KEY=keep-me\n", file_get_contents($this->appPath.'/.env'));
        $this->assertSame('receipt', file_get_contents($this->appPath.'/storage/app/private/receipt.pdf'));
        $this->assertFileExists($installed['backup'].'/failed-v0.5.0/vendor/autoload.php');
        $this->assertSame('rolled_back', $updater->result()['status']);
        $this->assertSame('Migration exploded.', $updater->result()['message']);
    }

    public function test_releases_signed_by_an_unknown_key_are_refused(): void
    {
        $this->fakeRelease('v0.5.0', ReleaseSignature::generate()['secret']);
        $updater = $this->updater();
        $this->assertRefused(fn () => $updater->download('v0.5.0'), 'signature is invalid');
        $this->assertNull($updater->state());
        $this->assertFileDoesNotExist($this->appPath.'.update');
    }

    public function test_tampered_downloads_are_refused(): void
    {
        $this->fakeRelease('v0.5.0', null, true);
        $this->assertRefused(fn () => $this->updater()->download('v0.5.0'), 'checksum');
    }

    public function test_older_releases_and_missing_keys_are_refused(): void
    {
        $this->fakeRelease('v0.3.9');
        $updater = $this->updater();
        $this->assertFalse($updater->latest(true)['newer']);
        $this->assertRefused(fn () => $updater->download('v0.3.9'), 'no longer the latest');

        config(['updates.public_keys' => []]);
        $this->assertContains('This version has no release-signing keys, so updates cannot be verified.', $this->updater()->blockers());
    }

    public function test_only_installation_admins_can_open_updates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $confirmed = ['auth.password_confirmed_at' => time()];
        Http::fake(['api.github.com/*' => Http::response(['message' => 'Not Found'], 404)]);

        $this->actingAs($staff)->withSession($confirmed)->get(route('updates.index'))->assertForbidden();
        $this->actingAs($admin)->withSession($confirmed)->get(route('updates.index'))->assertOk()
            ->assertSee('If kristiangl/WorkflowCraft is a private repository, add a read-only GitHub token');
        $this->get(route('settings.edit'))->assertSee(route('updates.index'));

        $this->post(route('organisations.create'), ['name' => 'Second workspace'])->assertRedirect();
        $this->get(route('updates.index'))->assertForbidden();
    }

    private function prepare(Updater $updater, string $tag): void
    {
        $state = $updater->download($tag);
        $this->assertSame('downloaded', $state['step']);
        do {
            $state = $updater->extract();
        } while ($state['step'] !== 'extracted');
    }

    private function assertRefused(callable $callback, string $message): void
    {
        try {
            $callback();
            $this->fail('The release was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    private function updater(): TestUpdater
    {
        return new TestUpdater($this->appPath);
    }

    private function fakeRelease(string $tag, ?string $signingKey = null, bool $corrupt = false): void
    {
        $zip = $this->releaseZip($tag);
        $sha = hash('sha256', $zip);
        $signature = ReleaseSignature::sign($tag, $sha, $signingKey ?? $this->keys['secret']);
        $base = 'https://github.com/example/releases/download/'.$tag.'/';
        $assets = [];
        foreach ([Updater::APP_ASSET => strlen($zip), Updater::APP_ASSET.'.sha256' => 80, Updater::APP_ASSET.'.sig' => 90] as $name => $size) {
            $assets[] = ['name' => $name, 'size' => $size, 'url' => 'https://api.github.com/assets/'.$name, 'browser_download_url' => $base.$name];
        }

        Http::fake([
            'api.github.com/repos/*' => Http::response(['tag_name' => $tag, 'name' => 'WorkflowCraft '.$tag, 'body' => 'Notes', 'published_at' => '2026-11-27T00:00:00Z', 'assets' => $assets]),
            $base.Updater::APP_ASSET => Http::response($corrupt ? $zip.'tampered' : $zip),
            $base.Updater::APP_ASSET.'.sha256' => Http::response($sha.'  '.Updater::APP_ASSET."\n"),
            $base.Updater::APP_ASSET.'.sig' => Http::response($signature."\n"),
        ]);
    }

    private function releaseZip(string $tag): string
    {
        $path = tempnam(sys_get_temp_dir(), 'workflowcraft-release-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('.workflowcraft-version', $tag."\n");
        $zip->addFromString('vendor/autoload.php', "<?php\n");
        $zip->addFromString('storage/app/.gitignore', "*\n");
        $zip->addFromString('public/index.php', "<?php\n");
        $zip->close();
        try {
            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }
}

class TestUpdater extends Updater
{
    public array $maintenance = [];

    public bool $failMigration = false;

    protected function maintenance(bool $down): void
    {
        $this->maintenance[] = $down;
    }

    protected function migrate(): void
    {
        if ($this->failMigration) {
            throw new RuntimeException('Migration exploded.');
        }
    }

    protected function releaseDatabase(): void
    {
        // The test database is in memory; disconnecting would discard it.
    }

    protected function snapshot(string $target): void
    {
        copy($this->databaseFile(), $target);
    }

    protected function databaseItem(): ?string
    {
        return 'database/database.sqlite';
    }

    private function databaseFile(): string
    {
        return (new \ReflectionProperty(Updater::class, 'app'))->getValue($this).'/database/database.sqlite';
    }
}
