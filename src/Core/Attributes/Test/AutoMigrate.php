<?php

declare(strict_types=1);

namespace Windwalker\Core\Attributes\Test;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
class AutoMigrate {}
