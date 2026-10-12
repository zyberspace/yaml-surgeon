<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlNode<mixed>, DocumentFormat>
 *
 * @template-implements \ArrayAccess<int|string, YamlNode<mixed>>
 */
class YamlDocument extends YamlNode implements \ArrayAccess
{
    use ForwardingArrayAccessTrait;

    /**
     * Holds the comment lines behind a root node that is no block collection, such as `# end` of `[1, 2]` over
     * `# end`. A root block collection holds its own in its `$closingComment`.
     */
    public ?Comment $closingComment {
        set {
            if ($value !== null) {
                $value->parent = $this;
            }

            $this->closingComment = $value;

            $this->markAsChanged();
        }
    }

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
     * Holds every anchored node found so far, indexed by the anchor name, with the latest definition first.
     *
     * Filled by {@see self::discoverAnchors()}.
     *
     * @var array<string, list<YamlNode<mixed>>>
     */
    private array $anchors = [];

    /**
     * @param YamlNode<mixed> $data
     */
    public function __construct(
        YamlNode $data = new YamlNull(),
        DocumentFormat $format = new DocumentFormat(),
        string $documentHeader = '',
        string $documentFooter = '',
        ?Comment $closingComment = null,
        ?YamlDocumentCollection $parent = null,
        ?YamlReference $yaml = null,
    ) {
        // Set the initial values without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('documentHeader')->setRawValue($this, $documentHeader);
        $reflection->getProperty('documentFooter')->setRawValue($this, $documentFooter);
        $reflection->getProperty('closingComment')->setRawValue($this, $closingComment);

        if ($closingComment !== null) {
            $closingComment->parent = $this;
        }

        parent::__construct($data, $format, parent: $parent, yaml: $yaml);
    }

    /**
     * @return null|YamlNode<mixed>
     */
    public function findAnchoredNode(string $name, int $beforeOffset): ?YamlNode
    {
        if (!isset($this->anchors[$name])) {
            $this->discoverAnchors($name);
        }

        foreach ($this->anchors[$name] as $anchoredNode) {
            // @phpstan-ignore property.nonObject (All nodes in this list have an anchor)
            if ($anchoredNode->anchor->start > $beforeOffset) {
                continue;
            }

            return $anchoredNode;
        }

        return null;
    }

    /**
     * Resets discovery for the passed anchor names. Called when a node's anchor changes, with both its old and new
     * name.
     */
    public function forgetAnchors(string ...$names): void
    {
        foreach ($names as $name) {
            unset($this->anchors[$name]);
        }
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlDocument data must be an a YamlNode.');
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof DocumentFormat) {
            throw new \InvalidArgumentException('YamlDocument format must be a DocumentFormat.');
        }
    }

    /**
     * @param YamlNode<mixed> $oldData
     * @param YamlNode<mixed> $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
        $this->adoptChild($newData);
    }

    /**
     * Walks the whole document in search of the anchors with the wanted name, of which there may be several. It uses
     * {@see PossibleAnchorsInterface::$possibleAnchors} to skip parsing the branches that can not define the anchor.
     */
    private function discoverAnchors(string $name): void
    {
        $this->anchors[$name] = [];

        // Check the root node first, because its anchor comes before every anchor below it
        if ($this->data->anchor?->name === $name) {
            $this->anchors[$name][] = $this->data;
        }

        $this->collectAnchors($this->data, $name);
    }

    /**
     * @param YamlNode<mixed> $node
     */
    private function collectAnchors(YamlNode $node, string $name): void
    {
        if (
            !$node instanceof YamlMapping
            && !$node instanceof YamlFlowMapping
            && !$node instanceof YamlSequence
            && !$node instanceof YamlFlowSequence
        ) {
            return;
        }

        // The walk reads the entries and does not iterate the node. Iterating a mapping reads the keys of its merge
        // keys, so it would read aliases, start a second walk and find the merged nodes a second time.
        foreach ($node->data as $entry) {
            $child = $entry->value;
            if ($child->anchor?->name === $name) {
                array_unshift($this->anchors[$name], $child);
            }

            if ($child instanceof PossibleAnchorsInterface && \in_array($name, $child->possibleAnchors, true)) {
                $this->collectAnchors($child, $name);
            }
        }
    }
}
