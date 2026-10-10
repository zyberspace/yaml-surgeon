<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Exception\DumperException;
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
        bool $isMidLine = false,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $isMidLine);

            return;
        }

        if ($node->lineComment !== null || $node->trailingComment !== null) {
            throw new DumperException('Not implemented.');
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
