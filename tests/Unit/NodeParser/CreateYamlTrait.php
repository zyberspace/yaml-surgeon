<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

trait CreateYamlTrait
{
    private function createYaml(string $yaml, bool $setLength = false): YamlReference
    {
        return new YamlReference(new YamlDataHolder($yaml), length: $setLength ? mb_strlen($yaml) : null);
    }
}
