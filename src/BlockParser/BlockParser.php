<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

use YamlSurgeon\NodeParser\FlowCollectionParserTrait;
use YamlSurgeon\YamlReference;

class BlockParser implements BlockParserInterface
{
    use FlowCollectionParserTrait;

    /**
     * A line whose last content is a block scalar header, so that the lines below it can be recognized as its body.
     *
     * The indicator has to sit directly behind the mapping colon (":"), behind the sequence entry indicator ("-"), or
     * behind nothing but the line's indentation, an anchor and a tag excepted, which keeps the plain scalar of
     * `a: b |` out while letting `a: !Foo |` in. A dash somewhere inside a plain scalar (`a: x - |`) does match,
     * but only changes how the blank lines around it are grouped, and such a scalar is unsupported anyway.
     *
     * Easier to read variant: /(?:^ *|[:-] +)(?:[!&]\S* +)*[|>](?:\d+[+-]?|[+-]\d*)?$/
     */
    private const string BLOCK_SCALAR_HEADER_LINE_PATTERN = '/(?:^ *|[:-] +)(?:[!&]\S* +)*[|>](?:\d+[+-]?|[+-]\d*)?$/';

    /**
     * Splits the provided YAML into separate blocks based on their indentation.
     *
     *     foo: bar
     *     fuz: baz
     *     deep:
     *       dup: 1
     *     nothing: 2
     *
     * would result in
     *
     *     [
     *       new Block(start: 0, length: 9, indent: 0),   // "foo: bar\n"
     *       new Block(start: 9, length: 9, indent: 0),   // "fuz: baz\n"
     *       new Block(start: 18, length: 15, indent: 0), // "deep:\n  dup: 1\n"
     *       new Block(start: 33, length: 11, indent: 0), // "nothing: 2\n"
     *     ]
     *
     * Note that empty lines, lines with only whitespace, and comment lines are ignored when checking the indentation,
     * but are still included as part of the next block. The one exception is a comment line whose # sign sits in the
     * same column as the trailing comment of the line above it. This continues the comment and makes it stay in the
     * current block.
     *
     * Lines that close a flow style ("}", "]") may have the same indentation as the current block, and so may a block
     * sequence entry ("- "). E.g.:
     *
     *     foo:
     *     - first value
     *     - second value
     *     bar: [
     *       1, 2,
     *     ]
     *
     * would result in
     *
     *     [
     *       new Block(start: 0, length: 34, indent: 0),  // "foo:\n- first value\n- second value\n"
     *       new Block(start: 34, length: 17, indent: 0), // "bar: [\n  1, 2,\n]\n"
     *     ]
     *
     * A sequence entry only joins a block that was not started by an entry itself, so the entries of one sequence
     * still split into one block each. Parsing the value of "foo" from the example above on its own gives
     *
     *     [
     *       new Block(start: 0, length: 14, indent: 0),  // "- first value\n"
     *       new Block(start: 14, length: 15, indent: 0), // "- second value\n"
     *     ]
     *
     * The body of a block scalar is the one place where the blank and comment-only rule above is turned around. A
     * line whose last content is a header ("foo: |", "- >-", "|2", its trailing comment cut off first) opens a body
     * that runs until the first line that is no longer more indented than that header. Inside it, blank lines are
     * added to the block right away instead of being held back for the next one, and so are comment-only lines. Both
     * belong to the scalar: under "+" chomping the blank lines are its value, and a "#" in its body is ordinary text.
     *
     *     a: |+
     *       x
     *     <- this blank line is part of the value of "a"
     *     b: 2
     *
     * For sequences, the indentation of the first line can be overridden with the "$firstLineIndent" argument. The
     * value of a sequence entry is handed over with the "- " indicator cut off, so the first line we get here begins
     * in the middle of its line in the file and the indentation of that line can not be read correctly anymore. With
     * $firstLineIndent this behavior can be fixed. Parsing the value of
     *
     *     - name: first
     *       type: second
     *
     * means parsing "name: first\n  type: second\n" with a $firstLineIndent of 2, which gives
     *
     *     [
     *       new Block(start: 0, length: 12, indent: 2),  // "name: first\n"
     *       new Block(start: 12, length: 15, indent: 2), // "  type: second\n"
     *     ]
     *
     * Without it the first line would sit at indent 0, the second one would be more indented than it, and both
     * would fold into one block.
     *
     * Every block also collects the anchor names in the lines it parses (in {@see BlockInterface::$possibleAnchors}),
     * so that a later alias lookup can skip the whole branch without parsing it.
     *
     * @param int $firstLineIndent Override first line indentation detection. See above.
     */
    public function parseBlocks(YamlReference $yaml, int $firstLineIndent = 0): BlockCollectionInterface
    {
        $blocks = new BlockCollection();
        $currentBlock = null;
        $currentBlockIsSequenceEntry = false;
        $blockScalarBlock = null;
        $blockScalarIndent = 0;
        $position = $yaml->start;
        $emptyLinesForNextBlockStart = null;
        $emptyLinesForNextBlockLength = 0;
        $trailingCommentColumn = null;
        $flowState = ['depth' => 0, 'quote' => null];
        $openQuote = null;
        $isFirstLine = true;
        foreach ($yaml->lines() as $line) {
            $lineStart = $position;
            $lineLength = \strlen($line);
            $position += $lineLength;

            // Read and reset right away, so we don't have to set first line to false on every "continue" paths below
            $isCurrentLineFirstLine = $isFirstLine;
            $isFirstLine = false;

            // Find line indentation
            $lineIndent = 0;
            for ($i = 0; $i < $lineLength; $i++) {
                if ($line[$i] === ' ') {
                    $lineIndent++;
                } else {
                    break;
                }
            }

            // Allow overriding the line indentation for the first line
            $blockDetectionLineIndent = $lineIndent + ($isCurrentLineFirstLine ? $firstLineIndent : 0);

            // A flow collection ends where its closer says so, not where the indentation does, so a line inside one
            // belongs to the block that opened it no matter how it is indented. Scanning is skipped for the lines
            // that can not open one, which is nearly all of them.
            $isInsideFlowCollection = $flowState['depth'] > 0;
            if ($isInsideFlowCollection || str_contains($line, '[') || str_contains($line, '{')) {
                $flowState = $this->scanFlowLine($line, $flowState);
            }

            // A quoted scalar ends at its closing quote and not where the indentation does, so the lines it spans
            // belong to the block that opened it. The body of a block scalar is exempt: it is delimited by its own
            // indentation, and a quote in it is ordinary text.
            $isInsideQuotedScalar = $openQuote !== null;
            $staysInBlockScalarBody = $blockScalarBlock !== null && $blockDetectionLineIndent > $blockScalarIndent;
            $commentColumn = null;
            $lineAnchors = [];
            if (!$staysInBlockScalarBody) {
                [$commentColumn, $openQuote, $lineAnchors] = $this->scanLine($line, $openQuote);
            }

            // Empty lines, lines with only whitespace and comment lines are allowed to have a different indentation.
            // Save them so they can be assigned to the next block.
            $isEmptyLine = trim($line) === '';
            $isCommentOnlyLine = true;
            if (!$isEmptyLine) {
                for ($i = $lineIndent; $i < $lineLength; $i++) {
                    if ($line[$i] !== ' ' && $line[$i] !== '#') {
                        $isCommentOnlyLine = false;

                        break;
                    }

                    if ($line[$i] === '#') {
                        break;
                    }
                }
            }
            if ($isEmptyLine || $isCommentOnlyLine) {
                // Inside a flow collection or a quoted scalar a blank or comment-only line is part of it, so holding
                // it back for the next block would cut either in half.
                if (($isInsideFlowCollection || $isInsideQuotedScalar) && $currentBlock !== null) {
                    $currentBlock->length += $emptyLinesForNextBlockLength + $lineLength;
                    $emptyLinesForNextBlockStart = null;
                    $emptyLinesForNextBlockLength = 0;

                    continue;
                }

                // A blank line inside a block scalar body is part of that body, and so is a comment line that is
                // more indented than the header. Holding either back for the next block would move bytes the block
                // scalar owns into the block that follows it.
                if (
                    $blockScalarBlock !== null
                    && ($isEmptyLine || $blockDetectionLineIndent > $blockScalarIndent)
                ) {
                    $blockScalarBlock->length += $lineLength;

                    continue;
                }

                // A comment line whose # sign sits right below the trailing comment of the line above it continues
                // that comment, so it stays with the current block instead of starting a new one.
                if (
                    $currentBlock !== null
                    && $lineIndent === $trailingCommentColumn
                    && $emptyLinesForNextBlockLength === 0
                ) {
                    $currentBlock->length += $lineLength;

                    continue;
                }

                $emptyLinesForNextBlockStart ??= $lineStart;
                $emptyLinesForNextBlockLength += $lineLength;

                continue;
            }

            $trailingCommentColumn = $commentColumn;

            // A block scalar body ends at the first line that is not more indented than its header, so until then
            // the header keeps owning the blank and comment-only lines below it.
            $opensBlockScalar = !$staysInBlockScalarBody && $this->isBlockScalarHeader($line, $trailingCommentColumn);
            if (!$staysInBlockScalarBody) {
                $blockScalarBlock = null;
                $blockScalarIndent = $blockDetectionLineIndent;
            }

            // Cheap detect sequence entries
            $isSequenceEntry = $line[$lineIndent] === '-' && ctype_space($line[$lineIndent + 1] ?? "\n");

            // Add to current block if current line is still in the same block (bigger indent means same block in
            // YAML).
            // If previous lines were empty, also add them to the block as we are still in the same block.
            if (
                $currentBlock !== null
                && (
                    // A line the flow collection above it has not closed yet, whatever its indentation
                    $isInsideFlowCollection
                    || $blockDetectionLineIndent > $currentBlock->indent
                    // A quoted scalar may continue on a line as far left as its own block, but no further: an
                    // under-indented line is no continuation, the same way Symfony refuses to read one.
                    || ($blockDetectionLineIndent === $currentBlock->indent && $isInsideQuotedScalar)
                    || ($blockDetectionLineIndent === $currentBlock->indent
                        // Sequence entries ("- ") are allowed to have the same indent. But only if the current block
                        // was not started by a sequence entry itself, so a sequence is still split into multiple
                        // blocks.
                        //   foo:             <- First block
                        //   - first value    <- First block
                        //   - second value   <- First block
                        //   bar: third value <- Second block
                        && $isSequenceEntry && !$currentBlockIsSequenceEntry)
                )
            ) {
                $currentBlock->length += $emptyLinesForNextBlockLength + $lineLength;
                $this->addPossibleAnchors($currentBlock, $lineAnchors);
                $emptyLinesForNextBlockStart = null;
                $emptyLinesForNextBlockLength = 0;
                if ($opensBlockScalar) {
                    $blockScalarBlock = $currentBlock;
                }

                continue;
            }

            // Else start a new block
            $currentBlock?->lock();
            $currentBlock = new Block(
                $yaml->newFromSelf(
                    start: $emptyLinesForNextBlockStart ?? $lineStart,
                    length: $emptyLinesForNextBlockLength + $lineLength,
                ),
                indent: $blockDetectionLineIndent,
            );
            $this->addPossibleAnchors($currentBlock, $lineAnchors);
            $currentBlockIsSequenceEntry = $isSequenceEntry;
            if ($opensBlockScalar) {
                $blockScalarBlock = $currentBlock;
            }
            $emptyLinesForNextBlockStart = null;
            $emptyLinesForNextBlockLength = 0;
            $blocks->add($currentBlock);
        }

        return $blocks;
    }

