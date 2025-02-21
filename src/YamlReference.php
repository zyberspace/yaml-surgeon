<?php

declare(strict_types=1);

namespace YamlSurgeon;

readonly class YamlReference
{
    public function __construct(
        private YamlDataHolder $yaml,
        private int $start = 0,
        private ?int $length = null,
    ) {
    }

    public function __toString(): string
    {
        return $this->yaml->get($this->start, $this->length);
    }
}
