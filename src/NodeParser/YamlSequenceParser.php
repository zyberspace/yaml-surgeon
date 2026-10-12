<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlSequence>
 */
class YamlSequenceParser extends AbstractNodeParser implements NodeParserInterface
{
    /**
     * Matches the "-" indicator followed by whitespace or the end of the line. It does not match the numbers "-1" and
     * "-.5" or the document marker "--- foo".
     *
     * The whitespace is "\s" rather than a space, so a tab separates the indicator from its value as well. Symfony
     * does the same with its entry pattern `#^\-((?P<leadspaces>\s+)(?P<value>.+))?$#u`. A pattern limited to a space
     * would leave "-\tfoo" unclaimed, because the "(?!-\s)" guard of {@see YamlStringParser} rejects it.
     *
     * The line end makes a lone "-" an entry with an empty value. It is also why this parser has to run before
     * {@see YamlStringParser}, which reads that "-" as a plain string.
     */
    public const string SEQUENCE_ENTRY_PATTERN = '/^-(\s|$)/';

    /**
     * Overrides the indentation {@see self::parse()} detects for the first line. {@see YamlSequenceItemParser} sets it
     * when the value of a sequence entry is another sequence. The item parser hands that value over with the "- "
     * indicator cut off, so its first line starts in the middle of its line in the file.
     *
     * {@see BlockParser::parseBlocks()}
     */
    public const string OPTION_FIRST_LINE_INDENT = 'firstLineIndent';

    public function __construct(
        private readonly BlockParserInterface $blockParser,
    ) {
    }

    public function getPriority(): int
    {
        return DefaultPriority::SEQUENCE_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        return preg_match(self::SEQUENCE_ENTRY_PATTERN, trim($yaml->firstLine ?? '')) === 1;
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return ['!!seq'];
    }

    public function willReturn(): string
    {
        return YamlSequence::class;
    }

    /**
     * @param array<string, mixed> $options {@see self::OPTION_FIRST_LINE_INDENT},
     *                                      {@see YamlStringParser::OPTION_PARENT_INDENT}
     *
     * @throws ParserException If the node parsers are not set, or an option has the wrong type.
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($this->nodeParsers === null) {
            throw new ParserException('YamlSequenceParser requires the node parser collection to be set.');
        }

        $firstLineIndentOption = $this->readFirstLineIndentOption($options);
        $parentIndent = $this->readParentIndentOption($options);

        $items = [];
        $setParentCallbacks = [];
        $blocksEnd = $yaml->start;
        $firstBlockIndent = null;
        foreach ($this->blockParser->parseBlocks($yaml, $firstLineIndentOption) as $block) {
            $blocksEnd = $block->start + $block->length;
            $firstBlockIndent ??= $block->indent;

            /** @var YamlSequenceItem $item */
            [$item, $setParent] = $this->createLazyYamlNode(
                $yaml->newFromSelf(start: $block->start, length: $block->length),
                $this->nodeParsers->getParser(YamlSequenceItem::class),
                [
                    // Only the first item can start behind an indicator, as in `- - a`
                    self::OPTION_FIRST_LINE_COLUMN => $block->start === $yaml->start ? $firstLineIndentOption : 0,
                    YamlStringParser::OPTION_PARENT_INDENT => $block->indent,
                    self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $block->possibleAnchors,
                ],
            );

            $items[] = $item;
            $setParentCallbacks[] = $setParent;
        }

        // The blank and comment lines behind the last entry are in no block, because no entry follows them
        $closingYaml = $yaml->newFromSelf(
            $blocksEnd,
            $yaml->length === null ? null : $yaml->start + $yaml->length - $blocksEnd,
        );
        [, $closingComment] = $this->stripLineComments($closingYaml);

        // A root collection and a collection without entries have no key or "-" to count from
        $format = new BlockCollectionFormat()
            ->withBlankLinesBehindLastEntry($this->readBlankLinesInFront($closingYaml))
        ;
        if ($parentIndent !== null && $firstBlockIndent !== null) {
            $format = $format->withIndentation($firstBlockIndent - $parentIndent);
        }

        $sequence = new YamlSequence(
            $items,
            format: $format,
            closingComment: $closingComment,
            parent: $parent,
            yaml: $yaml,
        );
        foreach ($setParentCallbacks as $setParent) {
            $setParent($sequence);
        }

        return $sequence;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not an integer.
     */
    private function readFirstLineIndentOption(array $options): int
    {
        // A YAML string that starts at the beginning of its line carries no extra indentation
        $firstLineIndent = $options[self::OPTION_FIRST_LINE_INDENT] ?? 0;

        if (!\is_int($firstLineIndent)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlSequenceParser has to be an integer, %s given.',
                self::OPTION_FIRST_LINE_INDENT,
                get_debug_type($firstLineIndent),
            ));
        }

        return $firstLineIndent;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not an integer.
     */
    private function readParentIndentOption(array $options): ?int
    {
        $parentIndent = $options[YamlStringParser::OPTION_PARENT_INDENT] ?? null;

        if ($parentIndent !== null && !\is_int($parentIndent)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlSequenceParser has to be an integer, %s given.',
                YamlStringParser::OPTION_PARENT_INDENT,
                get_debug_type($parentIndent),
            ));
        }

        return $parentIndent;
    }
}
