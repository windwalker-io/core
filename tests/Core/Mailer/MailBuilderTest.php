<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\Mailer;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Windwalker\Core\Mailer\MailBuilder;
use Windwalker\DOM\HTMLElement;
use Windwalker\Html\Grid\Grid;

#[CoversClass(MailBuilder::class)]
class MailBuilderTest extends TestCase
{
    #[Test]
    public function lineAddsParagraphBlock(): void
    {
        $builder = new MailBuilder();

        $builder->line('Hello World');

        self::assertCount(1, $builder->blocks);
        self::assertStringContainsString('Hello World', (string) $builder);
        self::assertStringContainsString('<p', (string) $builder);
    }

    #[Test]
    public function lineAlignCenterAddsAlignClass(): void
    {
        $builder = new MailBuilder();

        $builder->lineAlignCenter('Center');

        self::assertStringContainsString('text-center align-center', (string) $builder);
    }

    #[Test]
    public function lineAlignEndAddsAlignClass(): void
    {
        $builder = new MailBuilder();

        $builder->lineAlignEnd('End');

        self::assertStringContainsString('text-right align-right', (string) $builder);
    }

    #[Test]
    public function previewSetsPreviewText(): void
    {
        $builder = new MailBuilder();

        self::assertSame($builder, $builder->preview('Welcome back'));
        self::assertSame('Welcome back', $builder->preview);
    }

    #[Test]
    public function addLineThrowsExceptionIfAlreadyInline(): void
    {
        $builder = new MailBuilder(inline: true);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('You cannot add more line in a line.');

        $builder->addLine('foo', []);
    }

    #[Test]
    public function addLineAcceptsClosureAsSubBuilder(): void
    {
        $builder = new MailBuilder();

        $element = $builder->addLine(
            function (MailBuilder $sub) {
                $sub->text('one');
                $sub->text('two');

                return $sub;
            },
            []
        );

        self::assertInstanceOf(HTMLElement::class, $element);
        self::assertStringContainsString('one', (string) $element);
        self::assertStringContainsString('two', (string) $element);
    }

    #[Test]
    public function addLineAcceptsArrayOfElements(): void
    {
        $builder = new MailBuilder();

        $element = $builder->addLine(['one', 'two'], []);

        self::assertStringContainsString('one', (string) $element);
        self::assertStringContainsString('two', (string) $element);
    }

    #[Test]
    public function emptyLineAddsGivenCountOfBlankLines(): void
    {
        $builder = new MailBuilder();

        $builder->emptyLine(2);

        self::assertCount(2, $builder->blocks);
    }

    #[Test]
    public function linebreakAddsLineWrapperWhenNotInline(): void
    {
        $builder = new MailBuilder();

        $builder->linebreak();

        self::assertCount(1, $builder->blocks);
        self::assertStringContainsString('<br', (string) $builder);
    }

    #[Test]
    public function linebreakAddsBrTagsDirectlyWhenInline(): void
    {
        $builder = new MailBuilder(inline: true);

        $builder->linebreak(2);

        self::assertCount(2, $builder->blocks);
        self::assertStringContainsString('<br', (string) $builder);
    }

    #[Test]
    public function buttonAddsLinkWithoutExtraClass(): void
    {
        $builder = new MailBuilder();

        $builder->button('Click', 'https://example.com');

        $html = (string) $builder;

        self::assertStringContainsString('Click', $html);
        self::assertStringContainsString('href="https://example.com"', $html);
        self::assertStringContainsString('btn', $html);
    }

    #[Test]
    public function primaryButtonAddsPrimaryClass(): void
    {
        $builder = new MailBuilder();

        $builder->primaryButton('Click', 'https://example.com');

        self::assertStringContainsString('btn-primary', (string) $builder);
    }

    #[Test]
    public function secondaryButtonAddsSecondaryClass(): void
    {
        $builder = new MailBuilder();

        $builder->secondaryButton('Click', 'https://example.com');

        self::assertStringContainsString('btn-secondary', (string) $builder);
    }

    #[Test]
    public function dangerButtonAddsDangerClass(): void
    {
        $builder = new MailBuilder();

        $builder->dangerButton('Click', 'https://example.com');

        self::assertStringContainsString('btn-danger', (string) $builder);
    }

