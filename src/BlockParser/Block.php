<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

class Block
{
    public private(set) bool $locked = false;

    public function __construct(
        public readonly int $start,
        public int $length {
            set {
                if ($this->locked) {
                    throw new BlockLockedException('Block is already locked. Cannot change length.');
                }

                $this->length = $value;
            }
        },
        public int $indention {
            set {
                if ($this->locked) {
                    throw new BlockLockedException('Block is already locked. Cannot change indention.');
                }

                $this->indention = $value;
            }
        },
    ) {
    }

    public function lock(): void {
        $this->locked = true;
    }
}
