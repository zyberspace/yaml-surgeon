<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlFlowSequence>
 */
class YamlFlowSequenceParser extends AbstractNodeParser implements NodeParserInterface
{
    use FlowCollectionParserTrait;

    public function getPriority(): int
    {
        return DefaultPriority::FLOW_SEQUENCE_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        // One character decides: "[" is an indicator and can never start a plain scalar, so every line opening with
        // one is a flow sequence or invalid YAML. Whether it is ever closed is parse()'s business.
        return str_starts_with(trim($yaml->firstLine ?? ''), '[');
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
        return YamlFlowSequence::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            throw new \InvalidArgumentException(
                'YamlFlowSequenceParser requires the length of yaml reference to be set.',
            );
        }
        if ($this->nodeParsers === null) {
            throw new ParserException('YamlFlowSequenceParser requires the node parser collection to be set.');
        }

        $itemParser = $this->nodeParsers->getParser(YamlFlowSequenceItem::class);

        [$contentYaml, $lineComment] = $this->stripLineComments($yaml);
        // The comment lines that were cut off ended with their line break, so what is left starts a line of its own
        $firstLineColumn = $contentYaml->start === $yaml->start ? $this->readFirstLineColumnOption($options) : 0;

        [$opener, $closer] = $this->findBrackets($contentYaml);

        $behind = $contentYaml->newFromSelf($closer + 1, $yaml->start + $yaml->length - $closer - 1);
        $this->guardNothingFollowsCloser($behind, $yaml);
        [, $trailingComment] = $this->stripTrailingComment(
            $behind,
            $this->columnOf($contentYaml, $closer + 1, $firstLineColumn),
        );

        [$entryYamls, $hasTrailingComma, $padding] = $this->splitEntries(
            $contentYaml->newFromSelf($opener + 1, $closer - $opener - 1),
        );
        [$paddingBeforeClosingComment, $commentRun, $paddingBeforeCloser] = $this->splitClosingPadding($padding);

        $items = [];
        $setParentCallbacks = [];
        foreach ($entryYamls as $entryYaml) {
            /** @var YamlFlowSequenceItem $item */
            [$item, $setParent] = $this->createLazyYamlNode(
                $entryYaml,
                $itemParser,
                [
                    self::OPTION_FIRST_LINE_COLUMN => $this->columnOf(
                        $contentYaml,
                        $entryYaml->start,
                        $firstLineColumn,
                    ),
                    self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $options[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] ?? [],
                ],
            );

            $items[] = $item;
            $setParentCallbacks[] = $setParent;
        }

        $sequence = new YamlFlowSequence(
            new FlowCollectionFormat(true, $hasTrailingComma, $paddingBeforeClosingComment, $paddingBeforeCloser),
            $items,
            $parent,
            $yaml,
            $lineComment,
            $trailingComment,
            $commentRun === null ? null : $this->stripLineComments($commentRun)[1],
        );
        foreach ($setParentCallbacks as $setParent) {
            $setParent($sequence);
        }

        return $sequence;
    }
}
