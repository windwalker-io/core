> Draft: to be merged into the official docs.

## BcMath and Big Number Values

Windwalker Core can generate entity properties as PHP's native `BcMath\Number`, and provides helpers to convert
values to `BcMath\Number`, `BigInteger` or `BigDecimal`.

Use `BcMath\Number` if you want precise arithmetic with native operators, without installing `brick/math`.

```php
use function Windwalker\to_bc_number;

$total = to_bc_number('19.99') + to_bc_number('0.01'); // "20.00"
```

It requires the `bcmath` PHP extension.

### Generating `BcMath\Number` Entity Properties

`BcNumberEntityMemberSubscriber` makes `build:entity` generate `bigint` and `decimal` columns as
`BcMath\Number`. Register it in `etc/app/console.config.php`:

```php
use Windwalker\Core\Generator\Subscriber\BcNumberEntityMemberSubscriber;

// ...

    'listeners' => [
        BcNumberEntityMemberSubscriber::class,
    ],
```

Then generate the properties and hooks:

```shell
php windwalker build:entity Order --props --hooks
```

A nullable `bigint` column and a `decimal(12,2)` column become:

```php
#[BcNumberCast(nullable: true)]
public ?Number $points = null {
    set(Number|string|float|int|null $value) => $this->points = \Windwalker\to_bc_number($value);
}

#[BcNumberCast]
public Number $amount {
    set(Number|string|float|int|null $value) => $this->amount = \Windwalker\to_bc_number($value)?->round(2, \RoundingMode::HalfAwayFromZero);
}
```

A non-nullable property such as `$amount` does not accept `null`, assigning it throws a `TypeError`.

`Windwalker\Core\ORM\Cast\BcNumberCast` converts database values (including floats) to `Number`, and stores them as
strings. You can also add it to properties by hand, with `nullable: true` to turn empty strings into `null`.
Do not use `Cast(Number::class)`, it fails on float values and `Number` instances.

Windwalker Core registers this attribute for its database connections. If you create an ORM instance yourself,
register it first, otherwise the attribute is silently ignored:

```php
use Windwalker\Attributes\AttributeType;

$orm->getAttributesResolver()->registerAttribute(BcNumberCast::class, AttributeType::PROPERTIES);
```

> This subscriber replaces `BigIntegerEntityMemberSubscriber` and `BigDecimalEntityMemberSubscriber`.
> Do not register it together with them.

### Subscriber Options

| Option                | Default                           | Description                                                  |
|-----------------------|-----------------------------------|--------------------------------------------------------------|
| `defaultScale`        | `4`                               | Scale for `decimal` columns which do not report one.         |
| `defaultRoundingMode` | `\RoundingMode::HalfAwayFromZero` | Rounding mode used by the `decimal` set hooks.               |
| `supports`            | `['bigint', 'decimal']`           | Column data types, or a `fn(Column $column): bool` callback. |

To change the options, register a DI definition instead of the class name:

```php
use Windwalker\Core\Generator\Subscriber\BcNumberEntityMemberSubscriber;

use function Windwalker\DI\create;

// ...

    'listeners' => [
        create(
            BcNumberEntityMemberSubscriber::class,
            defaultScale: 2,
            supports: ['bigint', 'decimal', 'int'],
        ),
    ],
```

Use a callback to select columns by other conditions:

```php
use Windwalker\Database\Schema\Ddl\Column;

// ...

        create(
            BcNumberEntityMemberSubscriber::class,
            supports: fn(Column $column): bool => $column->getDataType() === 'decimal'
                || ($column->getDataType() === 'bigint' && $column->getColumnName() !== 'id'),
        ),
```

- The callback replaces the default type list, so check the data type inside it.
- Only `decimal` columns are rounded.
- Pass a method as a first-class callable (`$object->method(...)`), an array is treated as a type list.

### Conversion Helpers

All helpers are in the `Windwalker` namespace. Each number type has three levels:

| Prefix  | `null` input | Invalid input  | Return type |
|---------|--------------|----------------|-------------|
| `try_`  | `null`       | `null`         | Nullable    |
| `to_`   | `null`       | Throws         | Nullable    |
| `must_` | Throws       | Throws         | Non-null    |

| Type            | Functions                                                   | Requires     |
|-----------------|-------------------------------------------------------------|--------------|
| `BcMath\Number` | `try_bc_number()`, `to_bc_number()`, `must_bc_number()`     | `ext-bcmath` |
| `BigInteger`    | `try_big_integer()`, `to_big_integer()`, `must_big_integer()` | `brick/math` |
| `BigDecimal`    | `try_big_decimal()`, `to_big_decimal()`, `must_big_decimal()` | `brick/math` |

```php
use function Windwalker\must_big_integer;
use function Windwalker\to_bc_number;
use function Windwalker\to_big_decimal;
use function Windwalker\try_bc_number;

try_bc_number('abc'); // null
to_bc_number(null);   // null
to_bc_number(5.5E-17); // "0.000000000000000055"

must_big_integer('18446744073709551615'); // BigInteger
to_big_decimal('2.345', 2);               // "2.35"
```

The `BigDecimal` helpers accept `$scale` (default `4`) and `$roundingMode` (default `RoundingMode::HalfUp` from
`Brick\Math`). The `bc_number` helpers keep the input scale, call `round()` if you need to limit it.

Behaviors to note:

- An empty string is invalid. (`new Number('')` would silently produce `0`.)
- `try_bc_number()` and `try_big_integer()` also return `null` when the required extension or package is missing.
- `to_bc_number()` does not accept strings in scientific notation such as `'1e5'`, only floats.

### Migrating from `try_big_integer()` and `try_big_decimal()`

These functions used to throw on invalid values, now they return `null`. Replace them with `to_big_integer()` and
`to_big_decimal()` to keep the old behavior, including in set hooks which were generated before:

```php
// Before
set(BigInteger|string|float|int|null $value) => $this->total = \Windwalker\try_big_integer($value);

// After
set(BigInteger|string|float|int|null $value) => $this->total = \Windwalker\to_big_integer($value);
```
