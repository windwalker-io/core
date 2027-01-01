> Draft: to be merged into the official docs.

## Purging Cache with `cache:purge`

`cache:purge` removes cached data through the cache profiles, so it works with file, database and other storages.
You can clear whole profiles, delete single keys, invalidate tags, limit the work to a group, prune expired items,
or delete folders in the cache directory. It is intended to replace `cache:clear`.

### Clear Profiles

A profile is a name registered in `cache.factories.instances`.

```shell
# Clear every profile
php windwalker cache:purge

# Clear some profiles
php windwalker cache:purge global html
```

> Without profile names, this only purges the registered profiles. It does not delete other files in the cache
> directory, such as compiled templates. Use `--dir` for that.

### Delete Keys

Use `--key` (`-k`) to delete certain items and keep the rest. Repeat it for multiple keys.

```shell
php windwalker cache:purge global -k article.1 -k article.2
```

If you omit the profile name, the keys are deleted from every profile.

### Invalidate Tags

Use `--tag` (`-t`) to invalidate tagged items. This requires a `TaggedCachePool` profile.

```php
use Windwalker\Cache\Serializer\PhpSerializer;
use Windwalker\Core\Factory\CacheFactory;

// etc/packages/cache.config.php
'factories' => [
    'instances' => [
        // ...
        'article' => static fn() => CacheFactory::taggedCachePool('file', PhpSerializer::class),
    ],
],
```

```php
use Windwalker\Cache\CachePool;

$cache = $app->retrieve(CachePool::class, tag: 'article');
$cache->set('article.1', $data, tags: ['news']);
```

```shell
php windwalker cache:purge article -t news
```

### Groups

Use `--group` (`-g`) to run the purge inside a storage group, which is the same as
`$cache->withGroup('menu')`. It can be repeated and combined with `--key`, `--tag` and `--expired`.

```shell
# Clear a group
php windwalker cache:purge global -g menu

# Delete a key in a group
php windwalker cache:purge global -g menu -k main
```

A group cannot be empty or contain `.` or `..` segments.

The meaning of a group depends on the storage:

- **File**: a sub-folder of the profile folder. Clearing the profile also clears its groups.
- **Database**: the group replaces the default one, which is the profile name. Clearing the profile does not clear
  the items of other groups.

### Prune Expired Items

`--expired` only removes expired items. It works with storages which implement `PrunableStorageInterface`, such as
file and database storages.

```shell
php windwalker cache:purge --expired
```

`--key`, `--tag` and `--expired` can be used together. If none of them is provided, the whole profile (or group) is
cleared.

### Delete Cache Folders

`--dir` (`-d`) ignores profiles and storages, and deletes files in the cache directory directly. Values are paths
relative to that directory.

```shell
# Delete some folders
php windwalker cache:purge -d renderer -d global/menu

# Delete everything in the cache directory
php windwalker cache:purge -d
```

- `--dir` cannot be used with profile names or other options. Repeat `-d` for every folder.
- `.gitignore`, `.htaccess` and `web.config` in the root of the cache directory are kept.
- Empty values, `.`, `..` and paths which resolve to outside the cache directory are rejected.
- Symbolic links are removed without deleting the files they point to.
- A folder which does not exist is reported as `[Not Found]` and is not an error.

### Unsupported Operations and Exit Codes

Not every storage supports groups, tags or pruning. If you named the profile, an unsupported operation is an error.
If you purge all profiles, the unsupported ones are reported as `[Skip]` and ignored.

The command exits with `1` if a profile is not found, a value is invalid, or any operation fails. A failed profile
does not stop the remaining ones.

> **Warning:** Clearing a whole profile may remove more than that profile. Redis storage without a group flushes the
> whole Redis server (`FLUSHALL`), and Memcached storage always flushes the whole server.

### Migrating from `cache:clear`

| `cache:clear`                 | `cache:purge`                        |
|-------------------------------|--------------------------------------|
| `cache:clear`                 | `cache:purge -d`                     |
| `cache:clear renderer global` | `cache:purge -d renderer -d global`  |
