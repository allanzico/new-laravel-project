<?php
declare(strict_types=1);

test('Review is read-only, five choices survive an edit, cancel creates nothing', function () use ($skill) {
    $dir = sys_get_temp_dir().'/inventory-'.bin2hex(random_bytes(6));
    mkdir($dir);
    try {
        $source = $skill.'/scripts/src/Project/ResolveProject.php';
        check(is_file($source), 'Missing review resolver');
        require_once $source;
        $first = ResolveProject::review(['name'=>'inventory'], $dir, '13.49.0');
        check($first['target'] === $dir, 'Unexpected destination');
        check(array_keys($first['groups']) === ['Stack','Features','Quality','Deploy','Operations'], 'Wrong groups');
        check($first['actions'] === ['Create & run', 'Customize', 'Cancel'], 'Missing action');
        check($first['groups']['Stack']['database'] === 'pgsql' && $first['groups']['Stack']['server'] === 'swoole', 'Default stack');
        $edit = ResolveProject::review(['name'=>'inventory','host'=>'shop.localhost'], $dir, '13.49.0');
        check($edit['groups']['Stack']['host'] === 'shop.localhost', 'Host override');
        check(array_slice($edit['groups'],1) === array_slice($first['groups'],1), 'Unrelated changes');
        check($first['approval'] !== $edit['approval'], 'Changed plan reused approval');
        check(scandir($dir) === ['.', '..'], 'Review wrote project files');
    } finally { rmdir($dir); }
});

test('Stable selection ignores prereleases, development builds and list order', function () {
    check(ResolveProject::stable(['v14.0.0-beta.1','13.9.9','v13.11.0','13.x-dev','13.10.0']) === '13.11.0','Wrong version');
    fails(fn()=>ResolveProject::stable(['14.x-dev','v14.0.0-RC1']), 'stable');
});

test('Reject unsafe targets, incompatible selections and stale approvals', function () {
    $dir = sys_get_temp_dir().'/new-'.bin2hex(random_bytes(5));
    $review = fn($input)=>ResolveProject::review($input, $dir, '13.49.0');
    fails(fn()=>$review(['name'=>'../outside']), 'name');
    fails(fn()=>$review(['host'=>'a.localhost;bad']), 'host');
    fails(fn()=>$review(['server'=>'nginx']), 'server');
    fails(fn()=>$review(['language'=>'python']), 'language');
    fails(fn()=>$review(['reverb'=>'yes']), 'reverb');
    fails(fn()=>$review(['database'=>'sqlite']), 'database');
    fails(fn()=>ResolveProject::review([], __DIR__, '13.49.0'), 'empty');
    $old = $review(['name'=>'inventory']);
    $new = ResolveProject::review(['name'=>'inventory'], $dir, '13.50.0');
    fails(fn()=>ResolveProject::approve($new, $old['approval']), 'review');
    check(!file_exists($dir),'Rejected request wrote to workspace');
});

test('Review can target a new subdirectory inside a non-empty parent workspace without creating it', function () use ($skill) {
    $parent = sys_get_temp_dir().'/parent-'.bin2hex(random_bytes(5));
    mkdir($parent);
    mkdir($parent.'/existing-project');
    $target = $parent.'/movie-script-generator';
    try {
        $launch = $skill.'/scripts/launch';
        $cmd = escapeshellarg($launch).' review '.escapeshellarg($target).' '.escapeshellarg('{"name":"movie-script-generator","draft_mode":"never"}').' 2>&1';
        exec($cmd, $out, $code);
        check($code === 0, 'Subdirectory review failed: '.implode("\n", $out));
        $plan = json_decode(implode("\n", $out), true, flags: JSON_THROW_ON_ERROR);
        check($plan['target'] === realpath($parent).'/movie-script-generator', 'Unexpected subdirectory target');
        check($plan['groups']['Stack']['name'] === 'movie-script-generator', 'Unexpected slug');
        check(!file_exists($target), 'Review created subdirectory prematurely');
    } finally {
        rmdir($parent.'/existing-project');
        rmdir($parent);
    }
});
