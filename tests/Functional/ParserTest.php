<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml as SymfonyYaml;
use YamlSurgeon\Parser;

/**
 * @internal
 */
#[CoversNothing]
final class ParserTest extends TestCase
{
    protected function setUp(): void
    {
        // TODO: Remove once current YAMl fixtures can be parsed again
        $this->markTestSkipped('Disabled for now.');
    }

    #[DataProvider('yamlFilesProvider')]
    public function testParseAgainstYamlExtension(string $yamlFile): void
    {
        $this->assertEquals(
            yaml_parse_file($yamlFile),
            new Parser()->parseFile($yamlFile)->data->data, // Two times `data` because top data is the YamlDocument
            \sprintf('Parsed data of `%s` does not match data returned from the PHP YAML extension.', basename($yamlFile)),
        );
    }

    #[DataProvider('yamlFilesProvider')]
    public function testParseAgainstSymfonyYaml(string $yamlFile): void
    {
        $this->assertEquals(
            SymfonyYaml::parseFile($yamlFile),
            new Parser()->parseFile($yamlFile)->data->data, // Two times `data` because top data is the YamlDocument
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
}
