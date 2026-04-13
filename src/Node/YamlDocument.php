<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlNode<mixed>>
 */
class YamlDocument extends YamlNode
{
    public string $documentHeader {
        set {
            $this->documentHeader = $value;

            $this->markAsChanged();
        }
    }

    /**
     * @param YamlNode<mixed> $data
     */
    public function __construct(
        string $documentHeader,
        YamlNode $data,
        ?YamlReference $yaml = null,
    ) {
        // Prevent setting the parent, as yaml documents are the root element and have no parent element
        parent::__construct($data, null, $yaml);

        // Set initial document header without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('documentHeader')->setRawValue($this, $documentHeader);
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlDocument data must be an a YamlNode.');
        }
    }
}
