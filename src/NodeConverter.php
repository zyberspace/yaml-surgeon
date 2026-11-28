<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Node\TrailingComment;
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
            lineComment: $mapping->lineComment,
            trailingComment: $mapping->trailingComment,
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

            $format = new FlowMappingKeyValuePairFormat()->withKeyType($entry->format->keyType);

            if ($entry instanceof YamlMappingMergeKey) {
                $mergeKey = new YamlFlowMappingMergeKey(
                    $value,
                    format: $format,
                    lineComment: $entry->lineComment,
                    trailingComment: $entry->trailingComment,
                    parent: $flowMapping,
                );
                $mergeKey->adoptChild($value);
                $entries[] = $mergeKey;

                continue;
            }

            $keyAlias = $entry->keyAlias;
            $pair = new YamlFlowMappingKeyValuePair(
                $keyAlias ?? $entry->key,
                $value,
                format: $format,
                lineComment: $entry->lineComment,
                trailingComment: $entry->trailingComment,
                keyTag: $entry->keyTag,
                parent: $flowMapping,
            );
            $pair->adoptChild($value);
            if ($keyAlias !== null) {
                $pair->adoptChild($keyAlias);
            }
            $entries[] = $pair;
        }
        $flowMapping->data = $entries;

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
            lineComment: $sequence->lineComment,
            trailingComment: $sequence->trailingComment,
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
                $value,
                lineComment: $item->lineComment,
                trailingComment: $item->trailingComment,
                parent: $flowSequence,
            );
            $flowItem->adoptChild($value);
            $items[] = $flowItem;
        }
        $flowSequence->data = $items;

        return $flowSequence;
    }

    /**
     * Converts a flow mapping ({@see YamlFlowMapping}) into a block mapping ({@see YamlMapping}).
     *
     * Every flow collection below the mapping is converted as well, unless $deepConvert is false. The closing comment
     * becomes the trailing comment of the last value, and joins the trailing comment that value already has.
     *
     * @throws \InvalidArgumentException If the mapping has a closing comment but no entries, or if a key that would
     *                                   become a block mapping key carries an anchor.
     */
    public function flowMappingToBlockMapping(YamlFlowMapping $mapping, bool $deepConvert = true): YamlMapping
    {
        $this->guardKeyAnchors($mapping, $deepConvert);

        $blockMapping = new YamlMapping(
            lineComment: $mapping->lineComment,
            trailingComment: $mapping->trailingComment,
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

            $format = new MappingKeyValuePairFormat()->withKeyType($entry->format->keyType);

            if ($entry instanceof YamlFlowMappingMergeKey) {
                $mergeKey = new YamlMappingMergeKey(
                    $value,
                    format: $format,
                    lineComment: $entry->lineComment,
                    trailingComment: $entry->trailingComment,
                    parent: $blockMapping,
                );
                $mergeKey->adoptChild($value);
                $entries[] = $mergeKey;

                continue;
            }

            $keyAlias = $entry->keyAlias;
            $pair = new YamlMappingKeyValuePair(
                $keyAlias ?? $entry->key,
                $value,
                format: $format,
                lineComment: $entry->lineComment,
                trailingComment: $entry->trailingComment,
                keyTag: $entry->keyTag,
                parent: $blockMapping,
            );
            $pair->adoptChild($value);
            if ($keyAlias !== null) {
                $pair->adoptChild($keyAlias);
            }
            $entries[] = $pair;
        }
        $blockMapping->data = $entries;

        // Block style has no "}" to write the closing comment in front of, so it moves behind the last value
        $closingComment = $mapping->closingComment;
        if ($closingComment !== null) {
            $lastEntry = array_last($entries);
            if ($lastEntry === null) {
                throw new \InvalidArgumentException(
                    'A flow mapping without entries has no place for its closing comment in block style.',
                );
            }

            $trailingComment = $lastEntry->value->trailingComment;
            if ($trailingComment === null) {
                $lastEntry->value->trailingComment = new TrailingComment($closingComment->text)
                    ->withLeadingSpaces($closingComment->leadingSpaces)
                ;
            } else {
                $lastEntry->value->trailingComment = $trailingComment->withText(
                    $trailingComment->text."\n".$closingComment->text,
                );
            }
        }

        return $blockMapping;
    }

    /**
     * Converts a flow sequence ({@see YamlFlowSequence}) into a block sequence ({@see YamlSequence}).
     *
     * Every flow collection below the sequence is converted as well, unless $deepConvert is false. The closing comment
     * becomes the trailing comment of the last value, and joins the trailing comment that value already has.
     *
     * @throws \InvalidArgumentException If the sequence has a closing comment but no entries, or if a key that would
     *                                   become a block mapping key carries an anchor.
     */
    public function flowSequenceToBlockSequence(YamlFlowSequence $sequence, bool $deepConvert = true): YamlSequence
    {
        $this->guardKeyAnchors($sequence, $deepConvert);

        $blockSequence = new YamlSequence(
            lineComment: $sequence->lineComment,
            trailingComment: $sequence->trailingComment,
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
                $value,
                lineComment: $item->lineComment,
                trailingComment: $item->trailingComment,
                parent: $blockSequence,
            );
            $blockItem->adoptChild($value);
            $items[] = $blockItem;
        }
        $blockSequence->data = $items;

        // Block style has no "]" to write the closing comment in front of, so it moves behind the last value
        $closingComment = $sequence->closingComment;
        if ($closingComment !== null) {
            $lastEntry = array_last($items);
            if ($lastEntry === null) {
                throw new \InvalidArgumentException(
                    'A flow sequence without entries has no place for its closing comment in block style.',
                );
            }

            $trailingComment = $lastEntry->value->trailingComment;
            if ($trailingComment === null) {
                $lastEntry->value->trailingComment = new TrailingComment($closingComment->text)
                    ->withLeadingSpaces($closingComment->leadingSpaces)
                ;
            } else {
                $lastEntry->value->trailingComment = $trailingComment->withText(
                    $trailingComment->text."\n".$closingComment->text,
                );
            }
        }

        return $blockSequence;
    }

    /**
     * Refuses a key anchor before the conversion moves any value, so a refused conversion leaves the collection as it
     * was. Block style has no place for an anchor in front of a key.
     *
     * @throws \InvalidArgumentException If a key that would become a block mapping key carries an anchor.
     */
    private function guardKeyAnchors(YamlFlowMapping|YamlFlowSequence $collection, bool $deepConvert): void
    {
        foreach ($collection->data as $entry) {
            if ($entry instanceof YamlFlowMappingKeyValuePair && $entry->keyAnchor !== null) {
                throw new \InvalidArgumentException(\sprintf(
                    'A block mapping key can not carry an anchor. Remove the anchor "&%s" of the key "%s" first.',
                    $entry->keyAnchor->name,
                    $entry->key,
                ));
            }

            $value = $entry->value;
            if ($deepConvert && ($value instanceof YamlFlowMapping || $value instanceof YamlFlowSequence)) {
                $this->guardKeyAnchors($value, $deepConvert);
            }
        }
    }
}
