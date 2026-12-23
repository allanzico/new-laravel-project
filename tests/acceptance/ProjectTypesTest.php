<?php
declare(strict_types=1);

require_once $skill.'/scripts/src/Project/ResolveProject.php';
require_once $skill.'/scripts/src/Project/GenerateProject.php';

foreach (['web','api','combined'] as $type) {
    test("$type review and generated files only include selected interfaces", function () use ($type,$skill) {
        scratch(function ($dir) use ($type,$skill) {
            $plan = ResolveProject::review(['name'=>'inventory','type'=>$type],$dir,'13.49.0');
            $stack = $plan['groups']['Stack'];
            $web = $type !== 'api';
            $api = $type !== 'web';
            check($stack['type']===$type && count($plan['groups'])===5, 'Invalid project type');
            check(isset($stack['frontend'])===$web && isset($stack['api'])===$api, 'Incorrect stack');
            $features = $plan['groups']['Features']['local'];
            check(str_contains($features,'Fortify')===$web && str_contains($features,'Sanctum')===$api,'Incorrect auth');
            check(str_contains($plan['groups']['Quality']['local'],'Playwright')===$web,'Incorrect browser tooling');
            scaffold($dir);
            GenerateProject::configure($dir,$plan,$skill.'/assets');
            foreach (['routes/api.php','scripts/test-api.php'] as $file) check(is_file("$dir/$file")===$api,$file);
            foreach (['resources/js/pages/admin.tsx','tests/browser/starter.spec.ts'] as $file) check(is_file("$dir/$file")===$web,$file);
            $compose=file_get_contents("$dir/compose.yaml");
            foreach (['worker:', 'scheduler:'] as $role) check(str_contains($compose,$role), $role);
            check(!str_contains($compose,'redis:'),'Unexpected Redis');
            check(is_file("$dir/app/Services/FileService.php"), 'Missing shared file service');
            $model = file_get_contents("$dir/app/Models/User.php");
            check(!str_contains($model, '@@'), 'Unresolved user model template');
            check(str_contains($model, 'TwoFactorAuthenticatable') === $web, 'Incorrect web traits');
            check(str_contains($model, 'HasApiTokens') === $api, 'Incorrect API traits');
            check(is_file("$dir/app/Console/Commands/CreateAdmin.php") === $web, 'Incorrect first admin flow');
            check(is_file("$dir/app/Console/Commands/CreateApiUser.php") === !$web, 'Incorrect API account flow');

            $env = parse_ini_file("$dir/.env", false, INI_SCANNER_RAW);
            check($env['SESSION_DRIVER'] === ($web ? 'database' : 'array'), 'Unexpected session persistence');
            check($env['QUEUE_CONNECTION'] === 'database' && $env['CACHE_STORE'] === 'database', 'Unexpected queue or cache');
            check($env['MAIL_HOST'] === 'mailpit' && $env['AWS_ENDPOINT'] === 'http://s3:9000', 'Expected local services');
            foreach (['R2_ENDPOINT', 'R2_BUCKET', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY'] as $setting) {
                check(($env[$setting] ?? null) === '', "Missing or prefilled $setting");
            }

            // Generation formats the model before sealing the final file identities.
            file_put_contents("$dir/app/Models/User.php", "\n", FILE_APPEND);
            GenerateProject::seal($dir);
            $record = json_decode(file_get_contents("$dir/boilerplate.json"), true, flags: JSON_THROW_ON_ERROR);
            check(!isset($record['managed']['.env']), 'Local credentials must remain unmanaged');
            check(isset($record['packages']['laravel/fortify']) === $web, 'Unexpected Fortify package record');
            check(isset($record['packages']['laravel/sanctum']) === $api, 'Unexpected Sanctum package record');
            foreach ($record['managed'] as $file => $digest) {
                check(hash_file('sha256', "$dir/$file") === $digest, "Stale file identity for $file");
            }
        });
    });
}

test('A changed interface cannot reuse an approval',function () {
    $target = sys_get_temp_dir().'/example-'.bin2hex(random_bytes(6));
    $review = fn($type)=>ResolveProject::review(['name'=>'inventory','type'=>$type],$target,'13.49.0');
    fails(fn()=>ResolveProject::approve($review('api'),$review('combined')['approval']), 'review');
    fails(fn()=>$review('invalid'),'type');
});
