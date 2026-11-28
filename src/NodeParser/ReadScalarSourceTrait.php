<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * Reads the text of a scalar that a tag can put in a block scalar, as in `!!float |` over `  1.5`. The block scalar is
 * read by the {@see YamlString} parser of the collection.
 */
trait ReadScalarSourceTrait
{
    use CommentParserTrait;

    protected ?NodeParserCollection $nodeParsers = null;

    public function setNodeParsers(NodeParserCollection $nodeParsers): static
    {
        $this->nodeParsers = $nodeParsers;

        return $this;
    }

    /**
     * Returns the text without the whitespace around it, the comments, and the format of the block scalar the text was
     * written as. The format is null for a scalar on one line.
     *
     * @param array<string, mixed> $options
     *
     * @return array{0: string, 1: null|LineComment, 2: null|TrailingComment, 3: null|StringFormat}
     *
     * @throws ParserException When a block scalar is read without the node parser collection.
     */
    private function readScalarSource(YamlReference $yaml, array $options): array
    {
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml, true);

        if (!\in_array(substr(trim($contentYaml->firstLine ?? ''), 0, 1), ['|', '>'], true)) {
            [$sourceYaml, $trailingComment] = $this->stripScalarComment(
                $contentYaml,
                $this->readFirstLineColumnOption($options),
            );

            return [trim((string) $sourceYaml), $lineComment, $trailingComment, null];
        }

        if ($this->nodeParsers === null) {
            throw new ParserException(\sprintf(
                '%s requires the node parser collection to be set.',
                new \ReflectionClass($this)->getShortName(),
            ));
        }

        $blockScalar = $this->nodeParsers->getParser(YamlString::class)->parse($yaml, options: $options);

        return [
            trim($blockScalar->data),
            $blockScalar->lineComment,
            $blockScalar->trailingComment,
            $blockScalar->format,
        ];
    }
}
