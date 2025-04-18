<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlStructure<YamlStructure<mixed>>
 */
class YamlDocument extends YamlStructure
{
    public function __construct(
        YamlReference $yaml,
        public string $documentHeader = '' {
            set {
                $this->documentHeader = $value;

                $this->markAsChanged();
            }
        },
    ) {
        // Prevent setting the parent, as yaml documents are the root element and have no parent element
        parent::__construct($yaml, null);
    }
}
