> Draft: to be merged into the official docs, in the Migration page.

## Protecting Migration and Seeding with `DB_MIGRATION_GATE`

Migration and seeding commands can destroy data, and it is easy to run one against the wrong environment.
`DB_MIGRATION_GATE` sets how strictly these commands are guarded on each environment. For example, use `allow` on CI,
and `passcode` or `deny` on production.

The gate applies to:

- `mig:go`, `mig:back`, `mig:reset` and `mig:squash`, including their `--seed` option.
- `seed:import` and `seed:clear`.

Commands which only read status or generate files, such as `mig:status` and `mig:create`, are not affected.

### Configure the Gate

Set the variable in your `.env` file or in the server environment:

```dotenv
DB_MIGRATION_GATE=passcode
```

| Value           | Behavior                                                     |
|-----------------|--------------------------------------------------------------|
| `allow`         | Run immediately, `--force` is not required.                  |
| `ask` (default) | Ask for confirmation. Type `y`, or use `--force` (`-f`).     |
| `passcode`      | Type the passcode, or provide it by `--passcode`.            |
| `deny`          | Never run, no option can bypass it.                          |

The value is case-insensitive. If it is unset or empty, `ask` is used. An unknown value, for example a typo like
`alow`, shows an error and refuses to run.

A refused or canceled command exits with code `255`, before any database backup or change.

### Passcode

With `passcode`, the command shows a word which you have to copy and type:

```text
$ php windwalker mig:go
Please type Acme to run migration/seeding:
```

The passcode is the application name (the `app.name` config) by default. Use `DB_MIGRATION_PASSCODE` to change it:

```dotenv
DB_MIGRATION_GATE=passcode
DB_MIGRATION_PASSCODE=production
```

To run without the prompt, pass the passcode as an option:

```shell
php windwalker mig:go --passcode=production
```

The comparison is case-sensitive, and leading or trailing spaces are ignored. A wrong `--passcode` cancels the command
without asking again.

### Deployment Scripts

Check your deployment scripts before you change the gate:

- `--force` does not skip the passcode. Scripts using `mig:go -f` need `--passcode` under `passcode`.
- Unicorn's `mig:from` refuses to run under `passcode`, because it resets the database in a sub process.
- In non-interactive mode (`--no-interaction`), `ask` requires `--force`, and `passcode` requires `--passcode`.

### Limitations

The gate only guards console commands. Calling `MigrationService` or `SeedService` from your own code is not
restricted. It is a protection against mistakes, not an access control: anyone who can change the environment variables
can change the gate.
