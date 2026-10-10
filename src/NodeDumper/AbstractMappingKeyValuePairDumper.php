<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;

/**
 * Dumps the entries of a block mapping, for {@see YamlMappingKeyValuePairDumper} and {@see YamlMappingMergeKeyDumper}.
 *
 * @template T of YamlMappingKeyValuePair|YamlMappingMergeKey
 *
 * @template-implements NodeDumperInterface<T>
 */
abstract class AbstractMappingKeyValuePairDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;
    use WriteNodePropertiesTrait;

    /**
     * @param T $node
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException(
                new \ReflectionClass($this)->getShortName().' requires the node dumper collection to be set.',
            );
        }

        $value = $node->value;
        $format = $node->format;
        $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);
        $isValueCopied = !$forceRecreate && !$value->wasChanged && $value->yaml !== null;

        // The comment lines of the value stand in front of the key, unless the copy of the value writes them
        $valueLineComment = $value->lineComment;
        if ($valueLineComment !== null && $isValueCopied && $this->isLineCommentInSource($value)) {
            $valueLineComment = null;
        }

        // Behind a "-", the blank lines and the comment lines move the pair to the line below the indicator
        if (
            $column !== 0
            && ($format->blankLinesBefore !== '' || $node->lineComment !== null || $valueLineComment !== null)
        ) {
            yield $lineBreak->value;

            $column = 0;
        }

        if ($format->blankLinesBefore !== '') {
            yield $format->blankLinesBefore;
        }

        foreach ([$node->lineComment, $valueLineComment] as $lineComment) {
            if ($lineComment !== null) {
                yield $this->writeLineComment($lineComment, $shift, $lineBreak);
            }
        }

        $line = str_repeat(' ', $indent).$this->writeKey($node, $this->nodeDumpers).$format->whitespaceBeforeColon.':';

        yield $column !== 0 ? ltrim($line, ' ') : $line;

        $isBlockCollection = ($value instanceof YamlMapping || $value instanceof YamlSequence) && $value->data !== [];

        $valueIndent = $indent;
        if ($isBlockCollection) {
            // A collection keeps the step it had under its parent, so a file indented by four spaces stays that way
            $step = 2;
            if (
                $value->yaml !== null
                && (
                    $value->originalParent instanceof YamlMappingKeyValuePair
                    || $value->originalParent instanceof YamlSequenceItem
                )
            ) {
                $step = $this->readSourceIndent($value) - $this->readSourceIndent($value->originalParent);
            }

            $valueIndent = $indent + $step;
        }

        // A value from a line below the key stays there. A copy writes its own indentation, at the distance it had to
        // its key or "-". A document's root node has no such distance, so a copy of it moves behind the key.
        [$properties, $whitespace] = $this->writeNodeProperties($value, $shift);
        $isLineBelowKey = !$isBlockCollection && str_contains($format->whitespaceAfterColon, "\n");
        $isCopiedFromBelow = !$forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null
            && (
                $value->originalParent instanceof YamlMappingKeyValuePair
                || $value->originalParent instanceof YamlSequenceItem
            )
            && $this->isAtLineStart($value->yaml);
        $startsLine = $isBlockCollection || ($isCopiedFromBelow && ($properties !== '' || $isLineBelowKey));
        $whitespaceAfterColon = match (true) {
            $isLineBelowKey && ($properties !== '' || !$isValueCopied) => $this->moveIndentation(
                $format->whitespaceAfterColon,
                $shift,
            ),
            $format->whitespaceAfterColon === '', str_contains($format->whitespaceAfterColon, "\n") => ' ',
            default => $format->whitespaceAfterColon,
        };

        if ($properties !== '') {
            $written = $whitespaceAfterColon.$properties;

            yield $written;

            $line = array_last(explode("\n", $line.$written));
        }

        // A comment behind the key ends the line. A block collection holds the comment behind the key, so the pair
        // writes it.
        $isLineEnded = false;
        foreach ([$node->trailingComment, $isBlockCollection ? $value->trailingComment : null] as $trailingComment) {
            if ($trailingComment !== null) {
                yield $this->writeTrailingComment($trailingComment, \strlen($line), $lineBreak);

                $isLineEnded = true;
            }
        }

        // A line break behind the properties stays only where the value starts on the next line. An empty value
        // writes nothing, so it gets no separator.
        $separator = match (true) {
            $isLineEnded && !$startsLine => $lineBreak->value.str_repeat(' ', $indent + 2),
            $isLineEnded => $lineBreak->value,
            $properties === '' => $startsLine ? $lineBreak->value : $whitespaceAfterColon,
            $startsLine => str_contains($whitespace, "\n") ? $whitespace : $lineBreak->value,
            default => str_contains($whitespace, "\n") ? ' ' : $whitespace,
        };

        $valueColumn = $startsLine ? 0 : \strlen(array_last(explode("\n", $line.$separator)));
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        foreach ($valueDumper->dump($value, $forceRecreate, $lineBreak, $valueIndent, $valueColumn) as $chunk) {
            if ($chunk !== '') {
                $written = $separator.$chunk;

                yield $written;

                $line = array_last(explode("\n", $line.$written));
                $separator = '';
            }
        }

        // A copied value writes its own trailing comment, and a block scalar writes it behind its header
        if (
            $value->trailingComment !== null
            && !$isBlockCollection
            && !(
                $value instanceof YamlString
                && ($value->format->type === StringType::LITERAL || $value->format->type === StringType::FOLDED)
            )
            && !($isValueCopied && $this->isTrailingCommentInSource($value))
        ) {
            yield $this->writeTrailingComment($value->trailingComment, \strlen($line), $lineBreak);
        }
    }

    /**
     * Returns the key as it stands in front of the colon, with its tag.
     *
     * @param T $node
     */
    abstract protected function writeKey(YamlNode $node, NodeDumperCollection $nodeDumpers): string;
}
