<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;

/**
 * Converts collections between block style and flow style. Each conversion builds new collection and entry nodes and
 * moves the values, comments, anchor and tag into them, so use the returned collection in place of the passed one.
 */
class NodeConverter
{
    /**
     * Converts a block mapping ({@see YamlMapping}) into a flow mapping ({@see YamlFlowMapping}).
     *
     * Every block collection below the mapping is converted as well, because a flow collection can not hold one.
     */
    public function blockMappingToFlowMapping(YamlMapping $mapping): YamlFlowMapping
    {
        $flowMapping = new YamlFlowMapping(
            format: new FlowCollectionFormat(
                hasBraces: true,
                hasTrailingComma: false,
                paddingBeforeClosingComment: '',
                paddingBeforeCloser: '',
            ),
            entries: [],
            parent: null,
            lineComment: $mapping->lineComment,
            trailingComment: $mapping->trailingComment,
            closingComment: $mapping->closingComment,
        );
        $flowMapping->possibleAnchors = $mapping->possibleAnchors;
        $flowMapping->anchor = $mapping->anchor;
        $flowMapping->tag = $mapping->tag;

        $entries = [];
        foreach ($mapping->data as $entry) {
            $value = $entry->value;
            $value = match (true) {
                $value instanceof YamlMapping => $this->blockMappingToFlowMapping($value),
                $value instanceof YamlSequence => $this->blockSequenceToFlowSequence($value),
                default => $value,
            };

            $format = new FlowMappingKeyValuePairFormat(
                keyType: $entry->format->keyType,
                whitespaceBeforeLineComment: '',
                whitespaceBefore: $entries === [] ? '' : ' ',
                whitespaceBeforeColon: '',
                whitespaceAfterColon: ' ',
                whitespaceAfter: '',
            );

            if ($entry instanceof YamlMappingMergeKey) {
                $mergeKey = new YamlFlowMappingMergeKey(
                    format: $format,
                    value: $value,
                    parent: $flowMapping,
                    lineComment: $entry->lineComment,
                    trailingComment: $entry->trailingComment,
                );
                $mergeKey->adoptChild($value);
                $entries[] = $mergeKey;

                continue;
            }

            $pair = new YamlFlowMappingKeyValuePair(
                format: $format,
                key: $entry->key,
                value: $value,
                parent: $flowMapping,
                lineComment: $entry->lineComment,
                trailingComment: $entry->trailingComment,
                keyTag: $entry->keyTag,
            );
            $pair->adoptChild($value);
            $entries[] = $pair;
        }
        $flowMapping->data = $entries;

        // The anchor index of the document still lists the block mapping
        if ($mapping->anchor !== null) {
            $document = $mapping->parent;
            while ($document !== null && !$document instanceof YamlDocument) {
                $document = $document->parent;
            }
            $document?->forgetAnchors($mapping->anchor->name);
        }

        return $flowMapping;
    }

    /**
     * Converts a block sequence ({@see YamlSequence}) into a flow sequence ({@see YamlFlowSequence}).
     *
     * Every block collection below the sequence is converted as well, because a flow collection can not hold one.
     */
    public function blockSequenceToFlowSequence(YamlSequence $sequence): YamlFlowSequence
    {
        $flowSequence = new YamlFlowSequence(
            format: new FlowCollectionFormat(
                hasBraces: true,
                hasTrailingComma: false,
                paddingBeforeClosingComment: '',
                paddingBeforeCloser: '',
            ),
            items: [],
            parent: null,
            lineComment: $sequence->lineComment,
            trailingComment: $sequence->trailingComment,
            closingComment: $sequence->closingComment,
        );
        $flowSequence->possibleAnchors = $sequence->possibleAnchors;
        $flowSequence->anchor = $sequence->anchor;
        $flowSequence->tag = $sequence->tag;

        $items = [];
        foreach ($sequence->data as $item) {
            $value = $item->value;
            $value = match (true) {
                $value instanceof YamlMapping => $this->blockMappingToFlowMapping($value),
                $value instanceof YamlSequence => $this->blockSequenceToFlowSequence($value),
                default => $value,
            };

            $flowItem = new YamlFlowSequenceItem(
                format: new FlowSequenceItemFormat(
                    whitespaceBeforeLineComment: '',
                    whitespaceBefore: $items === [] ? '' : ' ',
                    whitespaceAfter: '',
                ),
                value: $value,
                parent: $flowSequence,
                lineComment: $item->lineComment,
                trailingComment: $item->trailingComment,
            );
            $flowItem->adoptChild($value);
            $items[] = $flowItem;
        }
        $flowSequence->data = $items;

        // The anchor index of the document still lists the block sequence
        if ($sequence->anchor !== null) {
            $document = $sequence->parent;
            while ($document !== null && !$document instanceof YamlDocument) {
                $document = $document->parent;
            }
            $document?->forgetAnchors($sequence->anchor->name);
        }

        return $flowSequence;
    }

