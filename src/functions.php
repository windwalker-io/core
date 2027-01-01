<?php

declare(strict_types=1);

namespace {

    if (!function_exists('env')) {
        /**
         * Get ENV var.
         *
         * @param  string  $name
         * @param  mixed   $default
         *
         * @return  ?string
         *
         * @since  3.3
         */
        function env(string $name, mixed $default = null): ?string
        {
            return $_SERVER[$name] ?? $_ENV[$name] ?? $default;
        }
    }

    if (!function_exists('html_escape')) {
        /**
         * html_escape
         *
         * @param  string  $string
         * @param  bool    $nl2br
         * @param  bool    $doubleEncode
         *
         * @return  string
         *
         * @since  3.4
         */
        function html_escape(mixed $string, bool $nl2br = false, bool $doubleEncode = true): string
        {
            $string = htmlspecialchars((string) $string, ENT_QUOTES, 'UTF-8', $doubleEncode);

            if ($nl2br) {
                $string = nl2br($string);
            }

            return $string;
        }
    }
}

namespace Windwalker {

    use BcMath\Number;
    use Closure;
    use JetBrains\PhpStorm\Deprecated;
    use Psr\Log\LogLevel;
    use Windwalker\Core\Console\CmdWrapper;
    use Windwalker\Core\Http\CoreResponse;
    use Windwalker\Core\Manager\Logger;
    use Windwalker\Core\Runtime\ConfigLoader;
    use Windwalker\Core\Runtime\Runtime;
    use Windwalker\Core\Service\FilterService;
    use Windwalker\Core\Utilities\Dumper;
    use Windwalker\Core\View\CollapseWrapper;
    use Brick\Math\BigDecimal;
    use Brick\Math\BigInteger;
    use Brick\Math\RoundingMode;
    use Windwalker\Filter\FilterInterface;
    use Windwalker\Filter\ValidatorInterface;
    use Windwalker\Http\HeadersBag;

    if (!function_exists('Windwalker\ds')) {
        /**
         * Dump to server.
         *
         * If server not running, will dump to HTML.
         *
         * @param  mixed  ...$args
         *
         * @return  void
         *
         * @since  3.4.6
         */
        #[Deprecated('This is a debug function, remember to remove it before production.')]
        function ds(...$args)
        {
            $dumper = new Dumper();

            $dumper->dumpToServer(...$args);
        }
    }

    if (!function_exists('\Windwalker\include_arrays')) {
        function include_arrays(string $path, array $contextData = []): array
        {
            return ConfigLoader::includeArrays($path, $contextData);
        }
    }

    if (!function_exists('\Windwalker\include_glob')) {
        function include_glob(string $path, array $contextData = [], bool $merge = false): array
        {
            $files = \Windwalker\glob($path);

            extract($contextData, EXTR_OVERWRITE);
            unset($contextData);

            $results = [];

            foreach ($files as $file) {
                $results[] = include $file;
            }

            if ($merge) {
                $results = array_merge(...$results);
            }

            return $results;
        }
    }

    if (!function_exists('\Windwalker\cmd')) {
        function cmd(string|Closure $cmd, ?string $input = null, bool $ignoreError = false): CmdWrapper
        {
            return new CmdWrapper($cmd, $input, $ignoreError);
        }
    }

    if (!function_exists('\Windwalker\with')) {
        /**
         * Nothing but just return self for some flow control use case.
         *
         * @template T
         *
         * @param  mixed|T  $value
         *
         * @return  mixed|T
         *
         * @deprecated  No longer needed.
         */
        function with(mixed $value): mixed
        {
            return $value;
        }
    }

    if (!function_exists('\Windwalker\filter')) {
        /**
         * Nothing but just return self for some flow control use case.
         *
         * @param  mixed         $value
         * @param  string|array  $command
         *
         * @return  mixed
         *
         * @deprecated  Use filterWith() primarily.
         */
        function filter(mixed $value, string|array $command): mixed
        {
            return Runtime::getContainer()->get(FilterService::class)->filter($value, $command);
        }
    }

    if (!function_exists('\Windwalker\validate')) {
        /**
         * Nothing but just return self for some flow control use case.
         *
         * @param  mixed         $value
         * @param  string|array  $command
         *
         * @return  bool
         *
         * @deprecated  Use validateWith() primarily.
         */
        function validate(mixed $value, string|array $command): bool
        {
            return Runtime::getContainer()->get(FilterService::class)->validate($value, $command);
        }
    }