    #[Test]
    public function addButtonReturnsLinkElementWhenInline(): void
    {
        $builder = new MailBuilder(inline: true);

        $link = $builder->addButton('Click', 'https://example.com');

        self::assertInstanceOf(HTMLElement::class, $link);
        self::assertStringContainsString('Click', (string) $link);
    }

    #[Test]
    public function tableBuildsGridFromArrayRows(): void
    {
        $builder = new MailBuilder();

        $builder->table(
            [
                ['name' => 'Name', 'age' => 'Age'],
                ['name' => 'Foo', 'age' => '18'],
            ]
        );

        $html = (string) $builder;

        self::assertStringContainsString('Name', $html);
        self::assertStringContainsString('Foo', $html);
        self::assertStringContainsString('18', $html);
    }

    #[Test]
    public function tableAcceptsGridClosure(): void
    {
        $builder = new MailBuilder();

        $builder->table(
            function (Grid $grid) {
                $grid->addColumn('name');
                $grid->addRow();
                $grid->setRowCell('name', 'Foo');

                return $grid;
            }
        );

        self::assertStringContainsString('Foo', (string) $builder);
    }

    #[Test]
    public function tableAcceptsGridInstanceDirectly(): void
    {
        $grid = new Grid();
        $grid->addRow();
        $grid->setRowCell('name', 'Foo');

        $builder = new MailBuilder();

        $builder->table($grid);

        self::assertSame($grid, $builder->blocks[0]);
    }

    #[Test]
    public function tableThrowsExceptionWhenInline(): void
    {
        $builder = new MailBuilder(inline: true);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('You cannot add table in a line.');

        $builder->table([]);
    }

