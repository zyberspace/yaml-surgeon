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
     * @param string $blankLinesBehindRootNode The blank lines behind the root node, in front of the closing comment,
     *                                         such as the "\n\n" of `[1, 2]` over two blank lines, or the "\n" of
     *                                         `foo` over a blank line over `# end`. A root block collection holds
     *                                         its own in {@see BlockCollectionFormat::$blankLinesBehindLastEntry}, so
     *                                         they are empty for it. They are also empty when the root node ends the
     *                                         document, or when the closing comment follows it directly.
     */
    public function __construct(
        public string $blankLinesBehindRootNode = '',
    ) {
        $this->guard();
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
     * @throws \InvalidArgumentException On an invalid value. See the withX() method above.
     */
    private function guard(): void
    {
        if (trim($this->blankLinesBehindRootNode) !== '') {
            throw new \InvalidArgumentException('DocumentFormat $blankLinesBehindRootNode must be whitespace only.');
        }

        // The spaces in front of the closing comment belong to its line
        if ($this->blankLinesBehindRootNode !== '' && !str_ends_with($this->blankLinesBehindRootNode, "\n")) {
            throw new \InvalidArgumentException(
                'DocumentFormat $blankLinesBehindRootNode must end in a line break when it is not empty.',
            );
        }
    }
}
