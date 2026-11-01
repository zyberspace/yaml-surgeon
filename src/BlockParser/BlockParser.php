<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

use YamlSurgeon\NodeParser\FlowCollectionParserTrait;
use YamlSurgeon\YamlReference;

class BlockParser implements BlockParserInterface
{
    use FlowCollectionParserTrait;

    /**
     * Matches a line whose last content is a block scalar header, so that the lines below it count as its body. The
     * group "indicators" holds the chomping and the indentation indicator.
     *
     * The indicator has to sit directly behind the mapping colon (":"), the sequence entry indicator ("-") or the
     * line's indentation. Only an anchor or a tag may stand between them. That keeps the plain scalar of `a: b |` out
     * and lets `a: !Foo |` in. A dash inside a plain scalar (`a: x - |`) does match. It only changes how the blank
     * lines around it are grouped, and such a scalar is unsupported anyway.
     *
     * Easier to read variant: /(?:^ *|[:-] +)(?:[!&]\S* +)*[|>](?<indicators>\d+[+-]?|[+-]\d*)?$/
     */
    private const string BLOCK_SCALAR_HEADER_LINE_PATTERN
        = '/(?:^ *|[:-] +)(?:[!&]\S* +)*[|>](?<indicators>\d+[+-]?|[+-]\d*)?$/';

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
     * The body of a block scalar changes the blank and comment-only rule above. A line whose last content is a
     * header ("foo: |", "- >-", "|2", with its trailing comment cut off first) opens a body. The body runs until the
     * first line that is no longer more indented than the header. Inside it, a comment-only line joins the block,
     * because a '#' sign in a body is ordinary text. A comment-only line indented less than the body's first line ends
     * the body instead. A blank line joins the block once another body line follows it. The blank lines behind the
     * last body line join the next block, as they do behind any other value.
     *
     *     a: |
     *       x
     *     <- this blank line joins the block of "b"
     *     b: 2
     *
     * Under "+" chomping the blank lines behind the body are the value, so they join the block right away. So does a
     * line of spaces that runs past the body's indentation, because those spaces are content.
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
        $blockScalarKeepsBlankLines = false;
        $blockScalarBodyIndent = null;
        $position = $yaml->start;
        $emptyLinesForNextBlockStart = null;
        $emptyLinesForNextBlockLength = 0;
        $trailingCommentColumn = null;
        $flowDepth = 0;
        $openQuote = null;
        $plainScalarColumn = null;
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
            $isInsideFlowCollection = $flowDepth > 0;
            $staysInBlockScalarBody = $blockScalarBlock !== null && $blockDetectionLineIndent > $blockScalarIndent;
            $continuesPlainScalar = $plainScalarColumn !== null && $blockDetectionLineIndent > $plainScalarColumn;

