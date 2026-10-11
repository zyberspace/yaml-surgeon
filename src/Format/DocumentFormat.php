<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlDocument;

/**
 * Records how a {@see YamlDocument} was spaced, so that an edited document dumps back the way it was written.
 */
readonly class DocumentFormat
{
    /**
     * @param string $whitespaceAfterHeader    The whitespace between the header and the root node, its properties or
     *                                         its comment lines, such as the "  " of `---` over `  foo`, or the "\n" of
     *                                         a blank line over `foo`. A comment behind a bare `---` ends the marker's
     *                                         line, so the whitespace then starts behind that comment, as the "\n" of
     *                                         `--- # c` over `!t` over `a: 1`. It is empty in front of comment lines,
     *                                         because they hold the blank lines in front of them and their own
     *                                         indentation. In front of a root block collection without properties it
     *                                         holds no blank lines, because those belong to its first entry.
     * @param string $whitespaceBeforeRootNode The whitespace in front of a root node that starts a line of its own
     *                                         below its properties or its comment lines, such as the "  " of `--- !t`
     *                                         over `  foo`. Below the properties it holds the blank lines too, as the
     *                                         "\n  " of `--- !t` over a blank line over `  foo`. Comment lines keep
     *                                         the blank lines behind them. For a root block collection it is the
     *                                         indentation of its entries.
     * @param string $blankLinesBehindRootNode The blank lines behind the root node, in front of the closing comment,
     *                                         such as the "\n\n" of `[1, 2]` over two blank lines, or the "\n" of
     *                                         `foo` over a blank line over `# end`. A root block collection holds
     *                                         its own in {@see BlockCollectionFormat::$blankLinesBehindLastEntry}, so
     *                                         they are empty for it. They are also empty when the root node ends the
     *                                         document, or when the closing comment follows it directly.
     */
    public function __construct(
        public string $whitespaceAfterHeader = '',
        public string $whitespaceBeforeRootNode = '',
        public string $blankLinesBehindRootNode = '',
    ) {
        $this->guard();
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
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
     */
    private function guard(): void
    {
        $spacing = [
            'whitespaceAfterHeader' => $this->whitespaceAfterHeader,
            'whitespaceBeforeRootNode' => $this->whitespaceBeforeRootNode,
            'blankLinesBehindRootNode' => $this->blankLinesBehindRootNode,
        ];
        foreach ($spacing as $name => $value) {
            if (trim($value) !== '') {
                throw new \InvalidArgumentException(\sprintf('DocumentFormat $%s must be whitespace only.', $name));
            }
        }

        // The spaces in front of the closing comment belong to its line
        if ($this->blankLinesBehindRootNode !== '' && !str_ends_with($this->blankLinesBehindRootNode, "\n")) {
            throw new \InvalidArgumentException(
                'DocumentFormat $blankLinesBehindRootNode must end in a line break when it is not empty.',
            );
        }
    }
}