    #[Test]
    public function blockRendersMultilineGitHubFlavoredMarkdownSafely(): void
    {
        $builder = new MailBuilder();

        $builder->block(
            "~~removed~~\n\n| Name |\n| --- |\n| Earth |\n\n[unsafe](javascript:alert(1))\n\n<script>alert(1)</script>"
        );

        $html = (string) $builder;

        self::assertStringContainsString('<del>removed</del>', $html);
        self::assertStringContainsString('<table>', $html);
        self::assertStringNotContainsString('href="javascript:', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
    }

    #[Test]
    public function blockThrowsExceptionWhenInline(): void
    {
        $builder = new MailBuilder(inline: true);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('You cannot add block in a line.');

        $builder->block("one\n\ntwo");
    }

    #[Test]
    public function textAddsLineWhenNotInline(): void
    {
        $builder = new MailBuilder();

        $builder->text('Hello');

        self::assertCount(1, $builder->blocks);
        self::assertStringContainsString('<p', (string) $builder);
        self::assertStringContainsString('Hello', (string) $builder);
    }

    #[Test]
    public function textAddsRawTextWhenInline(): void
    {
        $builder = new MailBuilder(inline: true);

        $builder->text('Hello');

        self::assertSame(['Hello'], $builder->blocks);
    }

    #[Test]
    public function textEscapesHtmlWhenInline(): void
    {
        $builder = new MailBuilder(inline: true);

        $builder->text('<script>alert("x")</script>');

        self::assertSame(['&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;'], $builder->blocks);
        self::assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', (string) $builder);
    }

    #[Test]
    public function rawAddsRawContentDirectly(): void
    {
        $builder = new MailBuilder();

        $builder->raw('<hr>');

        self::assertSame(['<hr>'], $builder->blocks);
        self::assertStringContainsString('<hr>', (string) $builder);
    }

    #[Test]
    public function tryRenderMarkdownKeepsPlainTextWhenMarkdownDisabled(): void
    {
        $builder = new MailBuilder(inline: true);

        $builder->text('**bold**');

        self::assertSame(['**bold**'], $builder->blocks);
    }

    #[Test]
    public function textRendersGitHubFlavoredMarkdownInlineSafely(): void
    {
        $builder = new MailBuilder(markdown: true, inline: true);

        $builder->text('~~removed~~ <script>alert(1)</script>');

        self::assertSame(
            ['<del>removed</del> &lt;script&gt;alert(1)&lt;/script&gt;'],
            $builder->blocks
        );
    }

    #[Test]
    public function toStringImplodesBlocksWithNewline(): void
    {
        $builder = new MailBuilder(inline: true);

        $builder->raw('foo');
        $builder->raw('bar');

        self::assertSame("foo\nbar", (string) $builder);
    }

    #[Test]
    public function useMarkdownTogglesFlag(): void
    {
        $builder = new MailBuilder();

        $builder->useMarkdown();

        self::assertTrue($builder->markdown);

        $builder->useMarkdown(false);

        self::assertFalse($builder->markdown);
    }

    #[Test]
    public function bindEscapesValuesInMarkdownText(): void
    {
        $builder = new MailBuilder(markdown: true);

        $builder->line('Hi **:name**, _:name_ `:name`')
            ->line(fn(MailBuilder $sub) => $sub->text('Sub :name'))
            ->block("# :name\n\n| A |\n| --- |\n| :name |")
            ->bind('name', '**x** | <b>"');

        $value = '**x** | &lt;b&gt;&quot;';
        $html = (string) $builder;

        self::assertStringContainsString(
            "Hi <strong>$value</strong>, <em>$value</em> <code>$value</code>",
            $html
        );
        self::assertStringContainsString("Sub $value", $html);
        self::assertStringContainsString("<h1>$value</h1>", $html);
        self::assertStringContainsString("<td>$value</td>", $html);
    }

    #[Test]
    public function bindWorksWithoutMarkdownAndBeforeUse(): void
    {
        $builder = new MailBuilder();

        $builder->bind(['name' => '<b>', 'count' => 3])
            ->line('**:name** \:name \\\\:count')
            ->line(fn(MailBuilder $sub) => $sub->text(':count')->bind('name', '<i>'));

        self::assertSame("<p>**&lt;i&gt;** :name \\3</p>\n<p>3</p>", (string) $builder);
    }

    #[Test]
    public function bindEncodesValuesInUrlsAndAttributes(): void
    {
        $builder = new MailBuilder(markdown: true);

        $builder->line('[a](https://a.com/?q=:q&b=1 ":q") [b](:url) [c](mailto::email)')
            ->button('Go :q', 'https://a.com/:q')
            ->bind(
                [
                    'q' => 'a&b="/ c',
                    'url' => 'https://b.com/x?y=1&z="2"#h',
                    'email' => 'foo@b.com?bcc=x',
                ]
            );

        $html = (string) $builder;

        self::assertStringContainsString(
            'href="https://a.com/?q=a%26b%3D%22%2F%20c&amp;b=1" title="a&amp;b=&quot;/ c"',
            $html
        );
        self::assertStringContainsString('href="https://b.com/x?y=1&amp;z=%222%22#h"', $html);
        self::assertStringContainsString('href="mailto:foo@b.com%3Fbcc%3Dx"', $html);
        self::assertStringContainsString('href="https://a.com/a%26b%3D%22%2F%20c"', $html);
        self::assertStringContainsString('Go a&amp;b=&quot;/ c</a>', $html);
    }

    #[Test]
    public function bindRemovesUnsafeUrls(): void
    {
        $builder = new MailBuilder(markdown: true);

        $builder->line('[a](:url) [b](:scheme\:alert)')
            ->button('Go', ':url')
            ->bind(['url' => 'JavaScript:alert(1)', 'scheme' => 'javascript']);

        $html = (string) $builder;

        self::assertStringNotContainsStringIgnoringCase('javascript:', $html);
        self::assertSame(3, substr_count($html, 'href=""'));
    }

    #[Test]
    public function escapedAndUnboundVariablesAreKept(): void
    {
        $builder = new MailBuilder(markdown: true);

        $builder->line('\:name `\:name` foo\:name \\\\:name :other 10:30 foo:name <mailto:name@b.com>')
            ->raw('<i>:name</i>')
            ->bind('name', ':other');

        self::assertSame(
            '<p>:name <code>:name</code> foo:name \:other :other 10:30 foo:name '
            . "<a href=\"mailto:name@b.com\">mailto:name@b.com</a></p>\n<i>:name</i>",
            (string) $builder
        );
    }
}
