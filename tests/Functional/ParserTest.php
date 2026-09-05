<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml as SymfonyYaml;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Parser;

/**
 * @internal
 */
#[CoversNothing]
final class ParserTest extends TestCase
{
    /**
     * Fixtures that the Symfony YAML component can not parse, so there is nothing to diff against.
     *
     * @var string[]
     */
    private const array SKIP_SYMFONY = [
        // Symfony throws `ParseException: Multiple documents are not supported`
        '0005_multiple_documents.yaml',
        // Symfony throws `ParseException: Unable to parse … near "..."`
        '0006_documents_with_directives.yaml',
        // Symfony throws `ParseException: Multiple documents are not supported`
        '0015_empty_documents.yaml',
        // Symfony drops the trailing line break of a block scalar that ends a sequence entry another entry follows,
        // so the very same `run: |` reads as "composer testall" here and "composer install\n" one entry above. The
        // PHP YAML extension keeps the line break in both, as does the spec's clip chomping.
        '0026_block_scalar_in_a_sequence_entry.yaml',
    ];

    /**
     * Fixtures the PHP YAML extension reads differently because it implements YAML 1.1, or refuses outright where
     * Symfony is lenient, so there is nothing to diff against.
     *
     * @var string[]
     */
    private const array SKIP_YAML_EXTENSION = [
        // YAML 1.1 reads a leading zero as octal, so the extension returns 493 for `0755` where YAML 1.2 (and Symfony)
        // keep the ambiguous value a string. See the leading zero rule in YamlNumberParser::supports().
        '0007_numbers_with_leading_zeros.yaml',
        // YAML 1.1 requires a dot in the mantissa and a sign on the exponent, so the extension keeps `1e3` and friends
        // strings where YAML 1.2 (and Symfony) read them as floats. See YamlNumberParser::FLOAT_PATTERN.
        '0016_exponential_numbers.yaml',
        // YAML 1.1 has no `0o` prefix, so the extension returns the string `0o14` where YAML 1.2 (and Symfony) read
        // the octal 12. See YamlNumberParser::OCTAL_PATTERN.
        '0018_octal_numbers.yaml',
        // YAML 1.1 has `yes`, `no`, `on`, `off`, `y` and `n` as booleans, so the extension returns booleans where
        // YAML 1.2 (and Symfony) keep them strings. See YamlBooleanParser::supports().
        '0013_yaml_1_1_booleans_stay_strings.yaml',
        // YAML 1.1 spells the null and boolean literals in three casings only, so the extension returns the strings
        // `nUlL`, `tRuE` and `fAlSe` where Symfony resolves them. See YamlNullParser::supports().
        '0014_mixed_case_null_and_booleans.yaml',
        // The extension refuses a "-" on the key's line with "block sequence entries are not allowed in this
        // context", where Symfony reads the value as the plain scalar it is. See
        // YamlMappingKeyValuePairParser::parse(), which picks the string parser for exactly that spelling.
        '0023_dash_on_the_keys_line.yaml',
        // The extension refuses a colon without a key in front of it, where Symfony reads the plain scalars ":" and
        // ": v". A scanner error there, not a YAML 1.1 reading. See YamlStringParser::supports().
        '0034_colons_without_a_key.yaml',
        // The extension refuses five flow spellings Symfony reads: an entry that is nothing but a comma (`[,]`,
        // `[1,,2]`), a key whose colon is glued to the closer (`{b:}`), the two indicators that start nothing in
        // flow style (`[- x, '? y']`), and a colon inside a plain value (`{a: b: c}`). All five are scanner errors
        // there, not a YAML 1.1 reading.
        '0032_flow_collections_the_extension_refuses.yaml',
    ];

    #[DataProvider('yamlFilesProvider')]
    public function testParseAgainstYamlExtension(string $yamlFile): void
    {
        if (\in_array(basename($yamlFile), self::SKIP_YAML_EXTENSION, true)) {
            $this->markTestSkipped(basename($yamlFile).' is parsed differently by the PHP YAML extension.');
        }

        // var_export() because we want to check for the actual PHP type. Also the only way to test `.nan`.
        $this->assertSame(
            var_export(yaml_parse_file($yamlFile, -1), true),
            var_export($this->toPlainData(new Parser()->parseFile($yamlFile)), true),
            \sprintf('Parsed data of `%s` does not match data returned from the PHP YAML extension.', basename($yamlFile)),
        );
    }

    #[DataProvider('yamlFilesProvider')]
    public function testParseAgainstSymfonyYaml(string $yamlFile): void
    {
        if (\in_array(basename($yamlFile), self::SKIP_SYMFONY, true)) {
            $this->markTestSkipped(basename($yamlFile).' can not be parsed by the Symfony YAML component.');
        }

        // Symfony only ever returns a single document, so compare it against the first one.
        $this->assertSame(
            var_export(SymfonyYaml::parseFile($yamlFile), true),
            var_export($this->toPlainData(new Parser()->parseFile($yamlFile)[0]), true),
            \sprintf('Parsed data of `%s` does not match data returned from the Symfony YAML component.', basename($yamlFile)),
        );
    }

    /**
     * @return iterable<array{0: string}>
     */
    public static function yamlFilesProvider(): iterable
    {
        // Find YAML and JSON files. We can parse both (JSON is a subset of YAML).
        $yamlFiles = glob(__DIR__.'/fixtures/parser/*.{yaml,json}', GLOB_BRACE);
        if ($yamlFiles === false) {
            throw new \RuntimeException('Failed to read YAML files from fixtures/parser directory.');
        }
        sort($yamlFiles);

        foreach ($yamlFiles as $yamlFile) {
            yield [
                $yamlFile,
            ];
        }
    }

    /**
     * Takes a YAML node and converts it to plain PHP data, resulting in the same value that the PHP and Symfony YAML
     * parsers would return.
     *
     * @param YamlNode<mixed> $node
     */
    private function toPlainData(YamlNode $node): mixed
    {
        if ($node instanceof YamlDocumentCollection) {
            $data = [];
            foreach ($node as $document) {
                $data[] = $this->toPlainData($document);
            }

            return $data;
        }

        if ($node instanceof YamlDocument) {
            // YAML documents hold no plain data
            return $this->toPlainData($node->data);
        }

        if (
            $node instanceof YamlMapping
            || $node instanceof YamlSequence
            || $node instanceof YamlFlowMapping
            || $node instanceof YamlFlowSequence
        ) {
            $data = [];
            foreach ($node as $key => $value) {
                $data[$key] = $this->toPlainData($value);
            }

            return $data;
        }

        return $node->data;
    }
}
