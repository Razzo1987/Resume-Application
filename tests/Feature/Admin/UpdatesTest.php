<?php

use App\Filament\Pages\ManageSystem;
use App\Filament\Pages\ManageUpdates;
use App\Models\User;
use App\Support\Cron\Cron;
use App\Support\Cron\CronJobs;
use App\Support\Languages\Locales;
use App\Support\Settings\Settings;
use App\Support\System\Maintenance;
use App\Support\System\SystemStatus;
use App\Support\System\Updater;
use App\Support\Update\AutoUpdate;
use App\Support\Update\CronStop;
use App\Support\Update\GitHub;
use App\Support\Update\GitHubKeys;
use App\Support\Update\PackageInspector;
use App\Support\Update\Release;
use App\Support\Update\ReleaseChecker;
use App\Support\Update\ReleaseDownloader;
use App\Support\Update\Signature;
use App\Support\Update\UpdateSources;
use App\Support\Update\UpdateStorage;
use App\Themes\ThemeManager;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
| Updates from the admin: release check on GitHub, chunked download and upload, package checks,
| extraction outside Laravel (resources/update/updater.php) and completion.
| Everything happens in a test folder with the layout of a package installation (webroot + core/),
| so the tests do not touch the project files.
*/

require_once dirname(__DIR__, 3).'/resources/update/updater.php';

// Versions relative to the project one (VERSION), so the tests stay valid at every release:
// UPDATES_FIX is a newer fix release (same x.y), UPDATES_FEATURE the next x.y
[$major, $minor, $patch] = array_map(intval(...), explode('.', trim((string) file_get_contents(dirname(__DIR__, 3).'/VERSION'))));
define('UPDATES_CURRENT', "{$major}.{$minor}.{$patch}");
define('UPDATES_FIX', "{$major}.{$minor}.".($patch + 6));
define('UPDATES_FIX_NEXT', "{$major}.{$minor}.".($patch + 7));
define('UPDATES_FEATURE', "{$major}.".($minor + 1).'.0');

beforeEach(function () {
    Http::preventStrayRequests();
    app()->setLocale('it');

    $this->web = sys_get_temp_dir().'/resume-update-'.bin2hex(random_bytes(4));
    $this->core = "{$this->web}/core";

    foreach (['core/storage/framework', 'core/storage/app/private', 'core/app', 'uploads', 'themes', 'core/themes'] as $directory) {
        File::ensureDirectoryExists("{$this->web}/{$directory}");
    }

    // Package installation, with site data and configuration that an update must not touch
    file_put_contents("{$this->core}/manifest.json", '{"name":"resume-app","version":"2.0.2","files":{}}');
    file_put_contents("{$this->core}/.env", 'APP_KEY=secret');
    file_put_contents("{$this->web}/.htaccess", 'custom rules');
    file_put_contents("{$this->web}/uploads/photo.webp", 'original');
    file_put_contents("{$this->core}/app/Old.php", '<?php // 2.0.2');

    // Themes: only base (plus the ones added by single tests)
    symlink(base_path('themes/base'), "{$this->web}/core/themes/base");
    $this->app->singleton(ThemeManager::class, fn (): ThemeManager => new ThemeManager(
        themesPath: "{$this->web}/core/themes",
        activeName: 'base',
        baseName: 'base',
        publicPath: $this->web,
    ));

    $this->app->instance(UpdateStorage::class, new UpdateStorage("{$this->core}/storage"));
    $this->app->bind(PackageInspector::class, fn (): PackageInspector => new PackageInspector(app(Updater::class), app(ThemeManager::class), $this->core, $this->web));
    $this->state = "{$this->core}/storage/framework/resume-update.json";
    config(['resume.updates.signing_keys' => [base64_encode(sodium_crypto_sign_publickey(testSigningKey()))]]);
});

afterEach(function () {
    @unlink("{$this->web}/core/themes/base");
    File::deleteDirectory($this->web);
    app(Maintenance::class)->off();
});

/**
 * Test package: $extra adds or replaces entries (null removes them, "name/" is a folder).
 *
 * @param  array<string, string|null>  $extra
 * @param  array<string, mixed>  $requires
 */
function updatePackage(string $version, array $extra = [], array $requires = ['php' => '8.4.0', 'extensions' => ['zip']]): string
{
    $path = sys_get_temp_dir().'/resume-package-'.bin2hex(random_bytes(4)).'.zip';
    $entries = array_replace([
        'index.php' => '<?php // front controller '.$version,
        'core/VERSION' => $version."\n",
        'core/manifest.json' => json_encode(['name' => 'resume-app', 'version' => $version, 'requires' => $requires, 'files' => []]),
        'core/artisan' => '#!/usr/bin/env php',
        'core/bootstrap/app.php' => '<?php // '.$version,
        'core/vendor/autoload.php' => '<?php // '.$version,
        'core/app/Old.php' => '<?php // '.$version,
        'core/app/NewFeature.php' => '<?php // added in '.$version,
        'core/storage/logs/' => '',
        'core/storage/logs/.gitignore' => '*',
        'themes/base/assets/app-NEW.css' => 'body{}',
    ], $extra);

    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);

    foreach ($entries as $name => $content) {
        if ($content === null) {
            continue;
        }

        str_ends_with($name, '/') ? $zip->addEmptyDir(rtrim($name, '/')) : $zip->addFromString($name, $content);
    }

    $zip->close();

    return $path;
}

