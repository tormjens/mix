<?php

namespace TorMorten\Mix\Resolvers;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use TorMorten\Mix\Mix;
use TorMorten\Mix\Support\Packages;

class ResolveStaging
{
    protected $params;

    public function handle(array $params, \Closure $next)
    {
        $this->params = $params;
        if (Config::get('mix.driver.cdn.url') && Config::get('mix.force_staging')) {
            if ($params['vite'] ?? false) {
                $url = $this->resolveViteUrl('develop');

                if ($url !== null) {
                    return $url;
                }

                return $next($params);
            }

            return $this->buildUrl('develop', $params['filename']) . '?module=' . explode('/', $params['package'])[1] . '&cache=' . now()->format('Ymdhis');
        }

        return $next($params);
    }

    /**
     * Resolve a Vite-built asset through its manifest on staging. Vite hashes
     * the output filename, so the manifest must be read even on the forced
     * staging path, which otherwise returns the unhashed filename that would
     * 404. The resolved URL is cached briefly to avoid fetching the manifest
     * on every request. Returns null when the manifest cannot resolve the
     * file, so the caller can fall through to the next resolver.
     */
    protected function resolveViteUrl($version)
    {
        $minutes = max((int) Config::get('mix.driver.cdn.develop_cache_minutes', 30), 1);
        $cacheKey = 'mix:staging:vite:' . md5($this->params['package'] . $this->params['filename']);

        $url = Cache::remember($cacheKey, now()->addMinutes($minutes), fn () => $this->getViteUrl($version));

        if ($url) {
            return $url;
        }

        Cache::forget($cacheKey);

        return null;
    }

    protected function getViteUrl($version)
    {
        $manifest = $this->getViteManifest($version);
        $key = '/' . ltrim($this->params['filename'], '/');

        if (isset($manifest[$key])) {
            return $this->buildUrl($version, $manifest[$key]);
        }

        return null;
    }

    protected function getViteManifest($version)
    {
        $path = $this->buildUrl($version, 'vite-manifest.json?time=' . now()->format('YmdHis'));

        try {
            $manifest = Http::get($path)->json();

            return $manifest ?: [];
        } catch (\Exception $e) {
            return [];
        }
    }

    protected function buildUrl($version, $path)
    {
        [$vendor, $package] = explode('/', $this->params['package']);

        $find = ['{url}', '{vendor}', '{package}', '{version}', '{path}'];
        $replace = [
            rtrim(Config::get('mix.driver.cdn.url'), '/'),
            $vendor,
            $package,
            $version,
            ltrim($path, '/'),
        ];

        $urlFormat = Config::get('mix.driver.cdn.format');
        if (!Config::get('mix.driver.cdn.include_vendor')) {
            $urlFormat = str_replace('{vendor}/', '', $urlFormat);
        }

        return str_replace(
            $find,
            $replace,
            $urlFormat
        );
    }

}
