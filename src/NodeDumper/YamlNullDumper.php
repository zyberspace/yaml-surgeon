<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;

/**
 * @template-implements NodeDumperInterface<YamlNull>
 */
class YamlNullDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlNull::class;
    }

    /**
     * @param YamlNull $node
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        yield match ($node->format->type) {
            NullType::EMPTY => '',
            NullType::TILDE => '~',
            NullType::WORD => match ($node->format->letterCase) {
                LetterCase::CAPITALIZED => 'Null',
                LetterCase::UPPERCASE => 'NULL',
                default => 'null',
            },
        };
    }
}
