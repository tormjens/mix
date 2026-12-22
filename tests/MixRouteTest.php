<?php

use TorMorten\Mix\Mix;
use TorMorten\MixTests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config([
        'mix.run_in_tests' => true,
        'mix.driver.local.directory' => 'assets',
        'mix.home' => __DIR__,
        'mix.vendor_dir' => 'vendor',
    ]);
});

it('serves a file listed in the package manifest', function () {
    $this->get('/mix/foo/baz/js/app.js?id=0123456789abcdef')
        ->assertOk()
        ->assertHeader('Content-type', 'text/javascript; charset=utf-8')
        ->assertSee("console.log('app');", false);
});

it('serves the url generated for a manifest asset', function () {
    $url = (string) resolve(Mix::class)->handle('js/app.js', 'foo/baz');

    expect($url)->toBe('http://localhost/mix/foo/baz/js/app.js?id=0123456789abcdef');

    $this->get($url)->assertOk()->assertSee("console.log('app');", false);
});

it('serves a stylesheet listed in the package manifest', function () {
    $this->get('/mix/foo/baz/css/app.css?id=fedcba9876543210')
        ->assertOk()
        ->assertHeader('Content-type', 'text/css; charset=utf-8');
});

it('serves files in nested directories that are not in the manifest', function () {
    $this->get('/mix/foo/baz/js/chunks/chunk-1.js')
        ->assertOk()
        ->assertSee("console.log('chunk');", false);
});

it('serves fonts referenced relatively from a stylesheet', function () {
    $this->get('/mix/foo/baz/fonts/icons.woff2?v=1')
        ->assertOk()
        ->assertSee('woff2', false);
});

it('serves files from a package without a manifest', function () {
    $this->get('/mix/foo/bar/css/app.css')
        ->assertOk()
        ->assertSee('/* Bla */', false);
});

it('serves files from a symlinked package', function () {
    $link = __DIR__.'/vendor/linked';
    @unlink($link);
    symlink(__DIR__.'/vendor/foo', $link);

    try {
        $this->get('/mix/linked/baz/js/chunks/chunk-1.js')
            ->assertOk()
            ->assertSee("console.log('chunk');", false);
    } finally {
        unlink($link);
    }
});

it('does not serve files outside the package asset directory', function (string $path) {
    $response = $this->get($path)->assertNotFound();

    expect($response->getContent())->not->toContain('TorMorten\\MixTests')
        ->and($response->getContent())->not->toContain('/* Bla */')
        ->and($response->getContent())->not->toContain('"name"');
})->with([
    'parent segments' => '/mix/foo/baz/../../../../TestCase.php',
    'encoded parent segments' => '/mix/foo/baz/%2e%2e/%2e%2e/%2e%2e/%2e%2e/TestCase.php',
    'into a sibling package' => '/mix/foo/baz/../../bar/assets/css/app.css',
    'traversal in the package name' => '/mix/foo/../../../TestCase.php',
    'repository files' => '/mix/foo/baz/../../../../../composer.json',
]);

it('responds with not found for a missing file', function () {
    $this->get('/mix/foo/baz/js/missing.js')->assertNotFound();
});
