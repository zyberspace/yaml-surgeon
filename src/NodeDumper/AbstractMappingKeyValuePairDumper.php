<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\BlockScalarFormatInterface;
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
    use WriteGapTrait;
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
        $isValueCopied = !$options->forceRecreate && !$value->wasChanged && $value->yaml !== null;
        $isBlockCollection = ($value instanceof YamlMapping || $value instanceof YamlSequence) && $value->data !== [];
        $hasProperties = $value->anchor !== null || $value->tag !== null;
        $properties = $this->writeNodeProperties($value->anchor, $value->tag, $this->writeGap(
            lineBreaks: $format->lineBreaksBetweenProperties,
            spaces: $format->spacesBetweenProperties,
            sameLineSpaces: 1,
            minimumSpaces: 1,
            baseColumn: $indent,
            newLineSpaces: 2,
        ));
        $isCommentInFrontOfProperties = $format->valueCommentPlacement === LineCommentPlacement::IN_FRONT_OF_PROPERTIES
            && $hasProperties;

        // Comment lines in a gap put what follows them on a new line. A comment line holds its own indentation and the
        // blank lines around it, so the gap in front of it ends in its line break. Spaces on record for the same line
        // say nothing about a new line.
        $isValueBelowComment = $value->lineComment !== null
            && !$isBlockCollection
            && match ($format->valueCommentPlacement) {
                LineCommentPlacement::IN_FRONT_OF_ENTRY => false,
                LineCommentPlacement::IN_FRONT_OF_PROPERTIES => !$hasProperties,
                LineCommentPlacement::BEHIND_PROPERTIES => true,
            };
        $lineBreaksInFront = $format->lineBreaksBeforeValue;
        $spacesInFront = $format->spacesBeforeValue;
        $hasCommentInFront = $isValueBelowComment;
        if ($hasProperties) {
            $lineBreaksInFront = $format->lineBreaksBeforeProperties;
            $spacesInFront = $format->spacesBeforeProperties;
            $hasCommentInFront = $isCommentInFrontOfProperties && $value->lineComment !== null;
        }
        if ($lineBreaksInFront === 0 && $hasCommentInFront) {
            $lineBreaksInFront = 1;
            $spacesInFront = null;
        }
        $colonGap = $this->writeGap(
            lineBreaks: $lineBreaksInFront,
            spaces: $spacesInFront,
            sameLineSpaces: 1,
            minimumSpaces: 1,
            baseColumn: $indent,
            newLineSpaces: 2,
        );

        // The comment lines behind the properties continue their line
        $whitespace = $this->writeGap(
            lineBreaks: $format->lineBreaksBeforeValue,
            spaces: $format->spacesBeforeValue,
            sameLineSpaces: 1,
            minimumSpaces: 1,
            baseColumn: $indent,
            newLineSpaces: 2,
        );
        if ($isValueBelowComment && $format->lineBreaksBeforeValue === 0) {
            $whitespace = ' ';
        }
        $valueIndentation = str_repeat(' ', max(0, $indent + ($format->spacesBeforeValue ?? 2)));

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
        $valueCommentBehindKey = null;
        if (
            ($format->valueCommentPlacement !== LineCommentPlacement::IN_FRONT_OF_ENTRY && !$isBlockCollection)
            || $isCommentInFrontOfProperties
        ) {
            $valueCommentBehindKey = $valueLineComment;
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

        $line = str_repeat(' ', $indent).$this->writeKey($node, $this->nodeDumpers)
            .str_repeat(' ', $format->spacesBeforeColon).':';

        yield $column !== 0 ? ltrim($line, ' ') : $line;

        $valueIndent = $isBlockCollection ? $indent + $value->format->indentation : $indent;

        // A copy from a line below a key or a "-" writes its own indentation, at the distance it had there. Any other
        // value takes the gap on record.
        $isLineBelowKey = str_contains($colonGap, "\n");
        $isCopiedFromBelow = !$options->forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null
            && (
                $value->originalParent instanceof YamlMappingKeyValuePair
                || $value->originalParent instanceof YamlSequenceItem
            )
            && $this->isAtLineStart($value->yaml);
        $startsLine = $isBlockCollection || ($isCopiedFromBelow && ($properties !== '' || $isLineBelowKey));

        // A comment behind the key ends the line. A block collection or an empty value holds the comment behind the
        // key, so the pair writes it. It stands behind properties on the key's line. When the properties sit on a line
        // below the key, the format records whether the comment stands behind the key or behind the properties.
        $valueTrailingComment = null;
        if (
            $value->trailingComment !== null
            && ($isBlockCollection || ($value instanceof YamlNull && $value->format->type === NullType::EMPTY))
        ) {
            $valueTrailingComment = $value->trailingComment;
        }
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

        $lineBreakAndIndent = "\n".str_repeat(' ', $indent + 2);

        if ($properties !== '') {
            $written = $colonGap.$properties;
            if ($isCommentInFrontOfProperties && $valueCommentBehindKey !== null) {
                // Comment lines put the properties on a new line, so this whitespace holds a line break
                $inFront = rtrim($colonGap, ' ');
                $indentation = substr($colonGap, \strlen($inFront));
                $written = $inFront
                    .$this->writeLineComment($valueCommentBehindKey, \strlen($indentation))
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
        $whitespaceBelowComment = $valueIndentation;
        if ($valueCommentBehindKey !== null) {
            $inFront = match (true) {
                $properties === '' => rtrim($colonGap, ' '),
                str_contains($whitespace, "\n") => rtrim($whitespace, ' '),
                default => $whitespace,
            };
            $written = $inFront.$this->writeLineComment(
                $valueCommentBehindKey,
                \strlen(array_last(explode("\n", $whitespaceBelowComment))),
            );

            yield $written;

            $line = '';
        }

        // A value that starts a line writes its own indentation. An empty value writes nothing, so it gets no
        // separator.
        $separator = match (true) {
            $valueCommentBehindKey !== null => $whitespaceBelowComment,
            $isLineEnded && !$startsLine && $isLineBelowKey => $colonGap,
            $isLineEnded && !$startsLine => $lineBreakAndIndent,
            $startsLine => "\n",
            $properties === '' => $colonGap,
            default => $whitespace,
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
        $trailingComment = $value->trailingComment;
        if (
            $trailingComment !== null
            && $valueTrailingComment === null
            && !(
                $value instanceof YamlString
                && ($value->format->type === StringType::LITERAL || $value->format->type === StringType::FOLDED)
            )
            && !($value->format instanceof BlockScalarFormatInterface && $value->format->blockScalar !== null)
            && !($isValueCopied && $this->isTrailingCommentInSource($value))
        ) {
            yield $this->writeTrailingComment($trailingComment, \strlen($line));
        }
    }

    /**
     * Returns the key as it stands in front of the colon, with its tag.
     *
     * @param T $node
     */
    abstract protected function writeKey(YamlNode $node, NodeDumperCollection $nodeDumpers): string;
}
