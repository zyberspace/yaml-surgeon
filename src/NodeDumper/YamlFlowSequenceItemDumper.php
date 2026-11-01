<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;

/**
 * @template-implements NodeDumperInterface<YamlFlowSequenceItem>
 */
class YamlFlowSequenceItemDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;
    use WriteGapTrait;
    use WriteNodePropertiesTrait;

    public function willDump(): string
    {
        return YamlFlowSequenceItem::class;
    }

    /**
     * @param YamlFlowSequenceItem $node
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
            throw new DumperException('YamlFlowSequenceItemDumper requires the node dumper collection to be set.');
        }

        $value = $node->value;
        $format = $node->format;
        $line = str_repeat(' ', $column);

        // The comment lines of the value stand in front of the entry or behind its properties, unless the copy of the
        // value writes them
        $hasProperties = $value->anchor !== null || $value->tag !== null;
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
        $valueCommentBehindProperties = $format->valueCommentPlacement === LineCommentPlacement::BEHIND_PROPERTIES
            && $hasProperties
            ? $valueLineComment
            : null;
        if ($valueCommentBehindProperties !== null) {
            $valueLineComment = null;
        }

        // The gap in front of the entry counts from the holder of the sequence. Comment lines put the entry on the
        // line below them, where it takes the indentation of the sequence when no spaces are on record.
        $sequence = $node->parent;
        $step = $sequence->format->indentation ?? 2;
        $isBehindOpener = $sequence === null || array_first($sequence->data) === $node;
        $lineComments = '';
        foreach ([$node->lineComment, $valueLineComment] as $lineComment) {
            if ($lineComment !== null) {
                $lineComments .= $this->writeLineComment($lineComment, $indent + ($format->spacesBefore ?? $step));
            }
        }
        $whitespaceInFront = $lineComments === ''
            ? $this->writeGap(
                lineBreaks: $format->lineBreaksBefore,
                spaces: $format->spacesBefore,
                sameLineSpaces: $isBehindOpener ? 0 : 1,
                minimumSpaces: 0,
                baseColumn: $indent,
                newLineSpaces: $step,
            )
            : str_repeat("\n", $format->lineBreaksBefore).$lineComments
                .str_repeat(' ', max(0, $indent + ($format->spacesBefore ?? $step)));

        yield $whitespaceInFront;

        $line = array_last(explode("\n", $line.$whitespaceInFront));
        $entryColumn = \strlen($line);
        $properties = $this->writeNodeProperties($value, $this->writeGap(
            lineBreaks: $format->lineBreaksBetweenProperties,
            spaces: $format->spacesBetweenProperties,
            sameLineSpaces: 1,
            minimumSpaces: 1,
            baseColumn: $entryColumn,
            newLineSpaces: 2,
        ));

        // A copied value from the line below its properties stays there and writes its own indentation. Comment lines
        // behind the properties continue the line of the properties or start below it, and the value below them
        // takes the indentation on record.
        $startsLine = $hasProperties
            && $format->lineBreaksBeforeValue > 0
            && !$options->forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null
            && $this->isAtLineStart($value->yaml);
        // An empty value writes nothing, so its comment lines end the entry in their line break. Nothing stands below
        // them inside the entry, so their indentation counts from column 0.
        $isEmpty = $value instanceof YamlNull && $value->format->type === NullType::EMPTY;
        $valueIndentation = str_repeat(' ', $isEmpty ? 0 : max(0, $entryColumn + ($format->spacesBeforeValue ?? 2)));
        $whitespace = match (true) {
            $valueCommentBehindProperties !== null => ($format->lineBreaksBeforeValue > 0 ? "\n" : ' ')
                .$this->writeLineComment($valueCommentBehindProperties, \strlen($valueIndentation))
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
            yield $properties.$whitespace;

            $line = array_last(explode("\n", $line.$properties.$whitespace));
        }

        // A value copied from a block collection ends in the line break of its line, which would move the comma or the
        // closer to the next line
        $lastChunk = null;
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        $valueColumn = $startsLine ? 0 : \strlen($line);
        foreach (
            $valueDumper->dump($value, $options, $indent, $valueColumn) as $chunk
        ) {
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

        // The gap in front of the closer belongs to the sequence. The single pair of `[a: b]` can end in a comment
        // too, which its mapping writes, and a comment ends the line in front of the comma.
        $isFollowedByComma = $sequence === null
            || array_last($sequence->data) !== $node
            || $sequence->format->hasTrailingComma;
        $endsInComment = $endsInComment || (
            $value instanceof YamlFlowMapping
            && !$value->format->hasBraces
            && array_any($value->data, static fn ($entry): bool => $entry->value->trailingComment !== null)
        );
        if ($isFollowedByComma) {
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
}