/**
 * GitHub API response for a release.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function githubRelease(string $version, array $overrides = [], int $size = 30): array
{
    $base = 'https://api.github.com/repos/Razzo1987/Resume-Application/releases/assets';
    $download = "https://github.com/Razzo1987/Resume-Application/releases/download/v{$version}";

    return array_replace([
        'tag_name' => "v{$version}",
        'name' => "Resume App {$version}",
        'draft' => false,
        'prerelease' => false,
        'body' => "## Novità\n- prima cosa\n- <script>alert(1)</script>",
        'html_url' => "https://github.com/Razzo1987/Resume-Application/releases/tag/v{$version}",
        'published_at' => '2026-11-02T10:00:00Z',
        'assets' => [
            ['id' => 11, 'name' => "resume-app-{$version}.zip", 'size' => $size, 'url' => "{$base}/11", 'browser_download_url' => "{$download}/resume-app-{$version}.zip"],
            ['id' => 12, 'name' => "resume-app-{$version}.zip.sha256", 'size' => 90, 'url' => "{$base}/12", 'browser_download_url' => "{$download}/resume-app-{$version}.zip.sha256"],
            ['id' => 13, 'name' => "resume-app-{$version}.zip.sig", 'size' => 88, 'url' => "{$base}/13", 'browser_download_url' => "{$download}/resume-app-{$version}.zip.sig"],
        ],
    ], $overrides);
}

/**
 * Key pair of the tests, used in place of the maintainer's one (config resume.updates.signing_keys).
 */
function testSigningKey(): string
{
    static $keypair = null;

    return $keypair ??= sodium_crypto_sign_keypair();
}

/**
 * Content of the .sig file of a package signed with the key of the tests.
 */
function signatureFor(string $content): string
{
    return base64_encode(sodium_crypto_sign_detached($content, sodium_crypto_sign_secretkey(testSigningKey())));
}

function fakeLatestRelease(array $data, int $status = 200): void
{
    Http::fake(['api.github.com/repos/Razzo1987/Resume-Application/releases/latest' => Http::response($data, $status)]);
}

// --- Extraction (script outside Laravel) ----------------------------------------------------------------

it('maps package paths to the core and the web root, never to site data', function (string $name, ?string $expected) {
    expect(resume_updater_target($name, '/web', '/home/core'))->toBe($expected);
})->with([
    ['index.php', '/web/index.php'],
    ['themes/base/assets/app.css', '/web/themes/base/assets/app.css'],
    ['core/app/X.php', '/home/core/app/X.php'],
    ['core/themes/base/theme.json', '/home/core/themes/base/theme.json'],
    ['core/storage/logs/', '/home/core/storage/logs'],
    ['core/.env', null],
    ['core/storage/app/private/cv/cv.pdf', null],
    ['core/themes/demo-pro/theme.json', null],
    ['themes/demo-pro/assets/app.css', null],
    ['uploads/photo.webp', null],
    ['.htaccess', null],
    ['core-path.php', null],
]);

it('refuses package paths that point outside the site', function (string $name) {
    expect(fn () => resume_updater_target($name, '/web', '/home/core'))->toThrow(RuntimeException::class);
})->with(['../evil.php', 'core/../../evil.php', '/etc/passwd', 'C:/evil.php', 'core\\evil.php', "core/a\0b"]);

it('extracts a package in short steps, leaving data and configuration untouched', function () {
    $package = updatePackage(UPDATES_FIX, [
        'core/.env' => 'APP_KEY=from-package',
        '.htaccess' => 'from package',
        'uploads/photo.webp' => 'from package',
        'core/storage/app/private/cv.pdf' => 'from package',
        'themes/demo-pro/assets/app.css' => 'pro',
        'core/themes/demo-pro/theme.json' => '{}',
    ]);
    file_put_contents($this->state, json_encode(['token' => 'abc', 'zip' => $package, 'next' => 0, 'total' => 17, 'return' => '/admin/system?update=finish']));

    $steps = 0;

    do {
        $result = resume_updater_step($this->state, $this->web, $this->core, 5.0, 4);
        $steps++;
    } while (! $result['done']);

    expect($steps)->toBe(5)
        ->and($result['redirect'])->toBe('/admin/system?update=finish')
        ->and($this->state)->not->toBeFile()
        ->and(file_get_contents("{$this->core}/app/Old.php"))->toContain(UPDATES_FIX)
        ->and(file_get_contents("{$this->core}/app/NewFeature.php"))->toContain(UPDATES_FIX)
        ->and(file_get_contents("{$this->web}/themes/base/assets/app-NEW.css"))->toBe('body{}')
        ->and("{$this->core}/storage/logs")->toBeDirectory()
        ->and(file_get_contents("{$this->core}/.env"))->toBe('APP_KEY=secret')
        ->and(file_get_contents("{$this->web}/.htaccess"))->toBe('custom rules')
        ->and(file_get_contents("{$this->web}/uploads/photo.webp"))->toBe('original')
        ->and("{$this->core}/storage/app/private/cv.pdf")->not->toBeFile()
        ->and("{$this->web}/themes/demo-pro")->not->toBeDirectory()
        ->and("{$this->core}/themes/demo-pro")->not->toBeDirectory()
        ->and(glob("{$this->web}/**/*.resume-tmp") ?: [])->toBe([]);

    @unlink($package);
});

