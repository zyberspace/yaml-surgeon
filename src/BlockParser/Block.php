<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

use YamlSurgeon\YamlDataHolder;

class Block
{
    public private(set) bool $locked = false;

    public function __construct(
        private readonly YamlDataHolder $yaml,
        public readonly int $start,
        public int $length {
            set {
                if ($this->locked) {
                    throw new BlockLockedException('Block is already locked. Cannot change length.');
                }

                $this->length = $value;
            }
        },
        public int $indent {
            set {
                if ($this->locked) {
                    throw new BlockLockedException('Block is already locked. Cannot change indent.');
                }

                $this->indent = $value;
            }
        },
    ) {
    }

    public function lock(): void {
        $this->locked = true;
    }

    public function read(?int $limit = null): string
    {
        return $this->yaml->seekAndRead($this->start, $limit ?? $this->length);
    }
}
