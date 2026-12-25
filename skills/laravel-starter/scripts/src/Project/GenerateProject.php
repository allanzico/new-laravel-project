<?php
declare(strict_types=1);

final class GenerateProject
{
    // These edits apply only to a newly installed, unpublished Laravel skeleton.
    public static function prepareSkeleton(string $dir, bool $web, bool $api): void
    {
        $drop = ['.github/workflows','tests/Feature/ExampleTest.php','database/seeders/DatabaseSeeder.php'];
        if ($web) {
            file_put_contents("$dir/.gitignore", "\n/test-results/\n/playwright-report/\n", FILE_APPEND);
            $drop = array_merge($drop,['resources/js/pages/auth/register.tsx','resources/js/pages/welcome.tsx',
                'tests/Feature/Auth/RegistrationTest.php']);
            self::edit("$dir/config/fortify.php", 'Features::registration(),', '');
            self::edit("$dir/resources/js/app.tsx", "name === 'welcome'", "name === 'auth/login'");
            self::edit("$dir/resources/views/app.blade.php", '@fonts', '');
            self::edit("$dir/resources/views/app.blade.php", '<head>', '<head><meta name="referrer" content="no-referrer">');
            self::edit("$dir/bootstrap/providers.php",'FortifyServiceProvider::class,',
                'FortifyServiceProvider::class, \App\Providers\AccountServiceProvider::class,');
            self::edit("$dir/bootstrap/app.php",'HandleAppearance::class,',
                '\App\Http\Middleware\AccountSecurity::class, HandleAppearance::class,');
            foreach (['ProfileController','SecurityController'] as $controller) {
                $path = "$dir/app/Http/Controllers/Settings/$controller.php";
                $body = str_replace(['$request->user()->','$request->user();', '$request->user()'."\n",'$passkey->created_at->'],
                    ['\App\Services\Principal::from($request)->','\App\Services\Principal::from($request);',
                     '\App\Services\Principal::from($request)'."\n",'$passkey->created_at?->'],file_get_contents($path));
                self::write($path,$body);
            }
            self::edit("$dir/app/Http/Requests/Settings/ProfileUpdateRequest.php",'$this->user()->id',
                '\App\Services\Principal::from($this)->id');
        } else {
            $drop = array_merge($drop,['resources/js','resources/css','resources/views/welcome.blade.php',
                'package.json','vite.config.js','vite.config.ts','package-lock.json','pnpm-lock.yaml']);
        }
        foreach ($drop as $path) {
            $file = "$dir/$path";
            if (is_dir($file)) {
                $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($file, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($files as $item) {
                    if ($item->isDir()) rmdir($item->getPathname());
                    else unlink($item->getPathname());
                }
                rmdir($file);
            } elseif (is_file($file)) unlink($file);
        }
        if ($api) {
            self::edit("$dir/bootstrap/app.php", '->withRouting(', "->withRouting(\n        api: __DIR__.'/../routes/api.php',");
            if ($web) {
                self::pointNavDocsToApi($dir);
            }
        }
    }

    /** Point stock React starter-kit Documentation nav links to Scramble /docs/api when API is enabled. */
    public static function pointNavDocsToApi(string $dir): void
    {
        foreach (['resources/js/components/app-header.tsx', 'resources/js/components/app-sidebar.tsx'] as $rel) {
            $path = "$dir/$rel";
            if (!is_file($path)) {
                continue;
            }
            $updated = self::replaceDocsNavLink((string) file_get_contents($path));
            if ($updated !== null) {
                self::write($path, $updated);
            }
        }
    }

    public static function replaceDocsNavLink(string $content): ?string
    {
        if (!str_contains($content, 'https://laravel.com/docs/starter-kits#react')) {
            return null;
        }
        $updated = preg_replace(
            "/title:\s*'Documentation',\s*\n(\s*)href:\s*'https:\/\/laravel\.com\/docs\/starter-kits#react',/",
            "title: 'API Docs',\n$1href: '/docs/api',",
            $content,
            1
        );
        return is_string($updated) && $updated !== $content ? $updated : null;
    }

    private static function edit(string $path, string $match, string $replacement): void
    {
        $updated = str_replace($match, $replacement, file_get_contents($path), $count);
        if ($count !== 1) throw new RuntimeException("Unexpected Laravel skeleton in $path.");
        self::write($path,$updated);
    }

    public static function seal(string $dir): void
    {
        $record = json_decode(file_get_contents("$dir/boilerplate.json"),true,flags:JSON_THROW_ON_ERROR);
        $baseline = [];
        foreach (array_keys($record['managed']) as $path) {
            $record['managed'][$path] = hash_file('sha256', "$dir/$path");
            $baseline[$path] = (string) file_get_contents("$dir/$path");
        }
        if (is_file("$dir/bootstrap/app.php")) {
            $baseline['bootstrap/app.php'] = (string) file_get_contents("$dir/bootstrap/app.php");
        }
        self::write("$dir/boilerplate.json",json_encode($record, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
        self::writeBaseline($dir, (string) ($record['template'] ?? ResolveProject::VERSION), $baseline);
    }

    private static function writeBaseline(string $dir, string $template, array $files): void
    {
        $baselineDir = "$dir/.starter";
        if (!is_dir($baselineDir) && !mkdir($baselineDir, 0755, true)) {
            throw new RuntimeException("Cannot create $baselineDir.");
        }
        $payload = ['schema'=>1, 'template'=>$template, 'files'=>$files];
        self::write("$baselineDir/baseline.json", json_encode($payload, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
    }

    public static function configure(string $dir, array $plan, string $assets): void
    {
        if (file_exists("$dir/boilerplate.json")) throw new RuntimeException('Project already configured.');
        $stack = $plan['groups']['Stack'];
        $language = (string) ($stack['language'] ?? 'php');
        if ($language !== 'php') {
            self::configureNative($dir, $plan, $assets, $language);
            return;
        }

        $lock = json_decode(file_get_contents("$dir/composer.lock"), true, flags:JSON_THROW_ON_ERROR);
        $packages = array_column(array_merge($lock['packages'],$lock['packages-dev'] ?? []), 'version', 'name');
        $web = $stack['type'] !== 'api';
        $api = $stack['type'] !== 'web';
        $server = (string) ($stack['server'] ?? 'swoole');
        $database = (string) ($stack['database'] ?? 'pgsql');
        $reverb = ($stack['reverb'] ?? 'off') === 'reverb';
        $redis = !empty($stack['redis']);
        $queue = (string) ($stack['queue'] ?? 'database');

        $required = ['laravel/framework', 'laravel/octane', 'league/flysystem-aws-s3-v3'];
        $required = array_merge(
            $required,
            ['pestphp/pest','larastan/larastan'],
            $web ? ['laravel/fortify','inertiajs/inertia-laravel'] : [],
            $api ? ['laravel/sanctum','dedoc/scramble'] : [],
            $reverb ? ['laravel/reverb'] : [],
            $database === 'mongodb' ? ['mongodb/laravel-mongodb'] : [],
            $queue === 'horizon' ? ['laravel/horizon'] : []
        );
        if (array_diff($required, array_keys($packages)) || ltrim($packages['laravel/framework'],'v') !== $plan['laravel']) {
            throw new RuntimeException('Composer lock does not match the reviewed release or required packages.');
        }

        $id = 'ls'.bin2hex(random_bytes(6));
        $values = [
            'APP_NAME'=>ucfirst($stack['name']), 'APP_ENV'=>'local', 'APP_KEY'=>'', 'APP_DEBUG'=>'true',
            'APP_URL'=>'https://'.$stack['host'], 'STARTER_HOST'=>$stack['host'], 'COMPOSE_PROJECT_NAME'=>$id,
            'OCTANE_SERVER'=>$server, 'OCTANE_HTTPS'=>$server === 'frankenphp' ? 'false' : 'true', 'LOG_CHANNEL'=>'stderr',
            'DB_CONNECTION'=>$database, 'DB_HOST'=>$database === 'pgsql' ? 'postgres' : $database,
            'DB_PORT'=>match ($database) { 'mysql' => '3306', 'mongodb' => '27017', default => '5432' },
            'DB_DATABASE'=>$id, 'DB_USERNAME'=>$id, 'DB_PASSWORD'=>'',
            'SESSION_DRIVER'=>$redis ? 'redis' : ($web ? ($database === 'mongodb' ? 'file' : 'database') : 'array'),
            'SESSION_COOKIE'=>$id.'_session', 'SESSION_SECURE_COOKIE'=>'true',
            'CACHE_STORE'=>$redis ? 'redis' : ($database === 'mongodb' ? 'file' : 'database'),
            'QUEUE_CONNECTION'=>$queue === 'horizon' || $queue === 'redis' ? 'redis' : ($database === 'mongodb' ? 'sync' : ($queue === 'none' ? 'sync' : 'database')),
            'MAIL_MAILER'=>'smtp','MAIL_HOST'=>'mailpit','MAIL_PORT'=>'1025','MAIL_FROM_ADDRESS'=>'hello@example.test',
            'FILESYSTEM_DISK'=>'s3','AWS_ACCESS_KEY_ID'=>'','AWS_SECRET_ACCESS_KEY'=>'',
            'AWS_DEFAULT_REGION'=>'us-east-1','AWS_BUCKET'=>$id,'AWS_ENDPOINT'=>'http://s3:9000',
            'AWS_USE_PATH_STYLE_ENDPOINT'=>'true',
            'R2_ENDPOINT'=>'','R2_ACCESS_KEY_ID'=>'','R2_SECRET_ACCESS_KEY'=>'','R2_BUCKET'=>'',
            'AUDIT_RETENTION_DAYS'=>'180','VITE_APP_NAME'=>ucfirst($stack['name']),
        ];
        if ($server === 'frankenphp') {
            $values['SERVER_NAME'] = '":8000"';
            $values['CADDY_ADMIN'] = 'off';
            $values['FRANKENPHP_CONFIG'] = '"worker ./public/index.php"';
        }
        if ($database === 'mongodb') {
            $values['MONGODB_URI'] = 'mongodb://mongodb:27017';
        }
        if ($redis) {
            $values['REDIS_HOST'] = 'redis';
            $values['REDIS_PORT'] = '6379';
            $values['REDIS_CLIENT'] = 'predis';
        }
        if ($reverb) {
            $values['BROADCAST_CONNECTION'] = 'reverb';
            $values['REVERB_APP_ID'] = '';
            $values['REVERB_APP_KEY'] = '';
            $values['REVERB_APP_SECRET'] = '';
            $values['REVERB_HOST'] = 'reverb';
            $values['REVERB_PORT'] = '8080';
            $values['REVERB_SCHEME'] = 'http';
            $values['REVERB_SERVER_HOST'] = '0.0.0.0';
            $values['REVERB_SERVER_PORT'] = '8080';
            $values['VITE_REVERB_APP_KEY'] = '"${REVERB_APP_KEY}"';
            $values['VITE_REVERB_HOST'] = '"${STARTER_HOST}"';
            $values['VITE_REVERB_PORT'] = '443';
            $values['VITE_REVERB_SCHEME'] = 'https';
        }

        $managed = [];
        $layers = ['common','php', $web ? 'web' : 'api-only'];
        if ($api) $layers[] = 'api';
        if ($reverb) $layers[] = 'reverb';
        foreach ($layers as $name) {
            $base = "$assets/templates/$name";
            if (!is_dir($base)) {
                continue;
            }
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $item) {
                $rel = substr($item->getPathname(), strlen($base)+1);
                if (str_ends_with($rel,'.stub')) $rel = substr($rel,0,-5);
                $output = "$dir/$rel";
                if (!is_dir(dirname($output)) && !mkdir(dirname($output),0755,true)) {
                    throw new RuntimeException("Cannot create directory for $rel.");
                }
                $text = file_get_contents($item->getPathname());
                if ($rel === '.github/dependabot.yml') {
                    $npm = $web
                        ? "  - package-ecosystem: npm\n    directory: /\n    schedule:\n      interval: weekly\n    groups:\n      minor-and-patch:\n        update-types: [\"minor\", \"patch\"]\n"
                        : '';
                    $text = str_replace('@@NPM_ECOSYSTEM@@', $npm, $text);
                }
                if ($rel === 'app/Models/User.php') {
                    $text = strtr($text, [
                        '@@IMPORTS@@'=>($web ? 'use Illuminate\Contracts\Auth\MustVerifyEmail;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;' : '')."\n".($api ? 'use Laravel\Sanctum\HasApiTokens;' : ''),
                        '@@WEB_INTERFACES@@'=>$web ? ' implements MustVerifyEmail, PasskeyUser' : '',
                        '@@WEB_TRAITS@@'=>$web ? 'use PasskeyAuthenticatable, TwoFactorAuthenticatable;' : '',
                        '@@API_TRAITS@@'=>$api ? 'use HasApiTokens;' : '',
                    ]);
                    if ($database === 'mongodb') {
                        $text = str_replace(
                            'use Illuminate\Foundation\Auth\User as Authenticatable;',
                            'use MongoDB\Laravel\Auth\User as Authenticatable;',
                            $text
                        );
                    }
                }
                self::write($output, $text);
                $managed[$rel] = hash_file('sha256', $output);
            }
        }

        // Apply non-default PHP runtime, database, Redis, and Reverb adaptations.
        if ($server !== 'swoole' || $database !== 'pgsql') {
            self::adaptPhpDockerfile($dir, $server, $database);
            $managed['docker/Dockerfile'] = hash_file('sha256', "$dir/docker/Dockerfile");
        }
        if ($server === 'frankenphp') {
            self::adaptFrankenPhpServe($dir);
            $managed['scripts/serve'] = hash_file('sha256', "$dir/scripts/serve");
        }
        if ($database === 'mongodb') {
            self::adaptMongoDbApp($dir, $api);
            foreach (['app/Models/User.php', 'app/Models/StoredFile.php', 'app/Models/DatabaseNotification.php', 'app/Models/PersonalAccessToken.php', 'app/Providers/AppServiceProvider.php', 'database/migrations/2026_01_01_000001_create_starter_tables.php', 'phpunit.xml', 'tests/Pest.php'] as $mRel) {
                if (is_file("$dir/$mRel")) {
                    $managed[$mRel] = hash_file('sha256', "$dir/$mRel");
                }
            }
        }
        if ($database !== 'pgsql' || $reverb || $redis || $queue === 'horizon') {
            self::adaptComposeYaml($dir, $database, $reverb, $redis, $queue);
            $managed['compose.yaml'] = hash_file('sha256', "$dir/compose.yaml");
        }
        if ($reverb && is_file("$dir/bootstrap/app.php")) {
            $boot = (string) file_get_contents("$dir/bootstrap/app.php");
            if (!str_contains($boot, 'routes/channels.php') && str_contains($boot, '->withRouting(')) {
                $boot = str_replace('->withRouting(', "->withRouting(\n        channels: __DIR__.'/../routes/channels.php',", $boot);
                self::write("$dir/bootstrap/app.php", $boot);
            }
        }

        self::write("$dir/.env.example", self::env($values));
        $managed['.env.example'] = hash_file('sha256', "$dir/.env.example");
        $values['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
        $values['DB_PASSWORD'] = bin2hex(random_bytes(24));
        $values['AWS_ACCESS_KEY_ID'] = bin2hex(random_bytes(10));
        $values['AWS_SECRET_ACCESS_KEY'] = bin2hex(random_bytes(24));
        if ($reverb) {
            $values['REVERB_APP_ID'] = (string) random_int(100000, 999999);
            $values['REVERB_APP_KEY'] = bin2hex(random_bytes(16));
            $values['REVERB_APP_SECRET'] = bin2hex(random_bytes(24));
        }
        self::write("$dir/.env", self::env($values));
        if (!chmod("$dir/.env", 0600)) throw new RuntimeException('Cannot protect local environment file.');
        ksort($managed);

        $record = [
            'schema'=>1, 'template'=>$plan['template'],
            'framework'=>['language'=>$stack['language'], 'release'=>$plan['laravel']],
            'packages'=>array_intersect_key($packages,array_flip($required)),
            'groups'=>$plan['groups'], 'managed'=>$managed,
        ];
        if (isset($plan['preset']['name']) && is_string($plan['preset']['name'])) {
            $record['preset'] = $plan['preset']['name'];
        }
        self::write("$dir/boilerplate.json",json_encode($record, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
        $baseline = [];
        foreach (array_keys($managed) as $rel) {
            $baseline[$rel] = (string) file_get_contents("$dir/$rel");
        }
        if (is_file("$dir/bootstrap/app.php")) {
            $baseline['bootstrap/app.php'] = (string) file_get_contents("$dir/bootstrap/app.php");
        }
        self::writeBaseline($dir, (string) $plan['template'], $baseline);
    }

    private static function configureNative(string $dir, array $plan, string $assets, string $language): void
    {
        $marker = $language === 'go' ? "$dir/go.mod" : "$dir/Cargo.toml";
        if (!is_file($marker)) {
            throw new RuntimeException("Missing $language manifest in generated project.");
        }
        $stack = $plan['groups']['Stack'];
        $database = (string) ($stack['database'] ?? 'pgsql');
        $id = 'ls'.bin2hex(random_bytes(6));
        $dbPass = bin2hex(random_bytes(24));
        $values = [
            'APP_NAME'=>ucfirst($stack['name']), 'APP_ENV'=>'local', 'APP_KEY'=>'', 'APP_DEBUG'=>'true',
            'APP_URL'=>'https://'.$stack['host'], 'STARTER_HOST'=>$stack['host'], 'COMPOSE_PROJECT_NAME'=>$id,
            'SERVER_HOST'=>'0.0.0.0', 'SERVER_PORT'=>'8000', 'LOG_CHANNEL'=>'stderr',
            'DB_CONNECTION'=>'',
            'DB_HOST'=>$database === 'pgsql' ? 'postgres' : 'mysql',
            'DB_PORT'=>$database === 'pgsql' ? '5432' : '3306',
            'DB_DATABASE'=>$id, 'DB_USERNAME'=>$id, 'DB_PASSWORD'=>'',
            'DATABASE_URL'=>'',
            'SESSION_DRIVER'=>'database', 'CACHE_STORE'=>'database', 'QUEUE_CONNECTION'=>'database',
            'MAIL_MAILER'=>'log','MAIL_FROM_ADDRESS'=>'hello@example.test',
            'FILESYSTEM_DISK'=>'s3','AWS_ACCESS_KEY_ID'=>'','AWS_SECRET_ACCESS_KEY'=>'',
            'AWS_DEFAULT_REGION'=>'us-east-1','AWS_BUCKET'=>$id,'AWS_ENDPOINT'=>'http://s3:9000',
            'AWS_USE_PATH_STYLE_ENDPOINT'=>'true',
            'R2_ENDPOINT'=>'','R2_ACCESS_KEY_ID'=>'','R2_SECRET_ACCESS_KEY'=>'','R2_BUCKET'=>'',
            'VITE_APP_NAME'=>ucfirst($stack['name']),
        ];

        $managed = [];
        foreach (['common', $language] as $layer) {
            $base = "$assets/templates/$layer";
            if (!is_dir($base)) {
                continue;
            }
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $item) {
                $rel = substr($item->getPathname(), strlen($base)+1);
                if (str_ends_with($rel, '.stub')) $rel = substr($rel, 0, -5);
                $output = "$dir/$rel";
                if (!is_dir(dirname($output)) && !mkdir(dirname($output), 0755, true)) {
                    throw new RuntimeException("Cannot create directory for $rel.");
                }
                $text = file_get_contents($item->getPathname());
                if ($rel === '.github/dependabot.yml') {
                    $text = str_replace('@@NPM_ECOSYSTEM@@', '', $text);
                }
                self::write($output, $text);
                $managed[$rel] = hash_file('sha256', $output);
            }
        }
        if ($database === 'mysql') {
            self::adaptComposeYaml($dir, 'mysql', false, false, 'database');
            $managed['compose.yaml'] = hash_file('sha256', "$dir/compose.yaml");
        }

        self::write("$dir/.env.example", self::env($values));
        $managed['.env.example'] = hash_file('sha256', "$dir/.env.example");
        $values['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
        $values['DB_PASSWORD'] = $dbPass;
        $values['DATABASE_URL'] = $database === 'pgsql'
            ? "postgres://$id:$dbPass@postgres:5432/$id?sslmode=disable"
            : "mysql://$id:$dbPass@mysql:3306/$id";
        $values['AWS_ACCESS_KEY_ID'] = bin2hex(random_bytes(10));
        $values['AWS_SECRET_ACCESS_KEY'] = bin2hex(random_bytes(24));
        self::write("$dir/.env", self::env($values));
        if (!chmod("$dir/.env", 0600)) throw new RuntimeException('Cannot protect local environment file.');
        ksort($managed);

        $record = [
            'schema'=>1, 'template'=>$plan['template'],
            'framework'=>['language'=>$language, 'release'=>$plan['laravel']],
            'packages'=>[],
            'groups'=>$plan['groups'], 'managed'=>$managed,
        ];
        self::write("$dir/boilerplate.json", json_encode($record, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
        $baseline = [];
        foreach (array_keys($managed) as $rel) {
            $baseline[$rel] = (string) file_get_contents("$dir/$rel");
        }
        self::writeBaseline($dir, (string) $plan['template'], $baseline);
    }

    private static function adaptPhpDockerfile(string $dir, string $server, string $database): void
    {
        $dbExt = match ($database) {
            'mysql' => 'pdo_mysql',
            'mongodb' => 'mongodb',
            default => 'pdo_pgsql',
        };
        if ($server === 'frankenphp') {
            $content = <<<DOCKER
FROM dunglas/frankenphp:1-php8.4-bookworm AS runtime
RUN install-php-extensions $dbExt pcntl zip
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN printf 'upload_max_filesize=10M\\npost_max_size=12M\\n' > /usr/local/etc/php/conf.d/uploads.ini
WORKDIR /app

DOCKER;
            self::write("$dir/docker/Dockerfile", $content);
            return;
        }
        $df = (string) file_get_contents("$dir/docker/Dockerfile");
        $df = str_replace('pdo_pgsql pcntl zip swoole', "$dbExt pcntl zip swoole", $df);
        self::write("$dir/docker/Dockerfile", $df);
    }

    private static function adaptFrankenPhpServe(string $dir): void
    {
        $serve = (string) file_get_contents("$dir/scripts/serve");
        $serve = str_replace(
            '--server=swoole --host=0.0.0.0 --port=8000',
            '--server=frankenphp --host=0.0.0.0 --port=8000 --admin-port=2019',
            $serve
        );
        self::write("$dir/scripts/serve", $serve);
    }

    private static function adaptMongoDbApp(string $dir, bool $api = false): void
    {
        $dbCfgPath = "$dir/config/database.php";
        if (is_file($dbCfgPath)) {
            $dbCfg = (string) file_get_contents($dbCfgPath);
            if (!str_contains($dbCfg, "'mongodb' =>")) {
                $dbCfg = str_replace(
                    "'connections' => [\n",
                    "'connections' => [\n\n        'mongodb' => [\n            'driver' => 'mongodb',\n            'dsn' => env('MONGODB_URI', 'mongodb://mongodb:27017'),\n            'database' => env('DB_DATABASE', 'laravel'),\n        ],\n",
                    $dbCfg
                );
                self::write($dbCfgPath, $dbCfg);
            }
        }
        $notifModel = <<<'PHP'
<?php

namespace App\Models;

use Illuminate\Notifications\DatabaseNotification as BaseDatabaseNotification;
use MongoDB\Laravel\Eloquent\DocumentModel;

class DatabaseNotification extends BaseDatabaseNotification
{
    use DocumentModel;

    protected $connection = 'mongodb';
}

PHP;
        self::write("$dir/app/Models/DatabaseNotification.php", $notifModel);
        $userPath = "$dir/app/Models/User.php";
        if (is_file($userPath)) {
            $user = (string) file_get_contents($userPath);
            if (!str_contains($user, 'function notifications()')) {
                $user = str_replace(
                    "    /** @return array<string,string> */\n",
                    "    /** @return \\Illuminate\\Database\\Eloquent\\Relations\\MorphMany<DatabaseNotification, \$this> */\n    public function notifications(): \\Illuminate\\Database\\Eloquent\\Relations\\MorphMany\n    {\n        return \$this->morphMany(DatabaseNotification::class, 'notifiable')->latest();\n    }\n\n    /** @return array<string,string> */\n",
                    $user
                );
                self::write($userPath, $user);
            }
        }
        if ($api) {
            $tokenModel = <<<'PHP'
<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;
use MongoDB\Laravel\Eloquent\DocumentModel;

class PersonalAccessToken extends SanctumPersonalAccessToken
{
    use DocumentModel;

    protected $connection = 'mongodb';

    protected $primaryKey = '_id';

    protected $keyType = 'string';

    public $incrementing = true;
}

PHP;
            self::write("$dir/app/Models/PersonalAccessToken.php", $tokenModel);
            $providerPath = "$dir/app/Providers/AppServiceProvider.php";
            if (is_file($providerPath)) {
                $provider = (string) file_get_contents($providerPath);
                if (!str_contains($provider, 'PersonalAccessToken::class')) {
                    $provider = str_replace(
                        "use App\\Models\\User;\n",
                        "use App\\Models\\PersonalAccessToken;\nuse App\\Models\\User;\n",
                        $provider
                    );
                    $provider = str_replace(
                        "use Illuminate\\Support\\ServiceProvider;\n",
                        "use Illuminate\\Support\\ServiceProvider;\nuse Laravel\\Sanctum\\Sanctum;\n",
                        $provider
                    );
                    $provider = str_replace(
                        "    public function boot(): void\n    {\n",
                        "    public function boot(): void\n    {\n        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);\n",
                        $provider
                    );
                    self::write($providerPath, $provider);
                }
            }
        }
        $storedPath = "$dir/app/Models/StoredFile.php";
        if (is_file($storedPath)) {
            $stored = str_replace(
                'use Illuminate\Database\Eloquent\Model;',
                'use MongoDB\Laravel\Eloquent\Model;',
                (string) file_get_contents($storedPath)
            );
            self::write($storedPath, $stored);
        }
        $migPath = "$dir/database/migrations/2026_01_01_000001_create_starter_tables.php";
        if (is_file($migPath)) {
            $mig = str_replace(
                "\$table->foreignId('user_id')->constrained()->restrictOnDelete();",
                "\$table->string('user_id')->index();",
                (string) file_get_contents($migPath)
            );
            self::write($migPath, $mig);
        }
        $phpunitPath = "$dir/phpunit.xml";
        if (is_file($phpunitPath)) {
            $phpunit = str_replace(
                ['<env name="DB_CONNECTION" value="sqlite"/>', '<env name="DB_DATABASE" value=":memory:"/>'],
                ['<env name="DB_CONNECTION" value="mongodb"/>', '<env name="DB_DATABASE" value="starter_test"/>'],
                (string) file_get_contents($phpunitPath)
            );
            self::write($phpunitPath, $phpunit);
        }
        $pestPath = "$dir/tests/Pest.php";
        if (is_file($pestPath)) {
            $pest = str_replace(
                'Illuminate\Foundation\Testing\RefreshDatabase',
                'Illuminate\Foundation\Testing\DatabaseMigrations',
                str_replace('RefreshDatabase::class', 'DatabaseMigrations::class', (string) file_get_contents($pestPath))
            );
            self::write($pestPath, $pest);
        }
    }

    public static function adaptComposeYaml(string $dir, string $database, bool $reverb, bool $redis, string $queue): void
    {
        $compose = (string) file_get_contents("$dir/compose.yaml");
        if ($database === 'mysql') {
            $compose = preg_replace(
                "/^  postgres:.*?(?=\n  mailpit:)/ms",
                "  mysql:\n    image: mysql:8.4\n    environment:\n      MYSQL_DATABASE: \"\${DB_DATABASE:?}\"\n      MYSQL_USER: \"\${DB_USERNAME:?}\"\n      MYSQL_PASSWORD: \"\${DB_PASSWORD:?}\"\n      MYSQL_ROOT_PASSWORD: \"\${DB_PASSWORD:?}\"\n    volumes:\n      - db:/var/lib/mysql\n    networks: [private]\n    healthcheck:\n      test: [\"CMD-SHELL\", \"MYSQL_PWD=\$\$MYSQL_PASSWORD mysqladmin ping -h 127.0.0.1 -u\$\$MYSQL_USER --silent\"]\n      interval: 3s\n      timeout: 5s\n      start_period: 90s\n      retries: 50\n",
                $compose,
                1,
                $count
            );
            if (!is_string($compose) || $count !== 1) {
                throw new RuntimeException('Failed to configure mysql service in compose.yaml.');
            }
            $compose = str_replace("      postgres:\n        condition: service_healthy", "      mysql:\n        condition: service_healthy", $compose);
        } elseif ($database === 'mongodb') {
            $compose = preg_replace(
                "/^  postgres:.*?(?=\n  mailpit:)/ms",
                "  mongodb:\n    image: mongo:8.0\n    volumes:\n      - db:/data/db\n    networks: [private]\n    healthcheck:\n      test: [\"CMD\", \"mongosh\", \"--quiet\", \"--eval\", \"db.adminCommand('ping').ok\"]\n      interval: 3s\n      timeout: 5s\n      start_period: 45s\n      retries: 45\n",
                $compose,
                1,
                $count
            );
            if (!is_string($compose) || $count !== 1) {
                throw new RuntimeException('Failed to configure mongodb service in compose.yaml.');
            }
            $compose = str_replace("      postgres:\n        condition: service_healthy", "      mongodb:\n        condition: service_healthy", $compose);
        }
        $extra = '';
        if ($redis && !str_contains($compose, "\n  redis:")) {
            $extra .= "\n  redis:\n    image: redis:7.4-alpine\n    networks: [private]\n";
        }
        if ($queue === 'horizon' && !str_contains($compose, "\n  horizon:")) {
            $extra .= "\n  horizon:\n    <<: *background\n    command: [\"php\", \"artisan\", \"horizon\"]\n    stop_grace_period: 70s\n";
        }
        if ($reverb && !str_contains($compose, "\n  reverb:")) {
            $extra .= "\n  reverb:\n    <<: *background\n    networks:\n      private: {}\n      edge:\n        aliases: [\"\${COMPOSE_PROJECT_NAME:?}-reverb\"]\n    command: [\"php\", \"artisan\", \"reverb:start\", \"--host=0.0.0.0\", \"--port=8080\"]\n";
        }
        if ($extra !== '') {
            $compose = str_replace("\nvolumes:\n", $extra."\nvolumes:\n", $compose);
        }
        self::write("$dir/compose.yaml", $compose);
    }

    private static function env(array $values): string
    {
        $text = '';
        foreach ($values as $key=>$value) $text .= "$key=$value\n";
        return $text;
    }

    private static function write(string $path, string $data): void
    {
        if (file_put_contents($path, $data) !== strlen($data)) throw new RuntimeException("Cannot write $path.");
    }
}