    if (!function_exists('\Windwalker\filterWith')) {
        /**
         * Filter a value with callback rules. See FilterService::filterWith().
         *
         * @param  mixed                           $value
         * @param  \Closure|FilterInterface|array  $rule
         * @param  bool                            $keepUnspecified
         *
         * @return  mixed
         */
        function filterWith(
            mixed $value,
            \Closure|FilterInterface|array $rule,
            bool $keepUnspecified = false
        ): mixed {
            return Runtime::getContainer()->get(FilterService::class)->filterWith(
                $value,
                $rule,
                $keepUnspecified
            );
        }
    }

    if (!function_exists('\Windwalker\validateWith')) {
        /**
         * Validate a value with callback rules. See FilterService::validateWith().
         *
         * @param  mixed                              $value
         * @param  \Closure|ValidatorInterface|array  $rule
         *
         * @return  bool
         */
        function validateWith(mixed $value, \Closure|ValidatorInterface|array $rule): bool
        {
            return Runtime::getContainer()->get(FilterService::class)->validateWith($value, $rule);
        }
    }

    if (!function_exists('\Windwalker\response')) {
        function response(mixed $data = '', int $status = 200, array|HeadersBag $headers = []): CoreResponse
        {
            if (is_string($data)) {
                return CoreResponse::fromString($data, $status, $headers);
            }

            return new CoreResponse($data, $status, $headers);
        }
    }

    if (!function_exists('\Windwalker\collapse')) {
        function collapse(...$args): CollapseWrapper
        {
            return new CollapseWrapper($args);
        }
    }

    if (!function_exists('\Windwalker\log')) {
        function log(string|array $channel, string|int $level, mixed $message, array $context = []): void
        {
            Logger::log($channel, $level, $message, $context);
        }
    }

    if (!function_exists('\Windwalker\log_info')) {
        function log_info(string|array $channel, mixed $message, array $context = []): void
        {
            Logger::log($channel, LogLevel::INFO, $message, $context);
        }
    }

    if (!function_exists('\Windwalker\log_debug')) {
        function log_debug(string|array $channel, mixed $message, array $context = []): void
        {
            Logger::log($channel, LogLevel::DEBUG, $message, $context);
        }
    }

    if (!function_exists('\Windwalker\log_notice')) {
        function log_notice(string|array $channel, mixed $message, array $context = []): void
        {
            Logger::log($channel, LogLevel::NOTICE, $message, $context);
        }
    }

    if (!function_exists('\Windwalker\try_big_decimal')) {
        /**
         * Returns NULL on any error.
         *
         * @param  mixed  $value
         * @param  int    $scale
         *
         * @return  BigDecimal|null
         */
        function try_big_decimal(
            mixed $value,
            int $scale = 4,
            RoundingMode $roundingMode = RoundingMode::HalfUp
        ): ?BigDecimal {
            try {
                return to_big_decimal($value, $scale, $roundingMode);
            } catch (\Throwable) {
                return null;
            }
        }
    }

    if (!function_exists('\Windwalker\to_big_decimal')) {
        /**
         * Accepts NULL, throws on invalid value.
         *
         * NOTE: This function convert float to string first to avoid float precision issue.
         * If you want ot keep the IEE 754 float precision, please use `BigDecimal::fromFloatShortest($float)` directly.
         *
         * @param  mixed  $value
         * @param  int    $scale
         *
         * @return  BigDecimal|null
         */
        function to_big_decimal(
            mixed $value,
            int $scale = 4,
            RoundingMode $roundingMode = RoundingMode::HalfUp
        ): ?BigDecimal {
            if (!class_exists(BigDecimal::class)) {
                throw new \DomainException('Please install `brick/math` first.');
            }

            if ($value === null) {
                return null;
            }

            if ($value instanceof BigDecimal) {
                return $value->toScale($scale, $roundingMode);
            }

            if (!is_scalar($value) && !$value instanceof \Stringable) {
                throw new \ValueError('Cannot convert ' . get_debug_type($value) . ' to BigDecimal.');
            }

            return BigDecimal::of((string) $value)->toScale($scale, $roundingMode);
        }
    }

