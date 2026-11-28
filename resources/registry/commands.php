<?php

declare(strict_types=1);

return [
    'exec' => \Windwalker\Core\Command\ReplExecCommand::class,

    'server:start' => \Windwalker\Core\CliServer\Command\ServerStartCommand::class,
    'server:stop' => \Windwalker\Core\CliServer\Command\ServerStopCommand::class,
    'server:dumper' => \Windwalker\Core\Command\DumpServerCommand::class,
    'site:down' => \Windwalker\Core\Command\SiteDownCommand::class,
    'site:up' => \Windwalker\Core\Command\SiteUpCommand::class,

    'debug:config' => \Windwalker\Core\Command\DebugConfigCommand::class,
    'debug:routes' => \Windwalker\Core\Command\DebugRoutesCommand::class,

    'cache:clear' => \Windwalker\Core\Command\CacheClearCommand::class,
    'cache:purge' => \Windwalker\Core\Command\CachePurgeCommand::class,

    'g' => \Windwalker\Core\Generator\Command\GenerateCommand::class,
    'generate:make' => \Windwalker\Core\Generator\Command\GenerateCommand::class,
    'generate:revise' => \Windwalker\Core\Generator\Command\GenReviseCommand::class,

    'mail:test' => \Windwalker\Core\Command\MailTestCommand::class,

    'mig:go' => \Windwalker\Core\Migration\Command\MigrateGoCommand::class,
    'mig:back' => \Windwalker\Core\Migration\Command\MigrateBackCommand::class,
    'mig:reset' => \Windwalker\Core\Migration\Command\ResetCommand::class,
    'mig:status' => \Windwalker\Core\Migration\Command\StatusCommand::class,
    'mig:create' => \Windwalker\Core\Migration\Command\CreateCommand::class,
    'mig:squash' => \Windwalker\Core\Migration\Command\MigSquashCommand::class,
    'db:export' => \Windwalker\Core\Database\Command\DbExportCommand::class,
    'db:drop-all' => \Windwalker\Core\Database\Command\DbDropAllCommand::class,
    'db:ping' => \Windwalker\Core\Database\Command\DbPingCommand::class,
    'seed:import' => \Windwalker\Core\Seed\Command\SeedImportCommand::class,
    'seed:clear' => \Windwalker\Core\Seed\Command\SeedClearCommand::class,
    'seed:create' => \Windwalker\Core\Seed\Command\SeedCreateCommand::class,

    'schedule:run' => \Windwalker\Core\Schedule\Command\ScheduleRunCommand::class,
    'schedule:worker' => \Windwalker\Core\Schedule\Command\ScheduleWorkerCommand::class,
    'schedule:show' => \Windwalker\Core\Schedule\Command\ScheduleShowCommand::class,
    'schedule:install' => \Windwalker\Core\Schedule\Command\ScheduleInstallCommand::class,
    'schedule:uninstall' => \Windwalker\Core\Schedule\Command\ScheduleUninstallCommand::class,

    'asset:sync' => \Windwalker\Core\Asset\Command\AssetSyncCommand::class,
    'asset:version' => \Windwalker\Core\Asset\Command\AssetVersionCommand::class,

    'pkg:install' => \Windwalker\Core\Package\Command\PackageInstallCommand::class,
    'pkg:migrate' => \Windwalker\Core\Package\Command\PackageMigrateCommand::class,
    'pkg:postinstall' => \Windwalker\Core\Package\Command\PackagePostInstallCommand::class,

    'run' => \Windwalker\Core\Command\RunCommand::class,
    'task:run' => \Windwalker\Core\Task\Command\TaskRunCommand::class,

    'build:entity' => \Windwalker\Core\Generator\Command\BuildEntityCommand::class,
    'build:enum' => \Windwalker\Core\Generator\Command\BuildEnumCommand::class,

    'lang:merge' => \Windwalker\Core\Command\LangMergeCommand::class,
    'crypt:secret' => \Windwalker\Core\Crypt\Command\CryptSecretCommand::class,

    'queue:worker' => \Windwalker\Core\Queue\Command\QueueWorkerCommand::class,
    'queue:enqueuer' => \Windwalker\Core\Queue\Command\QueueEnqueuerCommand::class,
    'queue:restart' => \Windwalker\Core\Queue\Command\QueueRestartCommand::class,
    'queue:retry' => \Windwalker\Core\Queue\Command\QueueRetryCommand::class,
    'queue:table' => \Windwalker\Core\Queue\Command\QueueTableCommand::class,
    'queue:failed-table' => \Windwalker\Core\Queue\Command\QueueFailedTableCommand::class,

    '_completion' => \Stecman\Component\Symfony\Console\BashCompletion\CompletionCommand::class,
    'auto-complete' => \Windwalker\Core\Command\CompletionCommand::class,
];
