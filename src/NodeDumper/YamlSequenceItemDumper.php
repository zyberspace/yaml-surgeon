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
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;

/**
 * @template-implements NodeDumperInterface<YamlSequenceItem>
 */
class YamlSequenceItemDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;
    use WriteGapTrait;
    use WriteNodePropertiesTrait;

    public function willDump(): string
    {
        return YamlSequenceItem::class;
    }

    /**
     * @param YamlSequenceItem $node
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
            throw new DumperException('YamlSequenceItemDumper requires the node dumper collection to be set.');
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
        $isCommentInFrontOfProperties = $hasProperties
            && $format->valueCommentPlacement === LineCommentPlacement::IN_FRONT_OF_PROPERTIES;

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
        $indicatorGap = $this->writeGap(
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

        // The value's comment lines stand in front of the indicator or behind it, unless the copied value writes them
        $valueLineComment = $value->lineComment;
        if (
            $valueLineComment !== null
            && $isValueCopied
            && !$isCommentInFrontOfProperties
            && $this->isLineCommentInSource($value)
        ) {
            $valueLineComment = null;
        }
        $valueCommentBehindIndicator = null;
        if (
            ($format->valueCommentPlacement !== LineCommentPlacement::IN_FRONT_OF_ENTRY && !$isBlockCollection)
            || $isCommentInFrontOfProperties
        ) {
            $valueCommentBehindIndicator = $valueLineComment;
            $valueLineComment = null;
        }

        // Behind another "-", the blank lines and the comment lines move the item to the line below that indicator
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

        $line = str_repeat(' ', $indent).'-';

        yield $column !== 0 ? '-' : $line;

        // A collection or any other value from a line below the indicator stays there. A copy writes its own
        // indentation, at the distance it had to its key or "-". A document's root node has no such distance, so a
        // copy of it moves behind the indicator.
        $isLineBelowIndicator = str_contains($indicatorGap, "\n");
        $isCopiedFromBelow = !$options->forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null
            && (
                $value->originalParent instanceof YamlMappingKeyValuePair
                || $value->originalParent instanceof YamlSequenceItem
            )
            && $this->isAtLineStart($value->yaml);
        $startsLine = ($isBlockCollection && $value->yaml !== null && $this->isAtLineStart($value->yaml))
            || ($isCopiedFromBelow && ($properties !== '' || $isLineBelowIndicator));

        // A comment behind the indicator ends the line. A block collection or an empty value holds the comment behind
        // the indicator, so the item writes it, and a collection starts on the next line. The comment stands behind
        // properties on the indicator's line. When the properties sit on a line below the "-", the format records
        // whether the comment stands behind the "-" or behind the properties.
        $valueTrailingComment = null;
        if (
            $value->trailingComment !== null
            && ($isBlockCollection || ($value instanceof YamlNull && $value->format->type === NullType::EMPTY))
        ) {
            $valueTrailingComment = $value->trailingComment;
        }
        $isValueCommentBehindProperties = $properties !== ''
            && (!$isLineBelowIndicator || !$format->isValueTrailingCommentBehindIndicator);
        $indicatorLineComments = array_filter([
            $properties === '' || $isLineBelowIndicator ? $node->trailingComment : null,
            $isValueCommentBehindProperties ? null : $valueTrailingComment,
        ]);
        $propertiesLineComments = array_filter([
            $isLineBelowIndicator ? null : $node->trailingComment,
            $isValueCommentBehindProperties ? $valueTrailingComment : null,
        ]);
        $isLineEnded = false;
        if ($indicatorLineComments !== []) {
            foreach ($indicatorLineComments as $trailingComment) {
                yield $this->writeTrailingComment($trailingComment, \strlen($line));
            }

            $isLineEnded = true;
            $startsLine = $startsLine || $isBlockCollection;
        }

        $lineBreakAndIndent = "\n".str_repeat(' ', $indent + 2);

        if ($properties !== '') {
            if ($isCommentInFrontOfProperties && $valueCommentBehindIndicator !== null) {
                // Comment lines put the properties on a new line, so this whitespace holds a line break
                $inFront = rtrim($indicatorGap, ' ');
                $indicatorGap = substr($indicatorGap, \strlen($inFront));

                yield $inFront.$this->writeLineComment(
                    $valueCommentBehindIndicator,
                    \strlen($indicatorGap),
                );

                $line = '';
                $valueCommentBehindIndicator = null;
            }

            $properties = $indicatorGap.$properties;

            yield $properties;

            $line = array_last(explode("\n", $line.$properties));
            $isLineEnded = false;

            if ($propertiesLineComments !== []) {
                foreach ($propertiesLineComments as $trailingComment) {
                    yield $this->writeTrailingComment($trailingComment, \strlen($line));
                }

                $isLineEnded = true;
                $startsLine = $startsLine || $isBlockCollection;
            }
        }

        // The comment lines of the value continue the line of its properties, or start below the indicator or below
        // the properties
        $whitespaceBelowComment = str_repeat(' ', max(0, $indent + ($format->spacesBeforeValue ?? 2)));
        if ($valueCommentBehindIndicator !== null) {
            $inFront = match (true) {
                $properties === '' => rtrim($indicatorGap, ' '),
                str_contains($whitespace, "\n") => rtrim($whitespace, ' '),
                default => $whitespace,
            };
            $written = $inFront.$this->writeLineComment(
                $valueCommentBehindIndicator,
                \strlen(array_last(explode("\n", $whitespaceBelowComment))),
            );

            yield $written;

            $line = '';
        }

        // A value that starts a line writes its own indentation
        $valueIndent = $indent;
        $separator = match (true) {
            $valueCommentBehindIndicator !== null => $whitespaceBelowComment,
            $isLineEnded && !$startsLine && $isLineBelowIndicator => $indicatorGap,
            $isLineEnded && !$startsLine => $lineBreakAndIndent,
            $startsLine => "\n",
            $properties === '' => $indicatorGap,
            default => $whitespace,
        };
        if ($isBlockCollection) {
            $step = $value->format->indentation;

            // A sequence below a key may sit at the key's own column, which is no step below a "-". On the
            // indicator's line, a collection starts at its step or one space behind its properties, whichever is
            // further right.
            $valueIndent = $indent + ($startsLine ? max(1, $step) : max($step, \strlen($properties) + 2));
            if (!$startsLine) {
                $separator = str_repeat(' ', $valueIndent - $indent - 1 - \strlen($properties));
            }
        }

        $valueColumn = $startsLine ? 0 : \strlen(array_last(explode("\n", $line.$separator)));

        // An empty value writes nothing, so it gets no separator either
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        $valueChunks = $valueDumper->dump(
            $value,
            $options,
            $valueIndent,
            $valueColumn,
        );
        foreach ($valueChunks as $chunk) {
            if ($chunk !== '') {
                // A value that moves to the line below leaves no space behind the indicator
                $written = (str_starts_with($chunk, "\n") ? rtrim($separator, ' ') : $separator).$chunk;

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
}