            // A quoted scalar ends at its closing quote and a flow collection at its closer, whatever the indentation,
            // so the lines they span belong to the block that opened them. The body of a block scalar is exempt,
            // because its own indentation delimits it and a quote or a bracket in it is ordinary text.
            $commentColumn = null;
            $lineAnchors = [];
            $linePlainScalarColumn = null;
            if (!$staysInBlockScalarBody) {
                [$commentColumn, $openQuote, $flowDepth, $lineAnchors, $linePlainScalarColumn] = $this->scanLine(
                    $line,
                    $openQuote,
                    $flowDepth,
                    $continuesPlainScalar ? $plainScalarColumn : null,
                );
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

                // A comment line indented deeper than the header and at least as deep as the body is body text. A
                // blank line is held back until the next body line takes it in, unless it is part of the value
                // already. Any other comment line ends the body, so the blank lines held back in front of it join the
                // next block.
                if ($blockScalarBlock !== null) {
                    $isBodyLine = $blockDetectionLineIndent > $blockScalarIndent
                        && ($blockScalarBodyIndent === null || $lineIndent >= $blockScalarBodyIndent);
                    if ($isEmptyLine) {
                        $isBodyLine = $blockScalarKeepsBlankLines
                            || ($blockScalarBodyIndent !== null && $lineIndent > $blockScalarBodyIndent);
                    }
                    if ($isBodyLine) {
                        $blockScalarBlock->length += $emptyLinesForNextBlockLength + $lineLength;
                        $emptyLinesForNextBlockStart = null;
                        $emptyLinesForNextBlockLength = 0;

                        continue;
                    }

                    if ($isEmptyLine) {
                        $emptyLinesForNextBlockStart ??= $lineStart;
                        $emptyLinesForNextBlockLength += $lineLength;

                        continue;
                    }

                    $blockScalarBlock = null;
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

            // A line below counts its columns from the start of its line in the file. The first line can start behind a
            // "- " indicator, so its comment column and its plain scalar column need the first line indent added.
            $trailingCommentColumn = $commentColumn;
            if ($commentColumn !== null && $isCurrentLineFirstLine) {
                $trailingCommentColumn += $firstLineIndent;
            }
            $plainScalarColumn = $linePlainScalarColumn;
            if ($linePlainScalarColumn !== null && $isCurrentLineFirstLine) {
                $plainScalarColumn += $firstLineIndent;
            }

            // A block scalar body ends at the first line that is not more indented than its header
            $blockScalarIndicators = null;
            if ($staysInBlockScalarBody) {
                $blockScalarBodyIndent ??= $lineIndent;
            } else {
                $blockScalarIndicators = $this->readBlockScalarIndicators($line, $commentColumn);
                $blockScalarBlock = null;
                $blockScalarIndent = $blockDetectionLineIndent;
                $blockScalarKeepsBlankLines = str_contains($blockScalarIndicators ?? '', '+');

                // The indentation indicator counts from the parent node, whose column this line does not always
                // show. The digit alone is the least the body can be indented, so a line of spaces that is content
                // never leaves the body. A zero counts as no indicator, as in the parser.
                $blockScalarBodyIndent = (int) trim($blockScalarIndicators ?? '', '+-') ?: null;
            }
            $opensBlockScalar = $blockScalarIndicators !== null;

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
     * A line that continues a plain scalar starts no node anywhere, so `n: x` over `  'y` is the scalar `x 'y`.
     *
     * @param null|string $quote             The quote an earlier line left open, or null if none is open.
     * @param int         $depth             The depth of the flow collections earlier lines left open.
     * @param null|int    $plainScalarColumn The column a line has to be indented past to continue a plain scalar, as
     *                                       returned for the line above, or null if this line continues none.
     *
     * @return array{0: null|int, 1: null|string, 2: int, 3: string[], 4: null|int} The comment column, the open
     *                                                                              quote, the flow depth, the anchor
     *                                                                              names, and the plain scalar column
     *                                                                              for the line below. A column or
     *                                                                              quote is null when there is none.
     */
    private function scanLine(string $line, ?string $quote, int $depth, ?int $plainScalarColumn): array
    {
        $commentColumn = null;
        $anchors = [];
        $endsInPlainScalar = $plainScalarColumn !== null;
        $parentColumn = $plainScalarColumn;
        $nodeColumn = null;
        $quoteEnd = null;
        $previousCharacter = '';
        $previousNonSpace = '';

        for ($i = 0, $length = \strlen($line); $i < $length; $i++) {
            $character = $line[$i];

            if ($quote !== null) {
                if ($character === '\\' && $quote === '"') {
                    // A double-quoted string escapes with a backslash, so both characters are skipped
                    $i++;
                } elseif ($character === $quote) {
                    // A single-quoted string escapes its quote by doubling it, so both characters are skipped
                    if ($quote === '\'' && ($line[$i + 1] ?? '') === '\'') {
                        $i++;
                    } else {
                        $quote = null;
                        $quoteEnd = $i + 1;
                        $previousCharacter = $character;
                        $previousNonSpace = $character;
                    }
                }

                continue;
            }

            if (ctype_space($character)) {
                if ($quoteEnd === $i) {
                    $quoteEnd++;
                }

                $previousCharacter = $character;

                continue;
            }

            if ($character === '#') {
                $opensComment = $previousCharacter === '' || $previousCharacter === ' ';
                if ($depth > 0) {
                    $opensComment = $this->opensComment($previousCharacter);
                }
                if ($opensComment) {
                    $commentColumn = $i;

                    break;
                }
            }

            // A flow indicator only starts a node inside a flow collection, so `a: x, "b` is a plain scalar
            $startsNode = false;
            if ($plainScalarColumn === null && $depth > 0) {
                $startsNode = $this->opensQuotedScalar($previousNonSpace);
            } elseif ($plainScalarColumn === null) {
                $startsNode = $previousNonSpace === ''
                    || (\in_array($previousNonSpace, [':', '-'], true) && $previousCharacter === ' ');
            }

            // A continuation line has to be indented past the key or the sequence indicator in front of the plain
            // scalar. A plain scalar that opens its line only has to keep that line's indentation.
            if ($startsNode && $depth === 0) {
                $endsInPlainScalar = !str_contains('"\'[{&!', $character);
                $parentColumn ??= $i - 1;
                $nodeColumn = $i;
                if ($character === '-' && ctype_space($line[$i + 1] ?? "\n")) {
                    $endsInPlainScalar = false;
                    $parentColumn = $i;
                }
            }

            if ($startsNode && ($character === '"' || $character === '\'')) {
                $quote = $character;
            } elseif ($startsNode && ($character === '&' || $character === '!')) {
                // An anchor or a tag stands in front of a node, so whatever follows one still starts a node. The
                // quote of `a: &x "b` opens a scalar spanning lines just like the quote of `a: "b`, and the scan
                // still finds the anchor of `a: !Foo &x 1`.
                $nameLength = strcspn($line, " \r\n[]{},", $i + 1);
                if ($character === '&' && $nameLength > 0) {
                    $anchors[] = substr($line, $i + 1, $nameLength);
                }

                $i += $nameLength;
                $previousCharacter = $line[$i];
                $previousNonSpace = '';

                continue;
            } elseif ($character === '[' || $character === '{') {
                // A colon glued to the closing quote of a key separates as in JSON, so `"a":[1` opens a collection
                if ($startsNode || $depth > 0 || ($previousCharacter === ':' && $quoteEnd === $i - 1)) {
                    $depth++;
                }
            } elseif (($character === ']' || $character === '}') && $depth > 0) {
                $depth--;
            } elseif ($character === ':' && ctype_space($line[$i + 1] ?? "\n")) {
                $endsInPlainScalar = false;
                $parentColumn = $nodeColumn;
            }

            $previousCharacter = $character;
            $previousNonSpace = $character;
        }

        return [$commentColumn, $quote, $depth, $anchors, $endsInPlainScalar ? $parentColumn : null];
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
     * Returns the indicators of the block scalar the line opens, such as `''` for `foo: |`, `-` for `- >-` and `+2`
     * for `|+2`, or null when the line opens none. The lines below a header form its body until one of them stops
     * being more indented.
     */
    private function readBlockScalarIndicators(string $line, ?int $trailingCommentColumn): ?string
    {
        $withoutComment = $trailingCommentColumn === null ? $line : substr($line, 0, $trailingCommentColumn);
        if (preg_match(self::BLOCK_SCALAR_HEADER_LINE_PATTERN, rtrim($withoutComment), $matches) !== 1) {
            return null;
        }

        return $matches['indicators'] ?? '';
    }
}
