<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlBoolean>
 */
class YamlBooleanDumper implements NodeDumperInterface
{
    public function willDump(): string
    {
        return YamlBoolean::class;
    }

    /**
     * @param YamlBoolean $node
     */
    public function dump(YamlNode $node, bool $forceRecreate): iterable
    {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $node->yaml->lines();

            return;
        }

        if ($node->lineComment !== null || $node->trailingComment !== null) {
            throw new DumperException('Not implemented.');
        }

        $word = $node->data ? 'true' : 'false';

        yield match ($node->format->letterCase) {
            LetterCase::LOWERCASE => $word,
            LetterCase::CAPITALIZED => ucfirst($word),
            LetterCase::UPPERCASE => strtoupper($word),
        };
    }
}
