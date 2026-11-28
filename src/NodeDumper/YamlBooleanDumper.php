<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlBoolean>
 */
class YamlBooleanDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteBlockScalarTrait;

    public function willDump(): string
    {
        return YamlBoolean::class;
    }

    /**
     * @param YamlBoolean $node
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

        $word = $node->data ? 'true' : 'false';
        $text = match ($node->format->letterCase) {
            LetterCase::LOWERCASE => $word,
            LetterCase::CAPITALIZED => ucfirst($word),
            LetterCase::UPPERCASE => strtoupper($word),
        };

        $blockScalar = $node->format->blockScalar;
        if ($blockScalar !== null) {
            yield from $this->writeBlockScalar($text, $blockScalar, $node->trailingComment, $options, $indent, $column);

            return;
        }

        yield $text;
    }
}
