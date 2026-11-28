<?php

declare(strict_types=1);

namespace Windwalker\Core\Asset;

use Windwalker\Core\Application\PathResolver;
use Windwalker\Core\Runtime\Config;
use Windwalker\Uri\Uri;
use Windwalker\Utilities\Cache\InstanceCacheTrait;

class ViteResolver
{
    use InstanceCacheTrait;

    public string $alias = '@vite';

    public string $base {
        get => $this->base ??= $this->getBase();
    }

    public function __construct(protected Config $config, protected PathResolver $pathResolver)
    {
        $this->config = $this->config->proxy('asset.vite');
    }

    public function isActive(): bool
    {
        return $this->getManifest() !== null || $this->serverIsRunning();
    }

    public function isDevServerUri(string $uri): bool
    {
        $host = $this->getServerHost();

        if (!$host || !$this->serverIsRunning()) {
            return false;
        }

        $serverHostString = $host->toString(Uri::FULL_HOST);

        return str_starts_with($uri, $serverHostString);
    }

    public function resolve(string $uri): string
    {
        $originalUri = $uri;
        $uri = $this->resolveAlias($uri);
        $path = str_replace($this->alias, $this->base, $uri);

        if ($this->serverIsRunning()) {
            return $this->prependHost($path);
        }

        if (null === $manifest = $this->getManifest()) {
            return $originalUri;
        }

        $uri = $manifest[$path]['file'] ?? $uri;

        return $uri;
    }

    /**
     * @param  string  $uri
     *
     * @return    array{
     *           file: string,
     *           name: string,
     *           src: string,
     *           isEntry: bool,
     *           imports: array<string>,
     *           dynamicImports: array<string>,
     *           css: array<string>,
     *           }|null
     */
    public function resolveUriManifest(string $uri): ?array
    {
        if ($this->serverIsRunning()) {
            return null;
        }

        $uri = $this->resolveAlias($uri);
        $path = str_replace($this->alias, $this->base, $uri);

        $manifest = $this->getManifest();

        if ($manifest === null) {
            return null;
        }

        return $manifest[$path] ?? null;
    }

    public function resolveUriCssEntries(string $uri): array
    {
        $manifest = $this->resolveUriManifest($uri);

        if (!$manifest) {
            return [];
        }

        return $manifest['css'] ?? [];
    }

    /**
     * Resolve the JS chunks and CSS files a `view:{md5}` module needs, from the manifest.
     *
     * @param  string  $key  Plain module key, e.g. `front/home/home`.
     *
     * @return  array{js: string[], css: string[]}
     */
    public function resolveViewModuleAssets(string $key): array
    {
        $result = ['js' => [], 'css' => []];

        if (!$this->config->get('modulepreload', true) || $this->serverIsRunning()) {
            return $result;
        }

        $src = $this->getViewModuleMap()[strtolower($key)] ?? null;

        if ($src === null) {
            return $result;
        }

        $manifest = $this->getManifest();
        $visited = [];

        $walk = function (string $name) use (&$walk, &$visited, &$result, $manifest) {
            if (isset($visited[$name]) || !isset($manifest[$name])) {
                return;
            }

            $visited[$name] = true;
            $chunk = $manifest[$name];

            if (!empty($chunk['file']) && str_ends_with($chunk['file'], '.js')) {
                $result['js'][] = $chunk['file'];
            }

            foreach ($chunk['css'] ?? [] as $css) {
                $result['css'][] = $css;
            }

            foreach ($chunk['imports'] ?? [] as $import) {
                $walk($import);
            }
        };

        $walk($src);

        $result['css'] = array_values(array_unique($result['css']));

        return $result;
    }

    /**
     * Map plain view module keys (as hashed by fusion `jsModulizeDeep`) to manifest keys.
     *
     * @return  array<string, string>
     */
    protected function getViewModuleMap(): array
    {
        return $this->once(
            'view.module.map',
            function () {
                $map = [];

                foreach ($this->getManifest() ?? [] as $name => $chunk) {
                    if (empty($chunk['isDynamicEntry'])) {
                        continue;
                    }

                    if (!preg_match('#/Module/([^/]+)/(.+)\.[jt]s$#', $name, $m)) {
                        continue;
                    }

                    $path = preg_replace('#assets/#', '', $m[2], 1);

                    $map[strtolower($m[1] . '/' . $path)] = $name;
                }

                return $map;
            }
        );
    }

    public function prependHost(string $uri): string
    {
        return rtrim((string) $this->getServerHost(), '/') . '/' . ltrim($uri, '/');
    }

    public function shouldResolve(string $uri): bool
    {
        return (
            str_starts_with($uri, $this->alias)
            || str_starts_with($uri, '~/')
        ) && $this->hasViteEnvironment();
    }

    public function hasViteEnvironment(): bool
    {
        return $this->serverIsRunning() || $this->getManifest() !== null;
    }

    protected function getBase(): string
    {
        return $this->config->getDeep('base') ?? 'resources/assets';
    }

    protected function resolveAlias(string $uri): string
    {
        if (str_starts_with($uri, '~/')) {
            return $this->alias . substr($uri, 1);
        }

        return $uri;
    }

    public function getManifest(bool $refresh = false): ?array
    {
        return $this->once(
            'manifest',
            fn() => $this->loadManifest(),
            $refresh
        );
    }

    protected function loadManifest(): ?array
    {
        $manifestFile = $this->pathResolver->resolve(
            $this->config->get('manifest') ?? '@public/assets/manifest.json'
        );

        if (!is_file($manifestFile)) {
            return null;
        }

        $json = file_get_contents($manifestFile);

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function serverIsRunning(): bool
    {
        return $this->getServerHost() !== null;
    }

    public function getServerHost(): ?Uri
    {
        return $this->once(
            'server.host',
            fn() => $this->loadServerFile()
        );
    }

    protected function loadServerFile(): ?Uri
    {
        $serverFile = $this->pathResolver->resolve(
            $this->config->getDeep('vite.server_file') ?? 'tmp/vite-server'
        );

        if (!is_file($serverFile)) {
            return null;
        }

        return new Uri(trim(file_get_contents($serverFile)))->withHost('localhost');
    }
}
