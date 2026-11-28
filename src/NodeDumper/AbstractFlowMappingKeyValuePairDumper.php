<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;

/**
 * Dumps the entries of a flow mapping, for {@see YamlFlowMappingKeyValuePairDumper} and
 * {@see YamlFlowMappingMergeKeyDumper}.
 *
 * @template T of YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey
 *
 * @template-implements NodeDumperInterface<T>
 */
abstract class AbstractFlowMappingKeyValuePairDumper extends AbstractNodeDumper implements NodeDumperInterface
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
        $line = str_repeat(' ', $column);
        $hasProperties = $value->anchor !== null || $value->tag !== null;
        $isCommentInFrontOfProperties = $hasProperties
            && $format->valueCommentPlacement === LineCommentPlacement::IN_FRONT_OF_PROPERTIES;

        // The comment lines of the value stand in front of the pair or behind the colon, unless the copy of the value
        // writes them
        $valueLineComment = $value->lineComment;
        if (
            $valueLineComment !== null
            && !$options->forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null
            && $this->isLineCommentInSource($value)
        ) {
            $valueLineComment = null;
        }
        $valueCommentBehindColon = null;
        if ($format->valueCommentPlacement !== LineCommentPlacement::IN_FRONT_OF_ENTRY) {
            $valueCommentBehindColon = $valueLineComment;
            $valueLineComment = null;
        }

        // The gap in front of the pair counts from the holder of the mapping. Comment lines put the pair on the line
        // below them, where it takes the indentation of the mapping when no spaces are on record.
        $mapping = $node->parent;
        $step = $mapping->format->indentation ?? 2;
        $isBehindOpener = $mapping === null
            || !$mapping->format->hasBraces
            || array_first($mapping->data) === $node;
        $lineComments = '';
        foreach ([$node->lineComment, $valueLineComment] as $lineComment) {
            if ($lineComment !== null) {
                $lineComments .= $this->writeLineComment($lineComment, $indent + ($format->spacesBefore ?? $step));
            }
        }
        $whitespaceInFront = $this->writeGap(
            lineBreaks: $format->lineBreaksBefore,
            spaces: $format->spacesBefore,
            sameLineSpaces: $isBehindOpener ? 0 : 1,
            minimumSpaces: 0,
            baseColumn: $indent,
            newLineSpaces: $step,
        );
        if ($lineComments !== '') {
            $whitespaceInFront = str_repeat("\n", $format->lineBreaksBefore).$lineComments
                .str_repeat(' ', max(0, $indent + ($format->spacesBefore ?? $step)));
        }

        // Every gap inside the pair counts from the column of the pair
        $entryColumn = \strlen(array_last(explode("\n", $line.$whitespaceInFront)));
        [$key, $isKeyPlain] = $this->writeKey($node, $this->nodeDumpers, $entryColumn);
        $written = $whitespaceInFront.$key.$this->writeGap(
            lineBreaks: $format->lineBreaksBeforeColon,
            spaces: $format->spacesBeforeColon,
            sameLineSpaces: 0,
            minimumSpaces: 0,
            baseColumn: $entryColumn,
            newLineSpaces: 2,
        ).':';
        $properties = $this->writeNodeProperties($value->anchor, $value->tag, $this->writeGap(
            lineBreaks: $format->lineBreaksBetweenProperties,
            spaces: $format->spacesBetweenProperties,
            sameLineSpaces: 1,
            minimumSpaces: 1,
            baseColumn: $entryColumn,
            newLineSpaces: 2,
        ));

        // A comment behind the colon ends the line, and so do comment lines in front of the properties. Spaces on
        // record for the same line say nothing about a new line.
        $lineBreaksInFront = $format->lineBreaksBeforeValue;
        $spacesInFront = $format->spacesBeforeValue;
        if ($hasProperties) {
            $lineBreaksInFront = $format->lineBreaksBeforeProperties;
            $spacesInFront = $format->spacesBeforeProperties;
        }
        if (
            $lineBreaksInFront === 0
            && ($node->trailingComment !== null || ($valueCommentBehindColon !== null && !$hasProperties)
                || ($isCommentInFrontOfProperties && $valueCommentBehindColon !== null))
        ) {
            $lineBreaksInFront = 1;
            $spacesInFront = null;
        }
        if ($node->trailingComment !== null) {
            $written .= $this->writeTrailingComment(
                $node->trailingComment,
                \strlen(array_last(explode("\n", $line.$written))),
            );
        }
        // An empty value writes nothing, so its comment lines end the pair in their line break. Nothing stands below
        // them inside the pair, so their indentation counts from column 0.
        $isEmpty = $value instanceof YamlNull && $value->format->type === NullType::EMPTY;
        $indentationInFront = str_repeat(
            ' ',
            $isEmpty && !$hasProperties ? 0 : max(0, $entryColumn + ($spacesInFront ?? 2)),
        );
        $valueIndentation = str_repeat(' ', $isEmpty ? 0 : max(0, $entryColumn + ($format->spacesBeforeValue ?? 2)));

        // The comment lines of the value start below the colon. The properties behind them keep the indentation of
        // their line.
        if ($valueCommentBehindColon !== null && (!$hasProperties || $isCommentInFrontOfProperties)) {
            $whitespaceBehindColon = str_repeat("\n", $lineBreaksInFront)
                .$this->writeLineComment($valueCommentBehindColon, \strlen($indentationInFront))
                .$indentationInFront;
            $valueCommentBehindColon = null;
        } else {
            $whitespaceBehindColon = $this->writeGap(
                lineBreaks: $lineBreaksInFront,
                spaces: $spacesInFront,
                sameLineSpaces: 1,
                minimumSpaces: 0,
                baseColumn: $entryColumn,
                newLineSpaces: 2,
            );
        }

        yield $written.$whitespaceBehindColon;

        $line = array_last(explode("\n", $line.$written.$whitespaceBehindColon));

        // Behind a plain key, a colon only ends the key when whitespace or a bracket follows it, so `{"a":1}` keeps
        // its glued colon and `{a: 1}` needs the space
        $needsSpace = $isKeyPlain && $whitespaceBehindColon === '';

        // A copied value from the line below its properties stays there and writes its own indentation. Comment lines
        // behind the properties continue the line of the properties or start below it.
        $startsLine = $hasProperties
            && $format->lineBreaksBeforeValue > 0
            && !$options->forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null
            && $this->isAtLineStart($value->yaml);
        $whitespace = match (true) {
            $valueCommentBehindColon !== null => ($format->lineBreaksBeforeValue > 0 ? "\n" : ' ')
                .$this->writeLineComment($valueCommentBehindColon, \strlen($valueIndentation))
                .$valueIndentation,
            $startsLine => "\n",
            $isEmpty => '',
            default => $this->writeGap(
                lineBreaks: $format->lineBreaksBeforeValue,
                spaces: $format->spacesBeforeValue,
                sameLineSpaces: 1,
                minimumSpaces: $value instanceof YamlFlowSequence || $value instanceof YamlFlowMapping ? 0 : 1,
                baseColumn: $entryColumn,
                newLineSpaces: 2,
            ),
        };
        if ($properties !== '') {
            $written = ($needsSpace ? ' ' : '').$properties.$whitespace;

            yield $written;

            $line = array_last(explode("\n", $line.$written));
            $needsSpace = false;
        }

        // Properties need the space, but only a flow collection opens with a bracket
        $needsSpace = $needsSpace && !$value instanceof YamlFlowSequence && !$value instanceof YamlFlowMapping;

        // A value copied from a block collection ends in the line break of its line, which would move the comma or the
        // closer to the next line
        $lastChunk = null;
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        $valueColumn = 0;
        if (!$startsLine) {
            $valueColumn = \strlen($line) + ($needsSpace ? 1 : 0);
        }
        foreach (
            $valueDumper->dump($value, $options, $indent, $valueColumn) as $chunk
        ) {
            if ($needsSpace && $chunk !== '') {
                $chunk = ' '.$chunk;
                $needsSpace = false;
            }

            if ($lastChunk !== null) {
                yield $lastChunk;

                $line = array_last(explode("\n", $line.$lastChunk));
            }

            $lastChunk = $chunk;
        }

        $lastChunk = rtrim($lastChunk ?? '', "\r\n");

        yield $lastChunk;

        $line = array_last(explode("\n", $line.$lastChunk));

        $endsInComment = $this->endsInComment($node, $options->forceRecreate);
        if ($endsInComment && !$this->isTrailingCommentCopied($value, $options->forceRecreate)) {
            /** @var TrailingComment $trailingComment */
            $trailingComment = $value->trailingComment;

            yield $this->writeTrailingComment($trailingComment, \strlen($line));
        }

        // The gap in front of the closer belongs to the mapping, and a comment ends the line in front of the comma
        $isFollowedByComma = $mapping === null
            || array_last($mapping->data) !== $node
            || $mapping->format->hasTrailingComma;
        if ($isFollowedByComma && $mapping?->format->hasBraces !== false) {
            yield match (true) {
                $line === '' => str_repeat("\n", max(0, $format->lineBreaksBeforeComma - 1))
                    .str_repeat(' ', max(0, $indent + ($format->spacesBeforeComma ?? 0))),
                $endsInComment && $format->lineBreaksBeforeComma === 0 => "\n".str_repeat(' ', $indent),
                default => $this->writeGap(
                    lineBreaks: $format->lineBreaksBeforeComma,
                    spaces: $format->spacesBeforeComma,
                    sameLineSpaces: 0,
                    minimumSpaces: 0,
                    baseColumn: $indent,
                    newLineSpaces: 0,
                ),
            };
        }
    }

    /**
     * Returns the key as it stands in front of the colon, with its tag, and whether the key is a plain scalar.
     *
     * @param T   $node
     * @param int $column The column the pair starts at, which a tag on a line above its key counts from.
     *
     * @return array{0: string, 1: bool}
     */
    abstract protected function writeKey(YamlNode $node, NodeDumperCollection $nodeDumpers, int $column): array;
}
