<?php

declare(strict_types=1);

namespace Windwalker\Core\Controller;

use LogicException;
use ReflectionMethod;
use RuntimeException;
use Throwable;
use TypeError;
use Windwalker\Core\Application\AppContext;
use Windwalker\Core\Application\Context\AppContextInterface;
use Windwalker\Core\Attributes\Request\Input;
use Windwalker\Core\Attributes\Request\InputCompact;

/**
 * The DelegatingController class.
 */
class DelegatingController implements ControllerInterface
{
    protected array $viewMap = [];

    protected ?string $module = null;

    /**
     * DelegatingController constructor.
     *
     * @param  AppContextInterface  $app
     * @param  object               $controller
     */
    public function __construct(
        protected AppContextInterface $app,
        protected object $controller
    ) {
        //
    }

    public function __invoke(string $task, array $args = []): mixed
    {
        return $this->execute($task, $args);
    }

    /**
     * execute
     *
     * @param  string  $task
     * @param  array   $args
     *
     * @return  mixed
     * @throws  Throwable
     */
    public function execute(string $task, array $args = []): mixed
    {
        if (isset($args['view'])) {
            $args['view'] = $this->viewMap[$args['view']] ?? $args['view'];
        }

        $handler = [$this->controller, $task];

        if (!method_exists($this->controller, $task)) {
            if ($task !== 'index') {
                throw new LogicException(
                    sprintf(
                        'Method: %s::%s() not found.',
                        $this->controller::class,
                        $task
                    )
                );
            }

            $handler = [$this, 'renderView'];
        }

        try {
            return $this->app->call($handler, $args);
        } catch (TypeError $e) {
            $field = $this->getInvalidRequestField($e, $handler);

            if ($field === null) {
                throw $e;
            }

            // Only chain the TypeError in verbose mode, its message exposes server paths.
            throw new RuntimeException(
                sprintf('Invalid input: %s', $field),
                400,
                $this->app->isVerbose() ? $e : null
            );
        }
    }

    /**
     * Get the request field name if the TypeError is caused by a request argument of the handler.
     */
    protected function getInvalidRequestField(TypeError $e, array $handler): ?string
    {
        $method = new ReflectionMethod(...$handler);
        $class = $method->getDeclaringClass()->getName();

        $isMethodFrame = static fn(array $frame) => ($frame['class'] ?? null) === $class
            && $frame['function'] === $method->getName();

        $trace = $e->getTrace();

        // An argument error is raised in the frame of the called method. If the method also appears
        // in a deeper frame, the wrong value was passed by the code itself, not by the request.
        if (!$trace || !$isMethodFrame($trace[0]) || array_any(array_slice($trace, 1), $isMethodFrame)) {
            return null;
        }

        // Match the method name, built-ins compiled to opcodes (e.g. \count()) have no frame of their own.
        $pattern = '/^' . preg_quote("{$class}::{$method->getName()}", '/') . '\(\): Argument #(\d+)/';

        if (!preg_match($pattern, $e->getMessage(), $matches)) {
            return null;
        }

        $params = $method->getParameters();
        // Variadic arguments may exceed the parameters count.
        $param = $params[(int) $matches[1] - 1] ?? array_last($params);

        foreach ($param?->getAttributes() ?? [] as $attribute) {
            $name = $attribute->getName();

            if (is_a($name, Input::class, true)) {
                return $attribute->newInstance()->name ?? $param->getName();
            }

            if (is_a($name, InputCompact::class, true)) {
                return $param->getName();
            }
        }

        return null;
    }

    public function renderView(string $view, AppContext $app): mixed
    {
        return $app->renderView(
            $view,
            options: ['is_child' => false]
        );
    }

    /**
     * @return  array
     */
    public function getViewMap(): array
    {
        return $this->viewMap;
    }

    /**
     * @param  array  $viewMap
     *
     * @return  static  Return self to support chaining.
     */
    public function setViewMap(array $viewMap): static
    {
        $this->viewMap = $viewMap;

        return $this;
    }

    public function __call(string $name, array $args): mixed
    {
        return $this->execute($name, $args);
    }
}
