<?php

declare(strict_types=1);

namespace Windwalker\Core\Migration;

/**
 * The execution policy of migration and seeding commands, configured by `DB_MIGRATION_GATE`.
 */
enum MigrationGate: string
{
    case ALLOW = 'allow';
    case ASK = 'ask';
    case PASSCODE = 'passcode';
    case DENY = 'deny';
}
