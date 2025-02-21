<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlStructure<mixed>
 */
class YamlDocument extends YamlStructure
{
    // Prevent setting the parent, as yaml documents are the root element and have no parent element
    public function __construct(YamlReference $yaml)
    {
        parent::__construct($yaml, null);
    }
}
