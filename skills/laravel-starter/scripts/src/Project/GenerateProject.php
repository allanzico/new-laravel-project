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
        $lock = json_decode(file_get_contents("$dir/composer.lock"), true, flags:JSON_THROW_ON_ERROR);
        $packages = array_column(array_merge($lock['packages'],$lock['packages-dev'] ?? []), 'version', 'name');
        $stack = $plan['groups']['Stack'];
        $web = $stack['type'] !== 'api';
        $api = $stack['type'] !== 'web';
        $required = ['laravel/framework', 'laravel/octane', 'league/flysystem-aws-s3-v3'];
        $required = array_merge($required,['pestphp/pest','larastan/larastan'], $web ? ['laravel/fortify','inertiajs/inertia-laravel'] : [],
            $api ? ['laravel/sanctum','dedoc/scramble'] : []);
        if (array_diff($required, array_keys($packages)) || ltrim($packages['laravel/framework'],'v') !== $plan['laravel']) {
            throw new RuntimeException('Composer lock does not match the reviewed release or required packages.');
        }
        if (file_exists("$dir/boilerplate.json")) throw new RuntimeException('Project already configured.');

        $id = 'ls'.bin2hex(random_bytes(6));
        $values = [
            'APP_NAME'=>ucfirst($stack['name']), 'APP_ENV'=>'local', 'APP_KEY'=>'', 'APP_DEBUG'=>'true',
            'APP_URL'=>'https://'.$stack['host'], 'STARTER_HOST'=>$stack['host'], 'COMPOSE_PROJECT_NAME'=>$id,
            'OCTANE_SERVER'=>'swoole', 'OCTANE_HTTPS'=>'true', 'LOG_CHANNEL'=>'stderr',
            'DB_CONNECTION'=>'pgsql','DB_HOST'=>'postgres','DB_PORT'=>'5432',
            'DB_DATABASE'=>$id,'DB_USERNAME'=>$id,'DB_PASSWORD'=>'',
            'SESSION_DRIVER'=>$web ? 'database' : 'array','SESSION_COOKIE'=>$id.'_session','SESSION_SECURE_COOKIE'=>'true',
            'CACHE_STORE'=>'database','QUEUE_CONNECTION'=>'database',
            'MAIL_MAILER'=>'smtp','MAIL_HOST'=>'mailpit','MAIL_PORT'=>'1025','MAIL_FROM_ADDRESS'=>'hello@example.test',
            'FILESYSTEM_DISK'=>'s3','AWS_ACCESS_KEY_ID'=>'','AWS_SECRET_ACCESS_KEY'=>'',
            'AWS_DEFAULT_REGION'=>'us-east-1','AWS_BUCKET'=>$id,'AWS_ENDPOINT'=>'http://s3:9000',
            'AWS_USE_PATH_STYLE_ENDPOINT'=>'true',
            'R2_ENDPOINT'=>'','R2_ACCESS_KEY_ID'=>'','R2_SECRET_ACCESS_KEY'=>'','R2_BUCKET'=>'',
            'AUDIT_RETENTION_DAYS'=>'180','VITE_APP_NAME'=>ucfirst($stack['name']),
        ];
        $managed = [];
        $layers = ['common','php', $web ? 'web' : 'api-only'];
        if ($api) $layers[] = 'api';
        foreach ($layers as $name) {
            $base = "$assets/templates/$name";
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
                }
                self::write($output, $text);
                $managed[$rel] = hash_file('sha256', $output);
            }
        }
        self::write("$dir/.env.example",self::env($values));
        $managed['.env.example'] = hash_file('sha256',"$dir/.env.example");
        $values['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
        $values['DB_PASSWORD'] = bin2hex(random_bytes(24));
        $values['AWS_ACCESS_KEY_ID'] = bin2hex(random_bytes(10));
        $values['AWS_SECRET_ACCESS_KEY'] = bin2hex(random_bytes(24));
        self::write("$dir/.env",self::env($values));
        if (!chmod("$dir/.env",0600)) throw new RuntimeException('Cannot protect local environment file.');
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