    /**
     * Converts a flow mapping ({@see YamlFlowMapping}) into a block mapping ({@see YamlMapping}).
     *
     * Every flow collection below the mapping is converted as well, unless $deepConvert is false.
     */
    public function flowMappingToBlockMapping(YamlFlowMapping $mapping, bool $deepConvert = true): YamlMapping
    {
        $blockMapping = new YamlMapping(
            format: new BlockCollectionFormat(blankLinesBehindLastEntry: ''),
            data: [],
            parent: null,
            lineComment: $mapping->lineComment,
            trailingComment: $mapping->trailingComment,
            closingComment: $mapping->closingComment,
        );
        $blockMapping->possibleAnchors = $mapping->possibleAnchors;
        $blockMapping->anchor = $mapping->anchor;
        $blockMapping->tag = $mapping->tag;

        $entries = [];
        foreach ($mapping->data as $entry) {
            $value = $entry->value;
            if ($deepConvert) {
                $value = match (true) {
                    $value instanceof YamlFlowMapping => $this->flowMappingToBlockMapping($value, $deepConvert),
                    $value instanceof YamlFlowSequence => $this->flowSequenceToBlockSequence($value, $deepConvert),
                    default => $value,
                };
            }

            $format = new MappingKeyValuePairFormat(
                keyType: $entry->format->keyType,
                blankLinesBefore: '',
                whitespaceBeforeColon: '',
                whitespaceAfterColon: ' ',
            );

            if ($entry instanceof YamlFlowMappingMergeKey) {
                $mergeKey = new YamlMappingMergeKey(
                    format: $format,
                    value: $value,
                    parent: $blockMapping,
                    lineComment: $entry->lineComment,
                    trailingComment: $entry->trailingComment,
                );
                $mergeKey->adoptChild($value);
                $entries[] = $mergeKey;

                continue;
            }

            $pair = new YamlMappingKeyValuePair(
                format: $format,
                key: $entry->key,
                value: $value,
                parent: $blockMapping,
                lineComment: $entry->lineComment,
                trailingComment: $entry->trailingComment,
                keyTag: $entry->keyTag,
            );
            $pair->adoptChild($value);
            $entries[] = $pair;
        }
        $blockMapping->data = $entries;

        // The anchor index of the document still lists the flow mapping
        if ($mapping->anchor !== null) {
            $document = $mapping->parent;
            while ($document !== null && !$document instanceof YamlDocument) {
                $document = $document->parent;
            }
            $document?->forgetAnchors($mapping->anchor->name);
        }

        return $blockMapping;
    }

    /**
     * Converts a flow sequence ({@see YamlFlowSequence}) into a block sequence ({@see YamlSequence}).
     *
     * Every flow collection below the sequence is converted as well, unless $deepConvert is false.
     */
    public function flowSequenceToBlockSequence(YamlFlowSequence $sequence, bool $deepConvert = true): YamlSequence
    {
        $blockSequence = new YamlSequence(
            format: new BlockCollectionFormat(blankLinesBehindLastEntry: ''),
            data: [],
            parent: null,
            lineComment: $sequence->lineComment,
            trailingComment: $sequence->trailingComment,
            closingComment: $sequence->closingComment,
        );
        $blockSequence->possibleAnchors = $sequence->possibleAnchors;
        $blockSequence->anchor = $sequence->anchor;
        $blockSequence->tag = $sequence->tag;

        $items = [];
        foreach ($sequence->data as $item) {
            $value = $item->value;
            if ($deepConvert) {
                $value = match (true) {
                    $value instanceof YamlFlowMapping => $this->flowMappingToBlockMapping($value, $deepConvert),
                    $value instanceof YamlFlowSequence => $this->flowSequenceToBlockSequence($value, $deepConvert),
                    default => $value,
                };
            }

            $blockItem = new YamlSequenceItem(
                format: new SequenceItemFormat(blankLinesBefore: '', whitespaceAfterIndicator: ' '),
                value: $value,
                parent: $blockSequence,
                lineComment: $item->lineComment,
                trailingComment: $item->trailingComment,
            );
            $blockItem->adoptChild($value);
            $items[] = $blockItem;
        }
        $blockSequence->data = $items;

        // The anchor index of the document still lists the flow sequence
        if ($sequence->anchor !== null) {
            $document = $sequence->parent;
            while ($document !== null && !$document instanceof YamlDocument) {
                $document = $document->parent;
            }
            $document?->forgetAnchors($sequence->anchor->name);
        }

        return $blockSequence;
    }
}
