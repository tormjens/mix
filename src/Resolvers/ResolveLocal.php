<?php

namespace TorMorten\Mix\Resolvers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

class ResolveLocal
{
    protected $params;

    public function handle(array $params, \Closure $next)
    {
        $this->params = $params;
        if ($this->exists()) {
            $path = $this->inManifest($params);

            $url = url('mix/' . join('/', [
                    $params['package'],
                    Str::startsWith($path, '/') ? substr($path, 1) : $path
                ])

            );

            Cache::put(resolve(ResolveCache::class)->cacheKey($params['package'], $params['filename']), $url);

            return $url;
        }

        return $next($params);
    }

    public function exists($params = null)
    {

        if (!$params) {
            $params = $this->params;
        }

        if (!is_dir($this->getFilePath($params, ''))) {
            return false;
        }
        return $this->inManifest($params);
    }

    public function getFilePath($params, $path)
    {
        $filePath = [
            rtrim(Config::get('mix.home'), '/'),
            trim(Config::get('mix.vendor_dir'), '/'),
            trim($params['package'], '/'),
            trim(Config::get('mix.driver.local.directory'), '/'),
            trim($path, '/')
        ];

        return join('/', $filePath);
    }

    /**
     * Determine whether a path points to an existing file inside the package's asset
     * directory, after resolving symlinks and relative segments.
     *
     * @param  array  $params
     * @param  string  $path
     * @return bool
     */
    public function containsFile($params, $path)
    {
        $requested = $params['package'] . '/' . $path;

        if (Str::contains($requested, "\0") || in_array('..', explode('/', $requested), true)) {
            return false;
        }

        $directory = realpath($this->getFilePath($params, ''));
        $file = realpath($this->getFilePath($params, $path));

        return $directory !== false
            && $file !== false
            && is_file($file)
            && Str::startsWith($file, rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
    }

    protected function getManifest($params)
    {
        if ($params['forceLocal'] ?? false) {
            return [
                Str::start($params['filename'], '/') => $params['filename']
            ];
        }

        try {
            $path = $this->getFilePath($params, 'mix-manifest.json');
            $manifest = file_get_contents($path);
            return json_decode($manifest, true);
        } catch (\Exception $e) {
            return [
                Str::start($params['filename'], '/') => $params['filename']
            ];
        }
    }

    public function inManifest($params)
    {
        $manifest = $this->getManifest($params);
        $key = Str::start($params['filename'], '/');
        return isset($manifest[$key]) ? $manifest[$key] : false;
    }
}
