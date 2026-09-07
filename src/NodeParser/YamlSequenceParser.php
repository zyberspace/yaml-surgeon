<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Exception\ParserException;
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
     * The "-" indicator, followed by whitespace or the end of the line. Don't match "-1", "-.5" (numbers) or "--- foo"
     * (document marker).
     *
     * The whitespace is "\s" and not a space, so a tab separates the indicator from its value as well. That follows
     * symfony, whose own entry pattern is `#^\-((?P<leadspaces>\s+)(?P<value>.+))?$#u`. Narrowing it to a space would
     * leave "-\tfoo" unclaimed, because {@see YamlStringParser} rejects it with its own "(?!-\s)" guard.
     *
     * The end of the line is what makes a lone "-" an entry with an empty value. It is also why this parser has to
     * run before {@see YamlStringParser}, which reads that "-" as a plain string.
     */
    public const string SEQUENCE_ENTRY_PATTERN = '/^-(\s|$)/';

    /**
     * Option for {@see self::parse()} to override the detected intentation for the first line.
     * Set by {@see YamlSequenceItemParser} when the value of a sequence entry when the value of a sequence entry is
     * another sequence, because it hands that value over with the "- " indicator cut off, so its first line starts
     * in the middle of its line in the file.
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
     * @param array<string, mixed> $options {@see self::OPTION_FIRST_LINE_INDENT}
     *
     * @throws ParserException If the node parsers are not set, or an option has the wrong type.
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($this->nodeParsers === null) {
            throw new ParserException('YamlSequenceParser requires the node parser collection to be set.');
        }

        $firstLineIndentOption = $this->readFirstLineIndentOption($options);

        $items = [];
        $setParentCallbacks = [];
        foreach ($this->blockParser->parseBlocks($yaml, $firstLineIndentOption) as $block) {
            /** @var YamlSequenceItem $item */
            [$item, $setParent] = $this->createLazyYamlNode(
                $yaml->newFromSelf(start: $block->start, length: $block->length),
                $this->nodeParsers->getParser(YamlSequenceItem::class),
                [
                    YamlStringParser::OPTION_PARENT_INDENT => $block->indent,
                    self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $block->possibleAnchors,
                ],
            );

            $items[] = $item;
            $setParentCallbacks[] = $setParent;
        }

        $sequence = new YamlSequence($items, $parent, $yaml);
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
        // A region that starts at the beginning of its line carries no extra indentation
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
}