it('stops on an unsafe entry without losing its place, so it can be retried', function () {
    $package = updatePackage(UPDATES_FIX, ['core/zz/../../../evil.php' => 'x']);
    file_put_contents($this->state, json_encode(['token' => 'abc', 'zip' => $package, 'next' => 0, 'total' => 12, 'return' => '/']));

    expect(fn () => resume_updater_step($this->state, $this->web, $this->core))->toThrow(RuntimeException::class)
        ->and(json_decode((string) file_get_contents($this->state), true)['next'])->toBe(0)
        ->and(dirname($this->web).'/evil.php')->not->toBeFile();

    @unlink($package);
});

// --- Package checks -------------------------------------------------------------------------------------

it('accepts a newer package that this server can run', function () {
    $report = app(PackageInspector::class)->inspect($package = updatePackage(UPDATES_FIX));

    expect($report->ok())->toBeTrue()
        ->and($report->version)->toBe(UPDATES_FIX)
        ->and($report->currentVersion)->toBe(app(Updater::class)->codeVersion())
        ->and($report->entries)->toBe(11);

    @unlink($package);
});

it('refuses packages that cannot be installed', function (string $package, string $expected) {
    $report = app(PackageInspector::class)->inspect($package);

    expect($report->ok())->toBeFalse()
        ->and(implode("\n", $report->problems))->toContain($expected);

    @unlink($package);
})->with([
    'not a zip' => [fn () => tap(sys_get_temp_dir().'/resume-not-zip.zip', fn (string $path) => file_put_contents($path, 'text')), 'non è un archivio zip'],
    'not a package' => [fn () => updatePackage(UPDATES_FIX, ['core/vendor/autoload.php' => null]), 'core/vendor/autoload.php'],
    'older version' => [fn () => updatePackage('1.9.0'), 'più vecchia'],
    'php too old' => [fn () => updatePackage(UPDATES_FIX, [], ['php' => '99.0.0']), 'PHP 99.0.0'],
    'missing extension' => [fn () => updatePackage(UPDATES_FIX, [], ['extensions' => ['resume_missing_extension']]), 'resume_missing_extension'],
    'unsafe path' => [fn () => updatePackage(UPDATES_FIX, ['../evil.php' => 'x']), '../evil.php'],
    'incompatible theme' => [function () {
        File::ensureDirectoryExists("{$this->core}/themes/demo-pro/views");
        file_put_contents("{$this->core}/themes/demo-pro/theme.json", json_encode(['name' => 'demo-pro', 'title' => 'Demo PRO', 'version' => '1.0.0', 'requires' => ['resume-app' => '^2.0']]));

        return updatePackage('3.0.0');
    }, 'Demo PRO'],
    'development copy' => [function () {
        unlink("{$this->core}/manifest.json");

        return updatePackage(UPDATES_FIX);
    }, 'installazione da pacchetto'],
]);

// --- Releases on GitHub ---------------------------------------------------------------------------------

it('finds a newer release on GitHub, without sending a key to a public repository', function () {
    app(GitHubKeys::class)->save(null, 'Themes', ['*'], 'github_pat_test');

    Http::fake(fn (Request $request) => str_ends_with($request->url(), '/repos/Razzo1987/Resume-Application')
        ? Http::response(['private' => false])
        : Http::response(githubRelease(UPDATES_FIX)));

    $status = app(ReleaseChecker::class)->check();
    $release = app(ReleaseChecker::class)->available();

    expect($status['error'])->toBeNull()
        ->and($release?->version)->toBe(UPDATES_FIX)
        ->and($release?->package['name'])->toBe('resume-app-'.UPDATES_FIX.'.zip')
        ->and(app(ReleaseChecker::class)->isStale())->toBeFalse()
        // Read with the key the first time, then GitHub says it is public: no key from now on
        ->and(app(GitHub::class)->repository('Razzo1987/Resume-Application')['private'])->toBeFalse()
        ->and(app(UpdateSources::class)->find('app')?->access())->toBe('public');

    $sent = count(Http::recorded());
    app(ReleaseChecker::class)->check();
    $later = Http::recorded()->slice($sent)->values()->all();

    expect($later)->toHaveCount(1)
        ->and($later[0][0]->hasHeader('Authorization'))->toBeFalse()
        ->and($later[0][0]->hasHeader('X-GitHub-Api-Version'))->toBeTrue();
});

it('reads a public repository even with an expired key, and says the key is no longer valid', function () {
    $key = app(GitHubKeys::class)->save(null, 'Old', ['*'], 'github_pat_expired');

    Http::fake(fn (Request $request) => $request->hasHeader('Authorization')
        ? Http::response(['message' => 'Bad credentials'], 401)
        : Http::response(githubRelease(UPDATES_FIX)));

    expect(app(ReleaseChecker::class)->check()['error'])->toBeNull()
        ->and(app(ReleaseChecker::class)->available()?->version)->toBe(UPDATES_FIX)
        ->and(app(GitHubKeys::class)->find($key->id)?->state())->toBe('invalid')
        ->and(app(SystemStatus::class)->alerts())->toHaveKey('github_key_expired');
});

