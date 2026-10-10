<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlBoolean>
 */
class YamlBooleanDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlBoolean::class;
    }

    /**
     * @param YamlBoolean $node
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

        $word = $node->data ? 'true' : 'false';

        yield match ($node->format->letterCase) {
            LetterCase::LOWERCASE => $word,
            LetterCase::CAPITALIZED => ucfirst($word),
            LetterCase::UPPERCASE => strtoupper($word),
        };
    }
}
