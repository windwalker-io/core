> Draft: to be merged into the official docs, in the MailBuilder page.

## Bind Variables

Mail content often includes user data, such as a name, a title, or a link. If you concatenate this data into a Markdown
string, characters like `*`, `|` or `[` can break the layout or add unwanted links. The correct way to escape a value
also depends on where it is printed: text, a code block, and a URL all need different handling.

Write a `:name` variable in the message instead, and provide the value with `bind()`:

```php
use Windwalker\Core\Mailer\MailBuilder;

$message->buildBody(
    function (MailBuilder $mail) use ($user, $order) {
        $mail->useMarkdown()
            ->line('Hi **:name**, your order `:no` has been shipped.')
            ->line('[Track your order](https://example.com/track?no=:no)')
            ->primaryButton('View order :no', 'https://example.com/orders/:no')
            ->bind('name', $user->name)
            ->bind('no', $order->no);
    }
);
```

The value is never parsed as Markdown. It is always printed as plain text, even if it contains Markdown or HTML.

Pass an array to bind multiple values at once:

```php
$mail->bind(
    [
        'name' => $user->name,
        'count' => 3,
    ]
);
```

Values can be strings, `Stringable` objects, integers, floats, or `null`, which prints an empty string.

### Where Variables Work

| Method | Variables |
| --- | --- |
| `line()`, `lineAlignCenter()`, `lineAlignEnd()` | Strings, including strings in an array |
| `text()`, `block()` | Yes |
| `button()`, `primaryButton()`, `secondaryButton()`, `dangerButton()` | Text and URL |
| `raw()`, `table()`, `preview()` | No |
| `$attrs` arguments | No |

Variables also work when Markdown is disabled.

### How Values Are Escaped

| Position | Handling |
| --- | --- |
| Text, code, and table cells in Markdown | HTML escaped |
| Attributes, such as a link title or image alt | HTML escaped |
| Part of a URL, such as `https://example.com/?q=:q` | URL encoded, including `/`, `?` and `&` |
| Start of a URL, such as `[Open](:url)` | URL structure is kept, and only invalid characters are encoded |

A variable at the start of a URL can hold a complete URL. If the result uses the `javascript:`, `vbscript:`, `file:` or
`data:` scheme, the URL is replaced with an empty string. Other URLs are not restricted, so validate the host yourself
if a user can provide the whole link.

### Values Are Shared by the Whole Mail

Values are filled in when the builder is converted to a string, so `bind()` can be called before or after the variables
are used. It can also be called on the builder inside a `line()` closure, where it still affects the whole mail.

If the same name is bound more than once, the last value is used everywhere. Use a different name for each item in a
loop:

```php
foreach (array_values($items) as $i => $item) {
    $mail->line("Item: :item$i")
        ->bind("item$i", $item->title);
}
```

::: info
Variables are not filled in yet in the public `$blocks` array, or in the elements returned by `addLine()` and
`addButton()`. Print the builder to get the final HTML.
:::

### Variable Names and Escaping

A name starts with a letter, followed by letters, digits, or underscores, and cannot end with an underscore. Names are
case-sensitive, and are passed to `bind()` without the colon.

Add a backslash to print a variable name as is. Variables without a bound value are also printed as is.

```php
$mail->line('Use \:name to show :name')
    ->bind('name', 'Simon');

// Use :name to show Simon
```

A colon directly after an ASCII letter or digit does not start a variable, so `10:30`, `foo:name` and
`mailto:name@example.com` are not changed. To use a variable after a URL scheme, write two colons:

```php
$mail->line('[Contact us](mailto::email)')
    ->bind('email', 'support@example.com');
```

## Preview Text

Many mail clients show a short preview next to the subject in the inbox. Use `preview()` to set this text separately
from the mail content:

```php
$message->buildBody(
    function (MailBuilder $mail) use ($order) {
        $mail->preview("Order {$order->no} is on its way.")
            ->line('Your order has been shipped.');
    }
);
```

The text is not added to the content. It is passed to the mail layout as `$preview`, which is `null` if not set, so the
layout must print it. Add a hidden element at the beginning of `<body>`:

```blade
<span style="display: none; max-height: 0; overflow: hidden;">{{ $preview ?? '' }}</span>
```

`preview()` accepts plain text only. It does not support Markdown or `:name` variables. The preview is not printed if
you set the layout to `false`, because no layout is rendered.