it('keeps the GitHub keys encrypted and chooses the most specific one for a repository', function () {
    $keys = app(GitHubKeys::class);
    $all = $keys->save(null, 'All', ['*'], 'github_pat_all');
    $owner = $keys->save(null, 'Acme', ['acme/*'], 'github_pat_owner');
    $one = $keys->save(null, 'Themes', ['acme/themes'], 'github_pat_one');

    expect(file_get_contents($keys->file()))->not->toContain('github_pat_')
        ->and($keys->forRepository('acme/themes')?->id)->toBe($one->id)
        ->and($keys->forRepository('ACME/other')?->id)->toBe($owner->id)
        ->and($keys->forRepository('someone/else')?->id)->toBe($all->id);

    // The .env key wins over the admin key for every repository, never over a more specific one
    config(['resume.updates.token' => 'from_env']);

    expect($keys->forRepository('someone/else')?->source)->toBe('env')
        ->and($keys->forRepository('acme/themes')?->id)->toBe($one->id);

    config(['resume.updates.token' => null]);

    // A blank token keeps the saved one, a new token forgets what was known about the old one
    $keys->remember($one->id, ['status' => 'ok', 'expires_at' => now()->addDays(5)->toAtomString()]);
    $keys->save($one->id, 'PRO themes', ['acme/themes'], '');

    expect($keys->find($one->id)?->label)->toBe('PRO themes')
        ->and($keys->find($one->id)?->token)->toBe('github_pat_one')
        ->and($keys->find($one->id)?->state())->toBe('expiring');

    $keys->save($one->id, 'PRO themes', ['acme/themes'], 'github_pat_new');

    expect($keys->find($one->id)?->state())->toBe('unchecked');

    expect(fn () => $keys->save(null, 'Bad', ['not a repository'], 'x'))->toThrow(InvalidArgumentException::class);

    $keys->delete($owner->id);

    expect($keys->forRepository('acme/other')?->id)->toBe($all->id);
});

it('turns the single token of the previous versions into a key for every repository', function () {
    $storage = app(UpdateStorage::class);
    File::ensureDirectoryExists($storage->directory());
    file_put_contents($storage->tokenFile(), Crypt::encryptString('github_pat_legacy'));

    $keys = app(GitHubKeys::class)->all();

    expect($keys)->toHaveCount(1)
        ->and($keys[0]->token)->toBe('github_pat_legacy')
        ->and($keys[0]->scopes)->toBe(['*'])
        ->and($storage->tokenFile())->not->toBeFile();
});

it('does not offer older versions, drafts or pre-releases', function (array $data) {
    fakeLatestRelease($data);
    app(ReleaseChecker::class)->check();

    expect(app(ReleaseChecker::class)->available())->toBeNull();
})->with([
    'same version' => [fn () => githubRelease(app(Updater::class)->codeVersion())],
    'older' => [fn () => githubRelease('1.9.0')],
    'draft' => [fn () => githubRelease(UPDATES_FIX, ['draft' => true])],
    'pre-release' => [fn () => githubRelease(UPDATES_FIX, ['prerelease' => true])],
    'not a version' => [fn () => githubRelease(UPDATES_FIX, ['tag_name' => 'nightly'])],
]);

it('explains a failed check and keeps the last known release', function () {
    Http::fake(['api.github.com/*' => Http::sequence()->push(githubRelease(UPDATES_FIX))->push(['message' => 'Not Found'], 404)]);
    app(ReleaseChecker::class)->check();
    $status = app(ReleaseChecker::class)->check();

    expect($status['error'])->toContain('privato')
        ->and(app(ReleaseChecker::class)->available()?->version)->toBe(UPDATES_FIX);
});

// --- Chunked download and upload ------------------------------------------------------------------------

it('downloads the package in chunks and checks its SHA-256', function () {
    $content = str_repeat('resume-app', 3);
    $release = Release::fromGitHub(githubRelease(UPDATES_FIX, size: strlen($content)));

    Http::fake(function (Request $request) use ($content) {
        if (str_ends_with($request->url(), '.sig')) {
            return Http::response(signatureFor($content));
        }

        if (str_ends_with($request->url(), '.sha256')) {
            return Http::response(hash('sha256', $content).'  resume-app-'.UPDATES_FIX.'.zip');
        }

        preg_match('/bytes=(\d+)-(\d+)/', $request->header('Range')[0] ?? '', $range);

        return Http::response(substr($content, (int) $range[1], (int) $range[2] - (int) $range[1] + 1), 206);
    });

    $downloader = new ReleaseDownloader(app(UpdateStorage::class), app(ReleaseChecker::class), app(GitHub::class), 8);
    $calls = 0;

    do {
        $result = $downloader->next($release);
        $calls++;
    } while (! $result['done']);

    expect($calls)->toBe(4)
        ->and($result['file'])->toBe('resume-app-'.UPDATES_FIX.'.zip')
        ->and(file_get_contents((string) app(UpdateStorage::class)->package('resume-app-'.UPDATES_FIX.'.zip')))->toBe($content);
});

