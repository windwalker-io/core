# Windwalker Core Package

[![CI](https://img.shields.io/github/actions/workflow/status/windwalker-io/core/ci.yml?label=Test&style=flat-square)](https://github.com/windwalker-io/core/actions/workflows/ci.yml)
[![Code Styles](https://img.shields.io/github/actions/workflow/status/windwalker-io/core/phpcs-push.yml?label=Code%20Styles&style=flat-square)](https://github.com/windwalker-io/core/actions/workflows/phpcs-push.yml)
[![License](https://img.shields.io/github/license/windwalker-io/core?style=flat-square)](https://github.com/windwalker-io/core/blob/master/LICENSE)
![Packagist Version](https://img.shields.io/packagist/v/windwalker/core?style=flat-square)
![Packagist PHP Version](https://img.shields.io/packagist/dependency-v/windwalker/core/php?style=flat-square)

This is the framework extended library for Windwalker Starter application.

## Start to Use

Please see [Windwalker Starter](https://github.com/ventoviro/windwalker-starter)

### Bash completion

In Bash on macOS, Linux, or Windows (Git Bash), run
`php windwalker auto-complete --shell-type=bash` and open a new Bash session.
Use Tab after `./windwalker` (or `windwalker` if it is on `PATH`). The hook does
not require `bash-completion`. If you previously added a manual Windwalker
completion script, remove its `source` line to avoid overriding the new hook.

## About Windwalker

See [Windwalker Framework](https://github.com/ventoviro/windwalker)

## Test

Rename `phpunit.xml.dist` and fill the Mysql DSN, then just run phpunit.
