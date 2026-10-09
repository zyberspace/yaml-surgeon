<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

use YamlSurgeon\NodeParser\FlowCollectionParserTrait;
use YamlSurgeon\YamlReference;

class BlockParser implements BlockParserInterface
{
    use FlowCollectionParserTrait;

    /**
     * Matches a line whose last content is a block scalar header, so that the lines below it count as its body.
     *
     * The indicator has to sit directly behind the mapping colon (":"), the sequence entry indicator ("-") or the
     * line's indentation. Only an anchor or a tag may stand between them. That keeps the plain scalar of `a: b |` out
     * and lets `a: !Foo |` in. A dash inside a plain scalar (`a: x - |`) does match. It only changes how the blank
     * lines around it are grouped, and such a scalar is unsupported anyway.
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
     * results in
     *
     *     [
     *       new Block(start: 0, length: 9, indent: 0),   // "foo: bar\n"
     *       new Block(start: 9, length: 9, indent: 0),   // "fuz: baz\n"
     *       new Block(start: 18, length: 15, indent: 0), // "deep:\n  dup: 1\n"
     *       new Block(start: 33, length: 11, indent: 0), // "nothing: 2\n"
     *     ]
     *
     * The indentation check skips empty lines, lines with only whitespace and comment lines, but they still join the
     * next block. A comment line whose '#' sign sits in the same column as the trailing comment of the line above is
     * the exception. It continues that comment and stays in the current block.
     *
     * A line that closes a flow collection ("}", "]") may have the same indentation as the current block, and so may
     * a block sequence entry ("- "). For example,
     *
     *     foo:
     *     - first value
     *     - second value
     *     bar: [
     *       1, 2,
     *     ]
     *
     * results in
     *
     *     [
     *       new Block(start: 0, length: 34, indent: 0),  // "foo:\n- first value\n- second value\n"
     *       new Block(start: 34, length: 17, indent: 0), // "bar: [\n  1, 2,\n]\n"
     *     ]
     *
     * A sequence entry only joins a block that no entry started, so the entries of one sequence still split into one
     * block each. Parsing the value of "foo" from the example above on its own gives
     *
     *     [
     *       new Block(start: 0, length: 14, indent: 0),  // "- first value\n"
     *       new Block(start: 14, length: 15, indent: 0), // "- second value\n"
     *     ]
     *
     * The body of a block scalar turns the blank and comment-only rule above around. A line whose last content is a
     * header ("foo: |", "- >-", "|2", with its trailing comment cut off first) opens a body. The body runs until the
     * first line that is no longer more indented than the header. Inside it, blank and comment-only lines join the
     * block right away and are not held back for the next one. Both belong to the scalar, because under "+" chomping
     * the blank lines are its value, and a '#' sign in its body is ordinary text.
     *
     *     a: |+
     *       x
     *     <- this blank line is part of the value of "a"
     *     b: 2
     *
     * For sequences, the "$firstLineIndent" argument overrides the indentation of the first line. A sequence entry
     * hands its value over with the "- " indicator cut off. The first line then begins in the middle of its line in
     * the file, and its indentation can no longer be read from it. $firstLineIndent supplies the missing columns.
     * Parsing the value of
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
     * Without it the first line would sit at indent 0 and the second would be more indented, so both would fold into
     * one block.
     *
     * Every block also collects the anchor names in its lines (in {@see BlockInterface::$possibleAnchors}), so that a
     * later alias lookup can skip the whole branch without parsing it.
     *
     * @param int $firstLineIndent Overrides the indentation detected for the first line. See above.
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

            // Read and reset right away, so no "continue" path below has to reset the flag
            $isCurrentLineFirstLine = $isFirstLine;
            $isFirstLine = false;

            // Count the line's indentation
            $lineIndent = 0;
            for ($i = 0; $i < $lineLength; $i++) {
                if ($line[$i] === ' ') {
                    $lineIndent++;
                } else {
                    break;
                }
            }

            // The first line may carry an indentation override
            $blockDetectionLineIndent = $lineIndent + ($isCurrentLineFirstLine ? $firstLineIndent : 0);

            $isInsideQuotedScalar = $openQuote !== null;
            $staysInBlockScalarBody = $blockScalarBlock !== null && $blockDetectionLineIndent > $blockScalarIndent;

            // A flow collection ends at its closer, whatever the indentation, so a line inside one belongs to the
            // block that opened it. The scan skips lines that can not open one, which is nearly all of them. A bracket
            // inside a block scalar body or inside a quoted scalar opens nothing.
            $isInsideFlowCollection = $flowState['depth'] > 0;
            if (
                $isInsideFlowCollection
                || (!$staysInBlockScalarBody && !$isInsideQuotedScalar
                    && (str_contains($line, '[') || str_contains($line, '{')))
            ) {
                $flowState = $this->scanFlowLine($line, $flowState);
            }

            // A quoted scalar ends at its closing quote, whatever the indentation, so the lines it spans belong to the
            // block that opened it. The body of a block scalar is exempt, because its own indentation delimits it and
            // a quote in it is ordinary text.
            $commentColumn = null;
            $lineAnchors = [];
            if (!$staysInBlockScalarBody) {
                [$commentColumn, $openQuote, $lineAnchors] = $this->scanLine($line, $openQuote);
            }

            // Empty lines, lines with only whitespace and comment lines may have any indentation. They are saved so
            // they can join the next block.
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
                // A blank or comment-only line inside a flow collection or a quoted scalar is part of it. Holding the
                // line back for the next block would cut the collection or the scalar in half.
                if (($isInsideFlowCollection || $isInsideQuotedScalar) && $currentBlock !== null) {
                    $currentBlock->length += $emptyLinesForNextBlockLength + $lineLength;
                    $emptyLinesForNextBlockStart = null;
                    $emptyLinesForNextBlockLength = 0;

                    continue;
                }

                // A blank line inside a block scalar body belongs to the body, and so does a comment line indented
                // deeper than the header. Holding either back would move bytes the block scalar owns into the next
                // block.
                if (
                    $blockScalarBlock !== null
                    && ($isEmptyLine || $blockDetectionLineIndent > $blockScalarIndent)
                ) {
                    $blockScalarBlock->length += $lineLength;

                    continue;
                }

                // A comment line whose '#' sign sits right below the trailing comment of the line above continues
                // that comment, so it stays with the current block.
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

            // A comment line below counts its column from the start of its line in the file. The first line can start
            // behind a "- " indicator, so its comment column needs the first line indent added as well.
            $trailingCommentColumn = $commentColumn === null || !$isCurrentLineFirstLine
                ? $commentColumn
                : $commentColumn + $firstLineIndent;

            // A block scalar body ends at the first line that is not more indented than its header. Until then the
            // header owns the blank and comment-only lines below it.
            $opensBlockScalar = !$staysInBlockScalarBody && $this->isBlockScalarHeader($line, $commentColumn);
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
                    // The flow collection above has not closed yet, so the line joins whatever its indentation
                    $isInsideFlowCollection
                    || $blockDetectionLineIndent > $currentBlock->indent
                    // A quoted scalar may continue as far left as its own block and no further. Symfony refuses an
                    // under-indented continuation line as well.
                    || ($blockDetectionLineIndent === $currentBlock->indent && $isInsideQuotedScalar)
                    || ($blockDetectionLineIndent === $currentBlock->indent
                        // A sequence entry ("- ") may have the same indent, unless a sequence entry started the
                        // current block. That still splits a sequence into one block per entry.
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

            // Anything else starts a new block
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
     * Scans the line for the characters that change how a block is parsed.
     *
     * @param null|string $quote The quote an earlier line left open, or null if none is open.
     *
     * @return array{0: null|int, 1: null|string, 2: string[]} The comment column, or null when the line has no
     *                                                         comment. The quote, if it is still open. The anchor
     *                                                         names found on the line.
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
                if ($character === '#' && ($previousCharacter === ' ' || $i === 0)) {
                    $commentColumn ??= $i;
                }

                if (
                    ($character === '"' || $character === '\'')
                    && $commentColumn === null
                    && $this->startsNodeInBlockStyle($previousCharacter, $previousNonSpace)
                ) {
                    $quote = $character;
                }

                // An anchor or a tag stands in front of a node, so whatever follows one still starts a node. The
                // quote of `a: &x "b` opens a scalar spanning lines just like the quote of `a: "b`, and the scan
                // still finds the anchor of `a: !Foo &x 1`.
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
                // A single-quoted string escapes its quote by doubling it, so both characters are skipped
                if ($quote === '\'' && ($line[$i + 1] ?? '') === '\'') {
                    $i++;
                } else {
                    $quote = null;
                }
            } elseif ($character === '\\' && $quote === '"') {
                // A double-quoted string escapes with a backslash, so both characters are skipped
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
     * Tells whether the line opens a block scalar (`foo: |`, `- >-`, `|2`). The lines below it then form its body
     * until one of them stops being more indented.
     */
    private function isBlockScalarHeader(string $line, ?int $trailingCommentColumn): bool
    {
        $withoutComment = $trailingCommentColumn === null ? $line : substr($line, 0, $trailingCommentColumn);

        return preg_match(self::BLOCK_SCALAR_HEADER_LINE_PATTERN, rtrim($withoutComment)) === 1;
    }
}