it('deletes a download that does not match the published SHA-256', function () {
    $release = Release::fromGitHub(githubRelease(UPDATES_FIX, size: 10));

    Http::fake(fn (Request $request) => str_ends_with($request->url(), '.sha256')
        ? Http::response(str_repeat('0', 64).'  resume-app-'.UPDATES_FIX.'.zip')
        : Http::response('0123456789', 206));

    expect(fn () => (new ReleaseDownloader(app(UpdateStorage::class), app(ReleaseChecker::class), app(GitHub::class)))->next($release))
        ->toThrow(RuntimeException::class)
        ->and(app(UpdateStorage::class)->packages())->toBe([]);
});

it('refuses to download a release without its SHA-256 file', function () {
    $data = githubRelease(UPDATES_FIX);
    $data['assets'] = [$data['assets'][0]];
    $release = Release::fromGitHub($data);

    Http::fake(fn () => Http::response('0123456789', 206));

    expect(fn () => (new ReleaseDownloader(app(UpdateStorage::class), app(ReleaseChecker::class), app(GitHub::class)))->next($release))
        ->toThrow(RuntimeException::class, 'SHA-256');

    Http::assertNothingSent();
    expect(app(UpdateStorage::class)->packages())->toBe([]);
});

it('keeps only packages signed with the key of the app, and says when the signature was not checked', function () {
    $content = 'resume-app-package';
    $release = Release::fromGitHub(githubRelease(UPDATES_FIX, size: strlen($content)));
    $other = sodium_crypto_sign_keypair();
    $downloader = new ReleaseDownloader(app(UpdateStorage::class), app(ReleaseChecker::class), app(GitHub::class));

    // Signed with another key: the package is deleted
    Http::fake(fn (Request $request) => match (true) {
        str_ends_with($request->url(), '.sig') => Http::response(base64_encode(sodium_crypto_sign_detached($content, sodium_crypto_sign_secretkey($other)))),
        str_ends_with($request->url(), '.sha256') => Http::response(hash('sha256', $content).'  x.zip'),
        default => Http::response($content, 200),
    });

    expect(fn () => $downloader->next($release))->toThrow(RuntimeException::class, __('admin.updates.errors.signature_bad'))
        ->and(app(UpdateStorage::class)->packages())->toBe([]);

    // Without the .sig file the release is not downloaded at all
    $data = githubRelease(UPDATES_FIX);
    array_pop($data['assets']);

    expect(fn () => $downloader->next(Release::fromGitHub($data)))->toThrow(RuntimeException::class, '.sig');

    // A package uploaded by hand can be installed, with a note that its signature was not checked
    $storage = app(UpdateStorage::class);
    File::ensureDirectoryExists($storage->packagesDirectory());
    copy(updatePackage(UPDATES_FIX), $storage->packagesDirectory().'/resume-app-'.UPDATES_FIX.'.zip');
    $path = (string) $storage->package('resume-app-'.UPDATES_FIX.'.zip');

    expect($storage->isSigned($path))->toBeFalse()
        ->and(app(PackageInspector::class)->inspect($path)->notes)->toContain(__('admin.updates.notes.unsigned'));
});

it('checks the Ed25519 signatures of the packages', function () {
    $file = tempnam(sys_get_temp_dir(), 'sig');
    file_put_contents($file, random_bytes(2048));
    $keypair = sodium_crypto_sign_keypair();
    $signature = base64_encode(sodium_crypto_sign_detached((string) file_get_contents($file), sodium_crypto_sign_secretkey($keypair)));
    $key = base64_encode(sodium_crypto_sign_publickey($keypair));

    expect(Signature::verify($file, $signature."\n", ['not-a-key', $key]))->toBeTrue()
        ->and(Signature::verify($file, $signature, [base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()))]))->toBeFalse()
        ->and(Signature::verify($file, 'garbage', [$key]))->toBeFalse()
        ->and(Signature::keys([$key, 'short', $key]))->toBe([$key])
        // The real keys of the app are well formed
        ->and(Signature::keys(Signature::KEYS))->toHaveCount(2);

    unlink($file);
});

it('assembles a package uploaded in chunks, only for administrators', function () {
    $url = fn (array $query): string => route('filament.admin.update-upload').'?'.http_build_query($query);
    $send = fn (array $query, string $body) => $this->call('POST', $url($query), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $body);
    $query = ['id' => str_repeat('a', 32), 'count' => 3, 'name' => 'resume-app-'.UPDATES_FIX.'.zip'];

    Filament::setCurrentPanel('admin');
    $send([...$query, 'index' => 0], 'one|')->assertUnauthorized();

    $this->actingAs(User::factory()->create());

    $send([...$query, 'index' => 0], 'one|')->assertOk()->assertJson(['next' => 1]);
    $send([...$query, 'index' => 2], 'three')->assertStatus(409)->assertJson(['next' => 1]);
    $send([...$query, 'index' => 1], 'two|')->assertOk()->assertJson(['next' => 2]);
    $send([...$query, 'index' => 2], 'three')->assertOk()->assertJson(['done' => true, 'file' => 'resume-app-'.UPDATES_FIX.'.zip']);
    $send([...$query, 'index' => 0, 'name' => '../evil.php'], 'x')->assertStatus(422);

    expect(file_get_contents((string) app(UpdateStorage::class)->package('resume-app-'.UPDATES_FIX.'.zip')))->toBe('one|two|three');
});