    if (!function_exists('\Windwalker\must_big_decimal')) {
        /**
         * Always returns a BigDecimal, throws on NULL or invalid value.
         *
         * @param  mixed  $value
         * @param  int    $scale
         *
         * @return  BigDecimal
         */
        function must_big_decimal(
            mixed $value,
            int $scale = 4,
            RoundingMode $roundingMode = RoundingMode::HalfUp
        ): BigDecimal {
            return to_big_decimal($value, $scale, $roundingMode)
                ?? throw new \ValueError('Cannot convert NULL to BigDecimal.');
        }
    }

    if (!function_exists('\Windwalker\try_big_integer')) {
        /**
         * Returns NULL on any error.
         *
         * @param  mixed  $value
         *
         * @return  BigInteger|null
         */
        function try_big_integer(mixed $value): ?BigInteger
        {
            try {
                return to_big_integer($value);
            } catch (\Throwable) {
                return null;
            }
        }
    }

    if (!function_exists('\Windwalker\to_big_integer')) {
        /**
         * Accepts NULL, throws on invalid value.
         *
         * @param  mixed  $value
         *
         * @return  BigInteger|null
         */
        function to_big_integer(mixed $value): ?BigInteger
        {
            if (!class_exists(BigInteger::class)) {
                throw new \DomainException('Please install `brick/math` first.');
            }

            if ($value === null) {
                return null;
            }

            if ($value instanceof BigInteger) {
                return $value;
            }

            if (!is_scalar($value) && !$value instanceof \Stringable) {
                throw new \ValueError('Cannot convert ' . get_debug_type($value) . ' to BigInteger.');
            }

            return BigInteger::of((string) $value);
        }
    }

    if (!function_exists('\Windwalker\must_big_integer')) {
        /**
         * Always returns a BigInteger, throws on NULL or invalid value.
         *
         * @param  mixed  $value
         *
         * @return  BigInteger
         */
        function must_big_integer(mixed $value): BigInteger
        {
            return to_big_integer($value)
                ?? throw new \ValueError('Cannot convert NULL to BigInteger.');
        }
    }

    if (!function_exists('\Windwalker\try_bc_number')) {
        /**
         * Returns NULL on any error.
         *
         * @param  mixed  $value
         *
         * @return  Number|null
         */
        function try_bc_number(mixed $value): ?Number
        {
            try {
                return to_bc_number($value);
            } catch (\Throwable) {
                return null;
            }
        }
    }

    if (!function_exists('\Windwalker\to_bc_number')) {
        /**
         * Accepts NULL, throws on invalid value.
         *
         * @param  mixed  $value
         *
         * @return  Number|null
         */
        function to_bc_number(mixed $value): ?Number
        {
            if (!class_exists(Number::class)) {
                throw new \DomainException('Please enable `ext-bcmath` first.');
            }

            if ($value === null) {
                return null;
            }

            if ($value instanceof Number) {
                return $value;
            }

            if (!is_scalar($value) && !$value instanceof \Stringable) {
                throw new \ValueError('Cannot convert ' . get_debug_type($value) . ' to BcMath\Number.');
            }

            $string = (string) $value;

            // Number treats an empty string as 0.
            if ($string === '') {
                throw new \ValueError('Cannot convert an empty value to BcMath\Number.');
            }

            // Number does not accept the scientific notation of floats, expand it.
            if (is_float($value) && preg_match('/^(-?)(\d)\.(\d+)E([+-]\d+)$/', $string, $matches)) {
                [, $sign, $integer, $fraction, $exponent] = (array) $matches;
                $digits = $integer . $fraction;
                $point = 1 + (int) $exponent;

                if ($point <= 0) {
                    $digits = str_repeat('0', 1 - $point) . $digits;
                    $point = 1;
                }

                $digits = str_pad($digits, $point, '0');
                $string = $sign . rtrim(substr($digits, 0, $point) . '.' . substr($digits, $point), '.');
            }

            return new Number($string);
        }
    }

    if (!function_exists('\Windwalker\must_bc_number')) {
        /**
         * Always returns a Number, throws on NULL or invalid value.
         *
         * @param  mixed  $value
         *
         * @return  Number
         */
        function must_bc_number(mixed $value): Number
        {
            return to_bc_number($value)
                ?? throw new \ValueError('Cannot convert NULL to BcMath\Number.');
        }
    }
}
