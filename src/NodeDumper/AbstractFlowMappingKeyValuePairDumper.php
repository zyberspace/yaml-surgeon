<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlNode;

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
        $line = str_repeat(' ', $column);

        [$properties, $whitespace] = $this->writeNodeProperties($value, $shift);
        $isCommentInFrontOfProperties = $format->isValueCommentInFrontOfProperties && $properties !== '';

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
        $valueCommentBehindColon = $format->isValueCommentBehindColon || $isCommentInFrontOfProperties
            ? $valueLineComment
            : null;
        if ($valueCommentBehindColon !== null) {
            $valueLineComment = null;
        }

        // Comment lines end in a line break, so the whitespace behind them starts a line
        $whitespaceBelowComment = substr($this->moveIndentation("\n".$format->whitespaceBefore, $shift), 1);
        $lineComments = '';
        foreach ([$node->lineComment, $valueLineComment] as $lineComment) {
            if ($lineComment !== null) {
                $lineComments .= $this->writeLineComment(
                    $lineComment,
                    \strlen(array_last(explode("\n", $whitespaceBelowComment))),
                );
            }
        }

        $whitespaceBefore = $this->moveIndentation($format->whitespaceBefore, $shift);
        if ($lineComments !== '') {
            $whitespaceBefore = $format->whitespaceBeforeLineComment.$lineComments.$whitespaceBelowComment;
        }

        [$key, $isKeyPlain] = $this->writeKey($node, $this->nodeDumpers);

        $written = $whitespaceBefore.$key.$this->moveIndentation($format->whitespaceBeforeColon, $shift).':';

        // A pair outside a mapping has no step to keep, so it gets the default
        $stepIndentation = str_repeat(' ', $indent + ($node->parent->format->indentation ?? 2));

        // A comment behind the colon ends the line
        $whitespaceAfterColon = $this->moveIndentation($format->whitespaceAfterColon, $shift);
        if ($node->trailingComment !== null) {
            $written .= $this->writeTrailingComment(
                $node->trailingComment,
                \strlen(array_last(explode("\n", $line.$written))),
            );

            if (!str_contains($whitespaceAfterColon, "\n")) {
                $whitespaceAfterColon = "\n".$stepIndentation;
            }
        }

        $whitespaceBeforeValue = $format->whitespaceBeforeValue === ''
            ? $stepIndentation
            : substr($this->moveIndentation("\n".$format->whitespaceBeforeValue, $shift), 1);

        // The comment lines of the value start below the colon. The properties behind them keep the indentation of
        // their line.
        if ($valueCommentBehindColon !== null && ($properties === '' || $isCommentInFrontOfProperties)) {
            $lastLineBreak = strrpos($whitespaceAfterColon, "\n");
            [$inFront, $indentation] = $lastLineBreak === false
                ? ["\n", $stepIndentation]
                : [
                    substr($whitespaceAfterColon, 0, $lastLineBreak + 1),
                    substr($whitespaceAfterColon, $lastLineBreak + 1),
                ];
            $whitespaceBelowComment = $properties === '' ? $whitespaceBeforeValue : $indentation;
            $whitespaceAfterColon = $inFront.$this->writeLineComment(
                $valueCommentBehindColon,
                \strlen(array_last(explode("\n", $whitespaceBelowComment))),
            ).$whitespaceBelowComment;
            $valueCommentBehindColon = null;
        }

        yield $written.$whitespaceAfterColon;

        $line = array_last(explode("\n", $line.$written.$whitespaceAfterColon));

        // Behind a plain key, a colon only ends the key when whitespace or a bracket follows it, so `{"a":1}` keeps
        // its glued colon and `{a: 1}` needs the space
        $needsSpace = $isKeyPlain && $whitespaceAfterColon === '';

        // A copied value from the line below its properties stays there. A regenerated one takes the whitespace on
        // record, or moves onto the line of its properties. Comment lines behind the properties continue the line of
        // the properties or start below it.
        $startsLine = str_contains($whitespace, "\n")
            && !$options->forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null;
        if ($valueCommentBehindColon !== null) {
            $inFront = match (true) {
                str_contains($whitespace, "\n") => rtrim($whitespace, ' '),
                default => $whitespace === '' ? ' ' : $whitespace,
            };
            $whitespace = $inFront.$this->writeLineComment(
                $valueCommentBehindColon,
                \strlen(array_last(explode("\n", $whitespaceBeforeValue))),
            ).$whitespaceBeforeValue;
        } elseif (!$startsLine && str_contains($whitespace, "\n")) {
            $whitespace = $format->whitespaceBeforeValue === '' ? ' ' : rtrim($whitespace, ' ').$whitespaceBeforeValue;
        }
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
        $valueColumn = $startsLine ? 0 : \strlen($line) + ($needsSpace ? 1 : 0);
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

        $whitespaceAfter = $this->moveIndentation($format->whitespaceAfter, $shift);
        if ($endsInComment && !str_contains($whitespaceAfter, "\n")) {
            $whitespaceAfter = "\n".str_repeat(' ', $indent);
        }

        yield $whitespaceAfter;
    }

    /**
     * Returns the key as it stands in front of the colon, with its tag, and whether the key is a plain scalar.
     *
     * @param T $node
     *
     * @return array{0: string, 1: bool}
     */
    abstract protected function writeKey(YamlNode $node, NodeDumperCollection $nodeDumpers): array;
}