it('does not keep the signed mark of a downloaded package replaced by one uploaded by hand', function () {
    $storage = app(UpdateStorage::class);
    $name = 'resume-app-'.UPDATES_FIX.'.zip';
    File::ensureDirectoryExists($storage->packagesDirectory());

    // A package downloaded from GitHub with a valid signature...
    file_put_contents($storage->packagesDirectory().'/'.$name, 'signed package');
    file_put_contents($storage->packagesDirectory().'/'.$name.'.signed', UPDATES_FIX);

    expect($storage->isSigned((string) $storage->package($name)))->toBeTrue();

    // ...replaced by an upload with the same name: it is no longer considered signed
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create());
    $this->call('POST', route('filament.admin.update-upload').'?'.http_build_query(['id' => str_repeat('b', 32), 'count' => 1, 'index' => 0, 'name' => $name]),
        [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'uploaded package')
        ->assertOk()->assertJson(['done' => true, 'file' => $name]);

    expect(file_get_contents((string) $storage->package($name)))->toBe('uploaded package')
        ->and($storage->isSigned((string) $storage->package($name)))->toBeFalse();
});

// --- From the admin -------------------------------------------------------------------------------------

it('shows a new version on the dashboard and on the system page', function () {
    seedDemo();
    $this->actingAs(User::factory()->create());
    app(Settings::class)->set(Updater::VERSION_KEY, app(Updater::class)->codeVersion());
    fakeLatestRelease(githubRelease(UPDATES_FIX));
    app(ReleaseChecker::class)->check();

    $this->get('/admin')->assertOk()->assertSee('Disponibile la versione '.UPDATES_FIX);

    $this->get('/admin/updates')
        ->assertOk()
        ->assertSee('Scarica e installa')
        ->assertSee('prima cosa')
        ->assertDontSee('<script>alert(1)</script>', escape: false);

    $this->get('/admin/system')->assertOk()->assertSee('Disponibile la '.UPDATES_FIX)->assertSee('Apri Aggiornamenti');
});

it('checks GitHub on request from the updates page', function () {
    seedDemo();
    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel('admin');
    fakeLatestRelease(githubRelease(UPDATES_FIX));

    Livewire::test(ManageUpdates::class)
        ->callAction('checkAll')
        ->assertNotified('Un aggiornamento disponibile');
});

it('updates from the system page: checks, safety copy, extraction outside Laravel, completion', function () {
    seedDemo();
    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel('admin');

    $storage = app(UpdateStorage::class);
    File::ensureDirectoryExists($storage->packagesDirectory());
    rename(updatePackage(UPDATES_FIX), $storage->packagesDirectory().'/resume-app-'.UPDATES_FIX.'.zip');
    $backups = glob(storage_path('app/private/backups/*.zip')) ?: [];

    Livewire::test(ManageUpdates::class)
        ->callAction('install', arguments: ['package' => 'resume-app-'.UPDATES_FIX.'.zip'])
        ->assertRedirectContains('?resume-update=');

    $state = json_decode((string) file_get_contents($storage->stateFile()), true);

    expect(app(Maintenance::class)->isOn())->toBeTrue()
        ->and($storage->updaterFile())->toBeFile()
        ->and($state['to'])->toBe(UPDATES_FIX)
        ->and($state['strings']['visitor_title'])->toBe(__('site.errors.maintenance_title', [], app(Locales::class)->default()))
        ->and($state['strings']['title'])->toBe('Aggiornamento in corso')
        ->and(count(glob(storage_path('app/private/backups/*.zip')) ?: []))->toBe(count($backups) + 1);

    // Extraction: the requests that index.php passes to the script while the state exists
    do {
        $result = resume_updater_step($storage->stateFile(), $this->web, $this->core);
    } while (! $result['done']);

    expect(file_get_contents("{$this->core}/app/NewFeature.php"))->toContain(UPDATES_FIX);

    // Back to the System page: automatic completion
    app(Settings::class)->set(Updater::VERSION_KEY, '2.0.1');

    Livewire::withQueryParams(['update' => 'finish'])
        ->test(ManageSystem::class)
        ->assertNotified(__('admin.system.update_completed'));

    expect(app(Maintenance::class)->isOn())->toBeFalse()
        ->and(app(Updater::class)->isPending())->toBeFalse()
        ->and($storage->packages())->toBe([])
        ->and($storage->updaterFile())->not->toBeFile()
        ->and($storage->runFile())->not->toBeFile();

    foreach (array_diff(glob(storage_path('app/private/backups/*.zip')) ?: [], $backups) as $file) {
        @unlink($file);
    }
});

it('refuses to start an update with a package that fails the checks', function () {
    seedDemo();
    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel('admin');

    $storage = app(UpdateStorage::class);
    File::ensureDirectoryExists($storage->packagesDirectory());
    rename(updatePackage('1.9.0'), $storage->packagesDirectory().'/resume-app-1.9.0.zip');

    Livewire::test(ManageUpdates::class)
        ->callAction('install', arguments: ['package' => 'resume-app-1.9.0.zip'])
        ->assertNotified(__('admin.updates.install_failed'))
        ->assertNoRedirect();

    expect($storage->isExtracting())->toBeFalse()->and(app(Maintenance::class)->isOn())->toBeFalse();
});

