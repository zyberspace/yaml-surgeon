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

    public string $documentFooter {
        set {
            $this->documentFooter = $value;

            $this->markAsChanged();
        }
    }

    public string $raw {
        get => (string) $this->yaml;
    }

    public mixed $dataOnly {
        get => $this->data->dataOnly;
    }

    /**
     * @param YamlNode<mixed> $data
     */
    public function __construct(
        string $documentHeader,
        string $documentFooter,
        YamlNode $data,
        YamlDocumentCollection $parent,
        ?YamlReference $yaml = null,
    ) {
        parent::__construct($data, $parent, $yaml);

        // Set initial document header and footer without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('documentHeader')->setRawValue($this, $documentHeader);
        $reflection->getProperty('documentFooter')->setRawValue($this, $documentFooter);
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlDocument data must be an a YamlNode.');
        }
    }
}
