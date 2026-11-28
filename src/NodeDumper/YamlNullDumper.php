<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;

/**
 * @template-implements NodeDumperInterface<YamlNull>
 */
class YamlNullDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteBlockScalarTrait;

    public function willDump(): string
    {
        return YamlNull::class;
    }

    /**
     * @param YamlNull $node
     */
    public function dump(
        YamlNode $node,
        DumpOptions $options,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$options->forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        $text = match ($node->format->type) {
            NullType::EMPTY => '',
            NullType::TILDE => '~',
            NullType::WORD => match ($node->format->letterCase) {
                LetterCase::CAPITALIZED => 'Null',
                LetterCase::UPPERCASE => 'NULL',
                default => 'null',
            },
        };

        $blockScalar = $node->format->blockScalar;
        if ($blockScalar !== null) {
            yield from $this->writeBlockScalar($text, $blockScalar, $node->trailingComment, $options, $indent, $column);

            return;
        }

        yield $text;
    }
}
