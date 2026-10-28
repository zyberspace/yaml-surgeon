<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlDocument;

/**
 * Records how a {@see YamlDocument} was spaced, so that an edited document dumps back the way it was written.
 */
class DocumentFormat
{
    /**
     * The blank lines above the `---` line, in front of its line comment, such as the "\n" of a blank line over `---`,
     * or of a blank line over `# c` over `---`. Above the first directive they belong to the directive.
     */
    public private(set) string $blankLinesBeforeStartMarker = '';

    /**
     * The spaces between `---` and a root node on the same line, such as the " " of `--- foo` or the "   " of
     * `---   !t foo`. It is empty when the root node starts on a line below.
     */
    public private(set) string $whitespaceBehindStartMarker = '';

    /**
     * The whitespace between the `---` line and the root node, its properties or its comment lines, such as the "  "
     * of `---` over `  foo`, or the "\n" of a blank line over `foo`. Without a `---` line it is the whitespace at the
     * start of the document. In front of comment lines it holds no blank lines, because the comment lines hold the
     * blank lines in front of them and their own indentation. It is empty there, unless properties follow the comment
     * lines. Then it holds the indentation of the properties' line, as the "  " of `---` over `# c` over `  !t` over
     * `  foo`. In front of a root block collection without properties it holds no blank lines, because those belong to
     * its first entry.
     */
    public private(set) string $whitespaceAfterHeader = '';

    /**
     * The whitespace in front of a root node that starts a line of its own below its properties or its comment lines,
     * such as the "  " of `--- !t` over `  foo`. Below the properties it holds the blank lines too, as the "\n  " of
     * `--- !t` over a blank line over `  foo`. Comment lines keep the blank lines behind them. For a root block
     * collection it is the indentation of its entries.
     */
    public private(set) string $whitespaceBeforeRootNode = '';

    /**
     * Whether the comment lines of the root node stand in front of its properties, as the `# c` of `# c` over `!t` over
     * `a: 1`. Otherwise they stand behind the properties, as in `--- !t` over `# c` over `foo`.
     */
    public private(set) bool $isRootNodeCommentInFrontOfProperties = false;

    /**
     * The blank lines behind the root node, in front of the closing comment, such as the "\n\n" of `[1, 2]` over two
     * blank lines, or the "\n" of `a: 1` over a blank line over `# end`. They are empty when the root node ends the
     * document, or when the closing comment follows it directly.
     */
    public private(set) string $blankLinesBehindRootNode = '';

    /**
     * The blank lines behind the `...` line, in front of its closing comment, such as the "\n" of `...` over a blank
     * line, or of `...` over a blank line over `# c`.
     */
    public private(set) string $blankLinesBehindEndMarker = '';

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace, or is not empty and does
     *                                   not end in a line break.
     */
    public function withBlankLinesBeforeStartMarker(string $blankLinesBeforeStartMarker): self
    {
        $format = clone ($this, ['blankLinesBeforeStartMarker' => $blankLinesBeforeStartMarker]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides spaces.
     */
    public function withWhitespaceBehindStartMarker(string $whitespaceBehindStartMarker): self
    {
        $format = clone ($this, ['whitespaceBehindStartMarker' => $whitespaceBehindStartMarker]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceAfterHeader(string $whitespaceAfterHeader): self
    {
        $format = clone ($this, ['whitespaceAfterHeader' => $whitespaceAfterHeader]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceBeforeRootNode(string $whitespaceBeforeRootNode): self
    {
        $format = clone ($this, ['whitespaceBeforeRootNode' => $whitespaceBeforeRootNode]);
        $format->guard();

        return $format;
    }

    public function withIsRootNodeCommentInFrontOfProperties(bool $isRootNodeCommentInFrontOfProperties): self
    {
        return clone ($this, ['isRootNodeCommentInFrontOfProperties' => $isRootNodeCommentInFrontOfProperties]);
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace, or is not empty and does
     *                                   not end in a line break.
     */
    public function withBlankLinesBehindRootNode(string $blankLinesBehindRootNode): self
    {
        $format = clone ($this, ['blankLinesBehindRootNode' => $blankLinesBehindRootNode]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace, or is not empty and does
     *                                   not end in a line break.
     */
    public function withBlankLinesBehindEndMarker(string $blankLinesBehindEndMarker): self
    {
        $format = clone ($this, ['blankLinesBehindEndMarker' => $blankLinesBehindEndMarker]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
     */
    private function guard(): void
    {
        if (trim($this->whitespaceBehindStartMarker, ' ') !== '') {
            throw new \InvalidArgumentException('DocumentFormat $whitespaceBehindStartMarker must be spaces only.');
        }

        $spacing = [
            'whitespaceAfterHeader' => $this->whitespaceAfterHeader,
            'whitespaceBeforeRootNode' => $this->whitespaceBeforeRootNode,
        ];
        foreach ($spacing as $name => $value) {
            if (trim($value) !== '') {
                throw new \InvalidArgumentException(\sprintf('DocumentFormat $%s must be whitespace only.', $name));
            }
        }

        // The spaces in front of the line that follows belong to that line
        $blankLines = [
            'blankLinesBeforeStartMarker' => $this->blankLinesBeforeStartMarker,
            'blankLinesBehindRootNode' => $this->blankLinesBehindRootNode,
            'blankLinesBehindEndMarker' => $this->blankLinesBehindEndMarker,
        ];
        foreach ($blankLines as $name => $value) {
            if (trim($value) !== '') {
                throw new \InvalidArgumentException(\sprintf('DocumentFormat $%s must be whitespace only.', $name));
            }

            if ($value !== '' && !str_ends_with($value, "\n")) {
                throw new \InvalidArgumentException(\sprintf(
                    'DocumentFormat $%s must end in a line break when it is not empty.',
                    $name,
                ));
            }
        }
    }
}
