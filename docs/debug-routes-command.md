> Draft: to be merged into the official docs.

## Debugging Routes with `debug:routes`

`debug:routes` prints the compiled result of the Router: every route name, methods, pattern, handlers, the
middlewares it ends up with, and the groups it belongs to. Use it to check what a group prefix, nested group or
group middleware actually produced.

```shell
php windwalker debug:routes
```

By default routes are rendered as a tree following the group hierarchy. Group nodes show their prefix and the
middlewares they add; a route line only lists middlewares added by the route itself (not inherited from groups).

```
└── web [CanonicalizeMiddleware]
    └── front [MaintenanceMiddleware, CsrfMiddleware, LocaleMiddleware, FrontMiddleware, SefMiddleware]
        └── article
            ├── front::article_category GET /articles[/{path:.+}]
            └── front::article_item GET /article/{id:\d+}-{alias}
```

### Output modes

| Option           | Description                                                                                        |
|------------------|----------------------------------------------------------------------------------------------------|
| _(none)_         | Group tree (default).                                                                              |
| `-t`, `--table`  | Flat table with Name, Methods, Pattern, Handlers, Middlewares (inherited included) and Groups.     |
| `-d`, `--detail` | Print the full compiled options of every matched route.                                            |
| `--json`         | Print the matched routes as JSON.                                                                  |

### Filtering

All filters are case-insensitive substring matches. When several filters are used together, a route must match all
of them.

| Option            | Matches against                                                         |
|-------------------|-------------------------------------------------------------------------|
| `filter` (argument) | Route name or pattern.                                                |
| `-s`, `--search`  | Any of name, pattern, handlers, middlewares and groups.                 |
| `--name`          | Route name.                                                             |
| `--pattern`       | Route pattern.                                                          |
| `-m`, `--middleware` | Middleware class name (short or full), including inherited middlewares. |
| `--no-middleware` | Only routes that have no middleware at all.                             |
| `-g`, `--group`   | Group names the route belongs to.                                       |
| `-S`, `--stage`   | The part of the route name before `::` (e.g. `front`, `admin`).         |
| `-M`, `--method`  | HTTP method, e.g. `POST`. Routes without a method restriction also match.               |
| `--handler`       | Handler string.                                                         |

Every example below can be combined with `-t`, `-d` or `--json`.

```shell
# filter argument: name or pattern substring
php windwalker debug:routes article

# -s / --search: search name, pattern, handler, middleware and group
php windwalker debug:routes -s Maintenance

# --name: route name only
php windwalker debug:routes --name article_item

# --pattern: route pattern only
php windwalker debug:routes --pattern "/admin"

# -m / --middleware: short or full class name (inherited middlewares included)
php windwalker debug:routes -m Csrf
php windwalker debug:routes --middleware "App\\Middleware\\FrontMiddleware"

# --no-middleware: routes without any middleware
php windwalker debug:routes --no-middleware

# -g / --group: group name
php windwalker debug:routes -g dashboard

# -S / --stage: name prefix before "::"
php windwalker debug:routes -S admin

# -M / --method: HTTP method (routes without a method restriction also match)
php windwalker debug:routes -M POST

# --handler: handler string, e.g. a controller class name
php windwalker debug:routes --handler DashboardController
```

Combining filters (AND):

```shell
# Admin routes under the dashboard group that pass through CsrfMiddleware and accept POST
php windwalker debug:routes -S admin -g dashboard -m Csrf -M POST -t

# Front routes whose pattern contains "article", as JSON
php windwalker debug:routes --stage front --pattern article --json
```

### Notes

- `--name`, `--pattern` and `--handler` have no short options because `-n`, `-p` and `-H` conflict with global
  console options.
- "Stage" is not a Router concept; `--stage` simply uses the name prefix before `::`.
- When nothing matches, the command prints `No routes.`
