<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

use YamlSurgeon\YamlReference;

class Block implements BlockInterface
{
    public private(set) bool $locked = false;

    public int $start {
        get {
            return $this->yaml->start;
        }
    }

    public int $length {
        get {
            // Fix PHPStan error, we require the yaml reference length to be set in the constructor
            /** @var int $length */
            $length = $this->yaml->length;

            return $length;
        }
        set {
            if ($this->locked) {
                throw new BlockLockedException('Block is already locked. Cannot change length.');
            }

            $this->yaml = $this->yaml->newFromSelf(
                start: $this->start,
                length: $value,
            );
        }
    }

    public function __construct(
        private YamlReference $yaml,
        public int $indent {
            set {
                if ($this->locked) {
                    throw new BlockLockedException('Block is already locked. Cannot change indent.');
                }

                $this->indent = $value;
            }
            get {
                // TODO: Check if needed
                return $this->indent;
            }
        },
    ) {
        if ($this->yaml->length === null) {
            throw new \InvalidArgumentException('Length of yaml reference must not be null when passed to a block');
        }
    }

    public function lock(): void
    {
        $this->locked = true;
    }

    public function read(?int $limit = null): string
    {
        $limit ??= $this->length;
        $limit = min($limit, $this->length);

        return $this->yaml->read($limit);
    }
}
