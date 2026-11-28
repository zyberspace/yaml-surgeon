<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Exception\ParserException;

/**
 * Reads the collections a merge key (`<<`) adds to its mapping, for {@see YamlMappingMergeKey} and
 * {@see YamlFlowMappingMergeKey}.
 */
trait MergeKeyTrait
{
    /**
     * Holds the collections whose entries this merge key adds to its mapping. A key in an earlier collection wins over
     * the same key in a later one.
     *
     * @var list<YamlFlowMapping|YamlFlowSequence|YamlMapping|YamlSequence>
     */
    public array $mergedCollections {
        get {
            // A sequence written as the value lists the collections to merge. A sequence behind an alias is merged
            // itself, with its indexes as keys, as in Symfony and the PHP YAML extension.
            if ($this->value instanceof YamlSequence || $this->value instanceof YamlFlowSequence) {
                $collections = [];
                foreach ($this->value as $item) {
                    $item = $item instanceof YamlAlias ? $item->data : $item;
                    if (
                        !$item instanceof YamlMapping
                        && !$item instanceof YamlFlowMapping
                        && !$item instanceof YamlSequence
                        && !$item instanceof YamlFlowSequence
                    ) {
                        throw new ParserException('Merge items must be arrays.', $this->yaml);
                    }

                    $collections[] = $item;
                }

                return $collections;
            }

            $value = $this->value instanceof YamlAlias ? $this->value->data : $this->value;
            if (
                !$value instanceof YamlMapping
                && !$value instanceof YamlFlowMapping
                && !$value instanceof YamlSequence
                && !$value instanceof YamlFlowSequence
            ) {
                throw new ParserException('YAML merge keys used with a scalar value instead of an array.', $this->yaml);
            }

            return [$value];
        }
    }

    /**
     * @var array<int|string, mixed>
     */
    public array $dataOnly {
        get {
            $collections = $this->mergedCollections;

            // An alias returns the array it built before, so the merges in a chain share their arrays
            $sources = [$this->value];
            if ($this->value instanceof YamlSequence || $this->value instanceof YamlFlowSequence) {
                $sources = [...$this->value];
            }

            $data = [];
            foreach ($sources as $index => $source) {
                // $mergedCollections refused an alias of anything but a collection
                /** @var array<int|string, mixed> $collectionData */
                $collectionData = $source instanceof YamlAlias ? $source->dataOnly : $collections[$index]->dataOnly;
                $data += $collectionData;
            }

            return $data;
        }
    }
}