// --- Automatic updates with the cron --------------------------------------------------------------------

/**
 * Fake GitHub with the $version release and its package (downloadable in chunks, with SHA-256).
 */
function fakeGitHubWithPackage(string $version): void
{
    $content = (string) file_get_contents(updatePackage($version));

    Http::fake(function (Request $request) use ($version, $content) {
        if (str_ends_with($request->url(), 'releases/latest')) {
            return Http::response(githubRelease($version, size: strlen($content)));
        }

        if (str_ends_with($request->url(), '.sig')) {
            return Http::response(signatureFor($content));
        }

        if (str_ends_with($request->url(), '.sha256')) {
            return Http::response(hash('sha256', $content)."  resume-app-{$version}.zip");
        }

        preg_match('/bytes=(\d+)-(\d+)/', $request->header('Range')[0] ?? '', $range);

        return Http::response(substr($content, (int) $range[1], (int) $range[2] - (int) $range[1] + 1), 206);
    });
}

function autoUpdate(string $level): AutoUpdate
{
    app()->instance(Cron::class, $cron = new Cron(test()->core.'/storage'));
    CronJobs::register($cron);
    $cron->rememberWebRuntime();
    app(Settings::class)->set(AutoUpdate::SETTING, $level);
    app(Settings::class)->set(Updater::VERSION_KEY, app(Updater::class)->codeVersion());

    return app(AutoUpdate::class);
}

function sentMails(): array
{
    return app('mail.manager')->mailer()->getSymfonyTransport()->messages()->all();
}

it('only checks for new versions when automatic updates are off or the cron job is missing', function () {
    seedDemo();
    fakeGitHubWithPackage(UPDATES_FIX);
    $auto = autoUpdate(AutoUpdate::OFF);

    expect($auto->run(fromCron: true))->toBe('available '.UPDATES_FIX)
        ->and(app(UpdateStorage::class)->packages())->toBe([]);

    app(Settings::class)->set(AutoUpdate::SETTING, AutoUpdate::PATCH);

    expect($auto->run(fromCron: false))->toBe('available '.UPDATES_FIX)
        ->and(app(UpdateStorage::class)->packages())->toBe([]);
});

it('downloads a new version and tells the administrators', function () {
    seedDemo();
    User::factory()->create(['email' => 'admin@example.com']);
    fakeGitHubWithPackage(UPDATES_FEATURE);

    expect(autoUpdate(AutoUpdate::DOWNLOAD)->run(fromCron: true))->toBe('downloaded '.UPDATES_FEATURE)
        ->and(app(UpdateStorage::class)->package('resume-app-'.UPDATES_FEATURE.'.zip'))->toBeFile()
        ->and(app(AutoUpdate::class)->lastEvent()['type'])->toBe('downloaded')
        ->and(sentMails())->toHaveCount(1);

    $this->actingAs(User::query()->first());
    $this->get('/admin')->assertSee('La versione '.UPDATES_FEATURE.' è pronta da installare');
});

it('never installs a feature release by itself, only downloads it', function () {
    seedDemo();
    fakeGitHubWithPackage(UPDATES_FEATURE);

    expect(autoUpdate(AutoUpdate::PATCH)->run(fromCron: true))->toBe('downloaded '.UPDATES_FEATURE)
        ->and(app(UpdateStorage::class)->isExtracting())->toBeFalse()
        ->and(app(Maintenance::class)->isOn())->toBeFalse();
});

it('recognises fix releases', function (string $version, bool $patch) {
    expect(app(AutoUpdate::class)->isPatch($version))->toBe($patch);
})->with([
    [UPDATES_FIX, true],
    [UPDATES_FIX_NEXT, true],
    [UPDATES_FEATURE, false],
    ['3.0.0', false],
    [UPDATES_CURRENT, false],
    ['1.9.0', false],
]);

it('installs a fix release from the cron job and completes it in a new process', function () {
    seedDemo();
    User::factory()->create(['email' => 'admin@example.com']);
    fakeGitHubWithPackage(UPDATES_FIX);
    $auto = autoUpdate(AutoUpdate::PATCH);
    $backups = glob(storage_path('app/private/backups/*.zip')) ?: [];

    // First run: download, checks, content backup, maintenance, extraction; then the run stops
    expect(fn () => $auto->run(fromCron: true))->toThrow(CronStop::class, 'extracted '.UPDATES_FIX)
        ->and(file_get_contents("{$this->core}/app/NewFeature.php"))->toContain(UPDATES_FIX)
        ->and(file_get_contents("{$this->web}/uploads/photo.webp"))->toBe('original')
        ->and(app(UpdateStorage::class)->isExtracting())->toBeFalse()
        ->and(app(Maintenance::class)->isOn())->toBeTrue()
        ->and(count(glob(storage_path('app/private/backups/*.zip')) ?: []))->toBe(count($backups) + 1);

    // Next run (or "resume:update --finish"): migrations, cache, end of maintenance
    app(Settings::class)->set(Updater::VERSION_KEY, '2.0.1');

    expect(Artisan::call('resume:update', ['--finish' => true]))->toBe(0)
        ->and(app(Cron::class)->jobs()['updates']['message'])->toBe('installed '.UPDATES_FIX)
        ->and(app(Maintenance::class)->isOn())->toBeFalse()
        ->and(app(UpdateStorage::class)->runFile())->not->toBeFile()
        ->and($auto->lastEvent()['type'])->toBe('installed')
        ->and(collect(sentMails())->map(fn ($message) => $message->getOriginalMessage()->getSubject())->last())->toContain(UPDATES_FIX);

    foreach (array_diff(glob(storage_path('app/private/backups/*.zip')) ?: [], $backups) as $file) {
        @unlink($file);
    }
});

