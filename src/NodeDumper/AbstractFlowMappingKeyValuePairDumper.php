<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\Comment;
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
        $line = str_repeat(' ', $column);

        // The comment lines of the value stand in front of the pair, unless the copy of the value writes them
        $valueLineComment = $value->lineComment;
        if (
            $valueLineComment !== null
            && !$forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null
            && $this->isLineCommentInSource($value)
        ) {
            $valueLineComment = null;
        }

        $lineComments = '';
        foreach ([$node->lineComment, $valueLineComment] as $lineComment) {
            if ($lineComment !== null) {
                $lineComments .= $this->writeLineComment($lineComment, $shift, $lineBreak);
            }
        }

        // Comment lines end in a line break, so the whitespace behind them starts a line
        $whitespaceBefore = $this->moveIndentation($format->whitespaceBefore, $shift);
        if ($lineComments !== '') {
            $whitespaceBefore = $format->whitespaceBeforeLineComment.$lineComments
                .substr($this->moveIndentation("\n".$format->whitespaceBefore, $shift), 1);
        }

        [$key, $isKeyPlain] = $this->writeKey($node, $this->nodeDumpers);

        $written = $whitespaceBefore.$key.$this->moveIndentation($format->whitespaceBeforeColon, $shift).':';

        // A comment behind the colon ends the line
        $whitespaceAfterColon = $this->moveIndentation($format->whitespaceAfterColon, $shift);
        if ($node->trailingComment !== null) {
            $written .= $this->writeTrailingComment(
                $node->trailingComment,
                \strlen(array_last(explode("\n", $line.$written))),
                $lineBreak,
            );

            if (!str_contains($whitespaceAfterColon, "\n")) {
                // A pair outside a mapping has no step to keep, so it gets the default
                $step = $node->parent->format->indentation ?? 2;
                $whitespaceAfterColon = $lineBreak->value.str_repeat(' ', $indent + $step);
            }
        }

        yield $written.$whitespaceAfterColon;

        $line = array_last(explode("\n", $line.$written.$whitespaceAfterColon));

        // Behind a plain key, a colon only ends the key when whitespace or a bracket follows it, so `{"a":1}` keeps
        // its glued colon and `{a: 1}` needs the space
        $needsSpace = $isKeyPlain && $whitespaceAfterColon === '';

        // A copied value from the line below its properties stays there, and a regenerated one moves onto their line
        [$properties, $whitespace] = $this->writeNodeProperties($value, $shift);
        $startsLine = str_contains($whitespace, "\n")
            && !$forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null;
        if (!$startsLine && str_contains($whitespace, "\n")) {
            $whitespace = ' ';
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
        foreach ($valueDumper->dump($value, $forceRecreate, $lineBreak, $indent, $valueColumn) as $chunk) {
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

        $endsInComment = $this->endsInComment($node, $forceRecreate);
        if ($endsInComment && !$this->isTrailingCommentCopied($value, $forceRecreate)) {
            /** @var Comment $trailingComment */
            $trailingComment = $value->trailingComment;

            yield $this->writeTrailingComment($trailingComment, \strlen($line), $lineBreak);
        }

        $whitespaceAfter = $this->moveIndentation($format->whitespaceAfter, $shift);
        if ($endsInComment && !str_contains($whitespaceAfter, "\n")) {
            $whitespaceAfter = $lineBreak->value.str_repeat(' ', $indent);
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
