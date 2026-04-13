<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml as SymfonyYaml;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Parser;

/**
 * @internal
 */
#[CoversNothing]
final class ParserTest extends TestCase
{
    #[DataProvider('yamlFilesProvider')]
    public function testParseAgainstYamlExtension(string $yamlFile): void
    {
        $this->assertEquals(
            yaml_parse_file($yamlFile),
            $this->toPlainData(new Parser()->parseFile($yamlFile)),
            \sprintf('Parsed data of `%s` does not match data returned from the PHP YAML extension.', basename($yamlFile)),
        );
    }

    #[DataProvider('yamlFilesProvider')]
    public function testParseAgainstSymfonyYaml(string $yamlFile): void
    {
        $this->assertEquals(
            SymfonyYaml::parseFile($yamlFile),
            $this->toPlainData(new Parser()->parseFile($yamlFile)),
            \sprintf('Parsed data of `%s` does not match data returned from the Symfony YAML component.', basename($yamlFile)),
        );
    }

    /**
     * @return iterable<array{0: string}>
     */
    public static function yamlFilesProvider(): iterable
    {
        $yamlFiles = glob(__DIR__.'/fixtures/parser/*.yaml');
        if ($yamlFiles === false) {
            throw new \RuntimeException('Failed to read YAML files from fixtures/parser directory.');
        }

        foreach ($yamlFiles as $yamlFile) {
            yield [
                $yamlFile,
            ];
        }
    }

    /**
     * Takes a YAML node and converts it to plain PHP data, resulting in the same value that the PHP and symfony YAML
     * parsers would return.
     *
     * @param YamlNode<mixed> $node
     */
    private function toPlainData(YamlNode $node): mixed
    {
        if ($node instanceof YamlDocument) {
            // YAML documents hold no plain data
            return $this->toPlainData($node->data);
        }

        if ($node instanceof YamlMapping/* || $node instanceof YamlSequence */) {
            $data = [];
            foreach ($node->keys as $key) {
                $data[$key] = $this->toPlainData($node[$key]);
            }

            return $data;
        }

        return $node->data;
    }
}
