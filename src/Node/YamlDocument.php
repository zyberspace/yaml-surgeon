<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlStructure<YamlStructure<mixed>>
 */
class YamlDocument extends YamlStructure
{
    public string $documentHeader {
        set {
            $this->documentHeader = $value;

            $this->markAsChanged();
        }
    }

    /**
     * @param YamlStructure<mixed> $data
     */
    public function __construct(YamlReference $yaml, YamlStructure $data)
    {
        // Prevent setting the parent, as yaml documents are the root element and have no parent element
        parent::__construct($yaml, $data, null);
    }
}
