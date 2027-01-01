<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\Controller\Stub;

use Windwalker\Core\Attributes\Request\Input;

/**
 * Plain controller object delegated to by DelegatingController in
 * tests/Core/Controller/DelegatingControllerTest.php. Intentionally has no
 * `index()` method so DelegatingController's "fall back to renderView()"
 * branch can be exercised.
 */
class DelegatingTargetControllerStub
{
    public function save(string $id): string
    {
        return 'save:' . $id;
    }

    public function show(string $view): string
    {
        return $view;
    }

    public function list(
        #[Input]
        ?string $boardId = null,
    ): string {
        return 'list:' . $boardId;
    }

    public function broken(
        #[Input]
        ?string $boardId = null,
    ): string {
        // A bug inside the method: wrong type passed by the code itself.
        return $this->list([$boardId]);
    }

    public function brokenBuiltin(
        #[Input]
        ?string $boardId = null,
    ): int {
        // Compiled to an opcode, so the TypeError has no frame of count().
        return \count($boardId);
    }
}
