<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlStructure;

class Parser
{
    public function parseFile(string $filename): YamlStructure
    {
        return $this->doParse(new YamlDataHolder(filepath: $filename));
    }

    public function parse(string $yaml): YamlStructure
    {
        return $this->doParse(new YamlDataHolder(yamlString: $yaml));
    }

    protected function doParse(YamlDataHolder $yaml): YamlStructure
    {
        $reflection = new \ReflectionClass(YamlDocument::class);

        // Init YamlDocument as the most parent object
        /** @var YamlDocument $lazy */
        $lazy = $reflection->newLazyGhost($this->initializeYamlStructure(...));
        $reflection->getProperty('parent')->setRawValueWithoutLazyInitialization($lazy, null);
        $reflection->getProperty('yaml')->setRawValueWithoutLazyInitialization($lazy, new YamlReference($yaml));

        return $lazy;
    }

    protected function initializeYamlStructure(YamlStructure $structure): void
    {
        $reflection = new \ReflectionClass($structure);
        $reflection->getProperty('data')->setRawValue($structure, yaml_parse((string) $structure->yaml));
    }
}
