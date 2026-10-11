<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<null>
 */
class YamlNull extends YamlNode
{
    public NullFormat $format {
        set {
            $this->format = $value;

            $this->markAsChanged();
        }
    }

    public null $dataOnly {
        get => $this->data;
    }

    public function __construct(
        null $data = null,
        NullFormat $format = new NullFormat(),
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
        ?YamlNode $parent = null,
        ?YamlReference $yaml = null,
    ) {
        // Set the initial format without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('format')->setRawValue($this, $format);

        parent::__construct($data, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if ($data !== null) {
            throw new \InvalidArgumentException('YamlNull data must be null.');
        }
    }

    protected function onParentChanged(): void
    {
        // `[a, ]` reads back as `[a]`. This forces `[a, null]`.
        if ($this->format->type === NullType::EMPTY && $this->parent instanceof YamlFlowSequenceItem) {
            $this->format = $this->format->withType(NullType::WORD);
        }
    }
}
