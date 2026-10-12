<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<null, NullFormat>
 */
class YamlNull extends YamlNode
{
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
        parent::__construct($data, $format, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if ($data !== null) {
            throw new \InvalidArgumentException('YamlNull data must be null.');
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof NullFormat) {
            throw new \InvalidArgumentException('YamlNull format must be a NullFormat.');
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