    /**
     * Scans the line for any special behavior characters that change how a block is parsed.
     *
     * @param null|string $quote The quote an earlier line maybe left open (null if no quote is open).
     *
     * @return array{0: null|int, 1: null|string, 2: string[]} The comment column, null when the line has no comment.
     *                                                         The quote if it is still open. And any anchor names
     *                                                         found on the line.
     */
    private function scanLine(string $line, ?string $quote): array
    {
        $commentColumn = null;
        $anchors = [];
        $previousCharacter = '';
        $previousNonSpace = '';

        for ($i = 0, $length = \strlen($line); $i < $length; $i++) {
            $character = $line[$i];

            if ($quote === null) {
                if ($character === '#' && $previousCharacter === ' ') {
                    $commentColumn ??= $i;
                }

                if (
                    ($character === '"' || $character === '\'')
                    && $commentColumn === null
                    && $this->startsNodeInBlockStyle($previousCharacter, $previousNonSpace)
                ) {
                    $quote = $character;
                }

                // An anchor and a tag are written in front of a node, so whatever follows one still starts a node:
                // the quote of `a: &x "b` opens a scalar spanning lines the way the one of `a: "b` does, and the
                // anchor of `a: !Foo &x 1` is still discovered.
                if (
                    ($character === '&' || $character === '!')
                    && $commentColumn === null
                    && $this->startsNodeInBlockStyle($previousCharacter, $previousNonSpace)
                ) {
                    $nameLength = strcspn($line, " \r\n[]{},", $i + 1);
                    if ($character === '&' && $nameLength > 0) {
                        $anchors[] = substr($line, $i + 1, $nameLength);
                    }

                    $i += $nameLength;
                    $previousCharacter = $line[$i];
                    $previousNonSpace = '';

                    continue;
                }
            } elseif ($character === $quote) {
                // A single-quoted string escapes its quote by doubling it -> Skip both characters
                if ($quote === '\'' && ($line[$i + 1] ?? '') === '\'') {
                    $i++;
                } else {
                    $quote = null;
                }
            } elseif ($character === '\\' && $quote === '"') {
                // A double-quoted string escapes with a backslash -> Skip both characters
                $i++;
            }

            $previousCharacter = $character;
            if ($character !== ' ') {
                $previousNonSpace = $character;
            }
        }

        return [$commentColumn, $quote, $anchors];
    }

    private function startsNodeInBlockStyle(string $previousCharacter, string $previousNonSpace): bool
    {
        if ($previousNonSpace === '' || \in_array($previousNonSpace, ['[', '{', ','], true)) {
            return true;
        }

        return \in_array($previousNonSpace, [':', '-'], true) && $previousCharacter === ' ';
    }

    /**
     * @param string[] $names
     */
    private function addPossibleAnchors(BlockInterface $block, array $names): void
    {
        $possibleAnchors = $block->possibleAnchors;
        foreach ($names as $name) {
            if (!\in_array($name, $possibleAnchors, true)) {
                $possibleAnchors[] = $name;
            }
        }

        $block->possibleAnchors = $possibleAnchors;
    }

    /**
     * Whether the line opens a block scalar (`foo: |`, `- >-`, `|2`), so that the lines below it are its body until
     * one of them stops being more indented.
     */
    private function isBlockScalarHeader(string $line, ?int $trailingCommentColumn): bool
    {
        $withoutComment = $trailingCommentColumn === null ? $line : substr($line, 0, $trailingCommentColumn);

        return preg_match(self::BLOCK_SCALAR_HEADER_LINE_PATTERN, rtrim($withoutComment)) === 1;
    }
}
