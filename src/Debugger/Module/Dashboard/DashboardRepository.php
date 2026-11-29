<?php

declare(strict_types=1);

namespace Windwalker\Debugger\Module\Dashboard;

use Psr\Cache\InvalidArgumentException;
use RuntimeException;
use Throwable;
use Windwalker\Data\Collection;
use Windwalker\Filesystem\FileObject;
use Windwalker\Utilities\Cache\InstanceCacheTrait;

use function Windwalker\fs;

/**
 * The DashboardRepository class.
 */
class DashboardRepository
{
    use InstanceCacheTrait;

    public const FILE_SEPARATOR = '{{ Debugger data ---------- }}';

    public function getDataByPath(string $id, string $path = ''): mixed
    {
        $this->assertDevMode();

        [$section, $path] = explode('::', $path, 2) + ['', ''];

        $data = $this->getItem($id, $section);

        if ($path) {
            $data = $data->getDeep($path);
        }

        return $data;
    }

    public function getItem(string $id, string $section = 'basic'): Collection
    {
        $this->assertDevMode();

        if (!preg_match('/^[\w.\-]+$/', $id) || str_contains($id, '..')) {
            throw new RuntimeException('Invalid ID.');
        }

        if (!preg_match('/^\w+$/', $section)) {
            throw new RuntimeException('Invalid section.');
        }

        $dir = $this->getCacheFolder();

        $folder = $dir->appendPath('/' . $id);

        if (!$folder->isDir()) {
            throw new RuntimeException('ID ' . $id . ' not found.');
        }

        $file = $folder->appendPath('/' . $section . '.json');

        if (!$file->isFile()) {
            throw new RuntimeException("File: $section.json in ID: $id not found.");
        }

        return $file->read()->jsonDecode();
    }

    /**
     * getItems
     *
     * @param  int   $limit
     * @param  bool  $includeData
     *
     * @return  array
     */
    public function getItems(int $limit = 100, bool $includeData = false): array
    {
        if (!$this->isDevMode()) {
            return [];
        }

        return $this->once('items', function () use ($includeData, $limit) {
            $folders = $this->getFilesOrFolders();

            if (!$folders) {
                return [];
            }

            $items = [];

            /** @var FileObject $folder */
            foreach ($folders as $folder) {
                if (!$folder->isDir()) {
                    continue;
                }

                $basicData = $folder->appendPath('/basic.json')->read()->jsonDecode();

                $items[$folder->getBasename()] = $basicData;
            }

            krsort($items);

            return array_slice($items, 0, $limit);
        });
    }

    /**
     * getFiles
     *
     * @return  iterable<FileObject>
     */
    public function getFilesOrFolders(): iterable
    {
        if (!$this->isDevMode()) {
            return [];
        }

        $dir = $this->getCacheFolder();

        if (!$dir->isDir()) {
            return [];
        }

        return $dir->items();
    }

    /**
     * getLastItem
     *
     * @return  Collection
     * @throws  InvalidArgumentException
     */
    public function getLastItem(): Collection
    {
        $items = $this->getItems();

        return array_shift($items);
    }

    public function writeFile(string $id, Collection $collector): FileObject
    {
        $basicData = [
            'id' => $id,
            'url' => $collector->getDeep('http.systemUri')?->full,
            'method' => $collector->getDeep('http.request.method'),
            'response' => $collector->getDeep('http.response'),
            'time' => microtime(true),
            'ip' => $collector->getDeep('http.remoteIP'),
            'ajax' => $collector->getDeep('http.request.ajax'),
        ];

        $folder = $this->getCacheFolder()->appendPath('/' . $id);

        $folder->appendPath('/basic.json')->write(json_encode($basicData));
        $folder->appendPath('/db.json')->write(json_encode($collector['db'], JSON_INVALID_UTF8_SUBSTITUTE));
        $folder->appendPath('/system.json')->write(json_encode($collector['system']));
        $folder->appendPath('/routing.json')->write(json_encode($collector['routing']));
        $folder->appendPath('/http.json')->write(json_encode($collector['http']));
        $folder->appendPath('/profiler.json')->write(json_encode($collector['profiler']));
        $folder->appendPath('/events.json')->write(json_encode($collector['events']));

        return $folder;
    }

    /**
     * deleteOldFiles
     *
     * @param  int  $maxFiles
     *
     * @return  void
     */
    public function deleteOldRecords(int $maxFiles = 100): void
    {
        $folders = $this->getFilesOrFolders();
        $items = [];

        /** @var FileObject $folder */
        foreach ($folders as $folder) {
            @$items[$folder->getBasename()] = $folder;
        }

        krsort($items);

        $i = 0;

        /** @var FileObject $folder */
        foreach ($items as $folder) {
            $i++;

            if ($i < $maxFiles) {
                continue;
            }

            try {
                @$folder->deleteIfExists();
            } catch (Throwable $e) {
                // Ignore error
            }
        }
    }

    /**
     * Debugger data is only readable when APP_ENV is "dev".
     */
    protected function isDevMode(): bool
    {
        return env('APP_ENV') === 'dev';
    }

    protected function assertDevMode(): void
    {
        if (!$this->isDevMode()) {
            throw new RuntimeException('Debugger is disabled.', 400);
        }
    }

    /**
     * getCacheFolder
     *
     * @return  FileObject
     */
    protected function getCacheFolder(): FileObject
    {
        return fs(WINDWALKER_CACHE . '/profiler');
    }
}
