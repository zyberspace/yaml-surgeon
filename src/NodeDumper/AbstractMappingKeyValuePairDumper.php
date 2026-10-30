<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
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
        DumpOptions $options,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$options->forceRecreate && !$node->wasChanged && $node->yaml !== null) {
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
        $isValueCopied = !$options->forceRecreate && !$value->wasChanged && $value->yaml !== null;
        $isBlockCollection = ($value instanceof YamlMapping || $value instanceof YamlSequence) && $value->data !== [];
        [$properties, $whitespace] = $this->writeNodeProperties($value, $shift);
        $isCommentInFrontOfProperties = $format->isValueCommentInFrontOfProperties && $properties !== '';

        // The comment lines of the value stand in front of the key or behind it, unless the copied value writes them
        $valueLineComment = $value->lineComment;
        if (
            $valueLineComment !== null
            && $isValueCopied
            && !$isCommentInFrontOfProperties
            && $this->isLineCommentInSource($value)
        ) {
            $valueLineComment = null;
        }
        $valueCommentBehindKey = ($format->isValueCommentBehindKey && !$isBlockCollection)
            || $isCommentInFrontOfProperties
            ? $valueLineComment
            : null;
        if ($valueCommentBehindKey !== null) {
            $valueLineComment = null;
        }

        // Behind a "-", the blank lines and the comment lines move the pair to the line below the indicator
        if (
            $column !== 0
            && ($format->blankLinesBefore !== 0 || $node->lineComment !== null || $valueLineComment !== null)
        ) {
            yield "\n";

            $column = 0;
        }

        if ($format->blankLinesBefore !== 0) {
            yield str_repeat("\n", $format->blankLinesBefore);
        }

        foreach ([$node->lineComment, $valueLineComment] as $lineComment) {
            if ($lineComment !== null) {
                yield $this->writeLineComment($lineComment, $indent);
            }
        }

        $line = str_repeat(' ', $indent).$this->writeKey($node, $this->nodeDumpers).$format->whitespaceBeforeColon.':';

        yield $column !== 0 ? ltrim($line, ' ') : $line;

        $valueIndent = $isBlockCollection ? $indent + $value->format->indentation : $indent;

        // A value from a line below the key stays there. A copy writes its own indentation, at the distance it had to
        // its key or "-". A document's root node has no such distance, so a copy of it moves behind the key.
        $isLineBelowKey = str_contains($format->whitespaceAfterColon, "\n");
        $isCopiedFromBelow = !$options->forceRecreate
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
            $format->whitespaceAfterColon === '', $isLineBelowKey => ' ',
            default => $format->whitespaceAfterColon,
        };

        // A comment behind the key ends the line. A block collection or an empty value holds the comment behind the
        // key, so the pair writes it. It stands behind properties on the key's line. When the properties sit on a line
        // below the key, the format records whether the comment stands behind the key or behind the properties.
        $valueTrailingComment = $value->trailingComment !== null
            && ($isBlockCollection || ($value instanceof YamlNull && $value->format->type === NullType::EMPTY))
            ? $value->trailingComment
            : null;
        $isValueCommentBehindProperties = $properties !== ''
            && (!$isLineBelowKey || !$format->isValueTrailingCommentBehindKey);
        $keyLineComments = array_filter([
            $properties === '' || $isLineBelowKey ? $node->trailingComment : null,
            $isValueCommentBehindProperties ? null : $valueTrailingComment,
        ]);
        $propertiesLineComments = array_filter([
            $isLineBelowKey ? null : $node->trailingComment,
            $isValueCommentBehindProperties ? $valueTrailingComment : null,
        ]);
        $isLineEnded = false;
        if ($keyLineComments !== []) {
            foreach ($keyLineComments as $trailingComment) {
                yield $this->writeTrailingComment($trailingComment, \strlen($line));
            }

            $isLineEnded = true;
        }

        // A scalar below a comment takes the step of the mapping around the pair. A pair outside a mapping gets the
        // default.
        $parentStep = $node->parent->format->indentation ?? 2;
        $lineBreakAndIndent = "\n".str_repeat(' ', $indent + $parentStep);

        if ($properties !== '') {
            $written = $whitespaceAfterColon.$properties;
            if ($isCommentInFrontOfProperties && $valueCommentBehindKey !== null) {
                $lastLineBreak = strrpos($whitespaceAfterColon, "\n");
                [$inFront, $indentation] = $lastLineBreak === false
                    ? ["\n", substr($lineBreakAndIndent, 1)]
                    : [
                        substr($whitespaceAfterColon, 0, $lastLineBreak + 1),
                        substr($whitespaceAfterColon, $lastLineBreak + 1),
                    ];
                $written = $inFront.$this->writeLineComment($valueCommentBehindKey, \strlen($indentation))
                    .$indentation.$properties;
                $valueCommentBehindKey = null;
            }

            yield $written;

            $line = array_last(explode("\n", $line.$written));
            $isLineEnded = false;

            if ($propertiesLineComments !== []) {
                foreach ($propertiesLineComments as $trailingComment) {
                    yield $this->writeTrailingComment($trailingComment, \strlen($line));
                }

                $isLineEnded = true;
            }
        }

        // The comment lines of the value continue the line of its properties, or start below the key or below the
        // properties
        $whitespaceBelowComment = $format->whitespaceBeforeValue === ''
            ? substr($lineBreakAndIndent, 1)
            : substr($this->moveIndentation("\n".$format->whitespaceBeforeValue, $shift), 1);
        if ($valueCommentBehindKey !== null) {
            $inFront = match (true) {
                $properties === '' => str_contains($format->whitespaceAfterColon, "\n")
                    ? rtrim($format->whitespaceAfterColon, ' ')
                    : "\n",
                str_contains($whitespace, "\n") => rtrim($whitespace, ' '),
                default => $whitespace === '' ? ' ' : $whitespace,
            };
            $written = $inFront.$this->writeLineComment(
                $valueCommentBehindKey,
                \strlen(array_last(explode("\n", $whitespaceBelowComment))),
            );

            yield $written;

            $line = '';
        }

        // A line break behind the properties stays where the value starts on the next line, or where the format records
        // the whitespace in front of the value. An empty value writes nothing, so it gets no separator.
        $isBelowProperties = $properties !== '' && str_contains($whitespace, "\n");
        $separator = match (true) {
            $valueCommentBehindKey !== null => $whitespaceBelowComment,
            $isLineEnded && !$startsLine => $isLineBelowKey
                ? $whitespaceAfterColon
                : $lineBreakAndIndent,
            $isLineEnded => "\n",
            $properties === '' => $startsLine ? "\n" : $whitespaceAfterColon,
            $startsLine => $isBelowProperties ? $whitespace : "\n",
            $isBelowProperties && $format->whitespaceBeforeValue !== '' => rtrim($whitespace, ' ')
                .substr($this->moveIndentation("\n".$format->whitespaceBeforeValue, $shift), 1),
            default => $isBelowProperties ? ' ' : $whitespace,
        };

        $valueColumn = $startsLine ? 0 : \strlen(array_last(explode("\n", $line.$separator)));
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        $valueChunks = $valueDumper->dump(
            $value,
            $options,
            $valueIndent,
            $valueColumn,
        );
        foreach ($valueChunks as $chunk) {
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
            && $valueTrailingComment === null
            && !(
                $value instanceof YamlString
                && ($value->format->type === StringType::LITERAL || $value->format->type === StringType::FOLDED)
            )
            && !($isValueCopied && $this->isTrailingCommentInSource($value))
        ) {
            yield $this->writeTrailingComment($value->trailingComment, \strlen($line));
        }
    }

    /**
     * Returns the key as it stands in front of the colon, with its tag.
     *
     * @param T $node
     */
    abstract protected function writeKey(YamlNode $node, NodeDumperCollection $nodeDumpers): string;
}