it('does not install a fix release the web server cannot run', function () {
    seedDemo();
    $content = (string) file_get_contents(updatePackage(UPDATES_FIX, requires: ['php' => '8.4.0', 'extensions' => ['zip', 'imaginary']]));

    Http::fake(function (Request $request) use ($content) {
        return match (true) {
            str_ends_with($request->url(), 'releases/latest') => Http::response(githubRelease(UPDATES_FIX, size: strlen($content))),
            str_ends_with($request->url(), '.sig') => Http::response(signatureFor($content)),
            str_ends_with($request->url(), '.sha256') => Http::response(hash('sha256', $content).'  resume-app-'.UPDATES_FIX.'.zip'),
            default => Http::response($content, 200),
        };
    });

    $auto = autoUpdate(AutoUpdate::PATCH);

    expect($auto->run(fromCron: true))->toContain('not installed '.UPDATES_FIX)
        ->and($auto->lastEvent()['type'])->toBe('failed')
        ->and(app(UpdateStorage::class)->isExtracting())->toBeFalse()
        ->and(app(Maintenance::class)->isOn())->toBeFalse();

    // After three attempts the version is left to the administrator
    $auto->run(fromCron: true);
    $auto->run(fromCron: true);

    expect($auto->run(fromCron: true))->toContain('too many attempts');
});

it('lets the administrator choose the automatic update level', function () {
    seedDemo();
    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel('admin');

    Livewire::test(ManageUpdates::class)
        ->callAction('autoUpdates', data: ['level' => AutoUpdate::PATCH])
        ->assertNotified(__('admin.messages.saved'));

    expect(app(AutoUpdate::class)->level())->toBe(AutoUpdate::PATCH);

    $this->get('/admin/updates')->assertOk()->assertSee('Installa da solo le versioni di correzione');
    $this->get('/admin/system')->assertOk()->assertSee('schedule:run');
});

it('checks GitHub at every cron run with a conditional request, and emails a new version once', function () {
    seedDemo();
    User::factory()->create(['email' => 'admin@example.com']);
    $content = (string) file_get_contents(updatePackage(UPDATES_FIX));
    $requests = [];

    Http::fake(function (Request $request) use (&$requests, $content) {
        $requests[] = $request->header('If-None-Match')[0] ?? null;

        return $request->hasHeader('If-None-Match')
            ? Http::response('', 304)
            : Http::response(githubRelease(UPDATES_FIX, size: strlen($content)), 200, ['ETag' => '"abc"']);
    });

    $auto = autoUpdate(AutoUpdate::OFF);

    expect($auto->run(fromCron: true))->toBe('available '.UPDATES_FIX)
        ->and($auto->run(fromCron: true))->toBe('available '.UPDATES_FIX)
        ->and($requests)->toBe([null, '"abc"'])
        ->and(sentMails())->toHaveCount(1)
        ->and(sentMails()[0]->getOriginalMessage()->getSubject())->toContain(UPDATES_FIX);

    // from the admin (no cron) the check is still at most every 12 hours
    $auto->run(fromCron: false);
    expect($requests)->toHaveCount(2);
});

it('sends a test email from the System page', function () {
    seedDemo();
    app()->setLocale('it');
    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']));
    Filament::setCurrentPanel('admin');

    Livewire::test(ManageSystem::class)
        ->callAction('testMail')
        ->assertNotified('Email inviata a admin@example.com. Se entro qualche minuto non arriva, controlla lo spam e le impostazioni MAIL_ in core/.env.');

    expect(sentMails())->toHaveCount(1)
        ->and(sentMails()[0]->getEnvelope()->getRecipients()[0]->getAddress())->toBe('admin@example.com');
});

it('writes the update emails in the admin language of each administrator, also from the cron job', function () {
    seedDemo();
    app()->setLocale('it-IT'); // like the cron job: the site language, which has no admin texts
    User::factory()->create(['email' => 'it@example.com', 'locale' => 'it']);
    User::factory()->create(['email' => 'en@example.com', 'locale' => 'en']);
    fakeGitHubWithPackage(UPDATES_FEATURE);

    autoUpdate(AutoUpdate::DOWNLOAD)->run(fromCron: true);

    $mails = collect(sentMails())->mapWithKeys(fn ($sent) => [
        $sent->getEnvelope()->getRecipients()[0]->getAddress() => $sent->getOriginalMessage(),
    ]);

    expect($mails['it@example.com']->getSubject())->toContain('versione '.UPDATES_FEATURE.' pronta da installare')
        ->and($mails['it@example.com']->getTextBody())->toContain('premi "Controlla e installa"')->not->toContain('admin.updates')
        ->and($mails['en@example.com']->getSubject())->toContain('ready to install')
        ->and($mails['en@example.com']->getTextBody())->toContain('press "Check and install"');
});
