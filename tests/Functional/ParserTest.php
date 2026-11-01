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
        // Symfony throws `ParseException: Unable to parse … near "  below a blank line"`. A blank line inside a plain
        // scalar spanning lines folds to a line break for us, the way the spec and the PHP YAML extension read it,
        // and the way Symfony itself reads the quoted equivalent this fixture holds next to it.
        '0037_plain_scalar_over_a_blank_line.yaml',
        // Symfony hands a block scalar without a body a line break it was never written with, so `empty_folded`
        // reads as "\n" there and as "" here. The PHP YAML extension and the spec both resolve an empty body to the
        // empty string, in either style.
        '0038_folded_block_scalar_without_a_body.yaml',
        // Symfony throws `ParseException: The string "!!int 7" could not be parsed as it uses an unsupported
        // built-in tag`. It refuses `!!int`, `!!bool`, `!!null`, `!!seq` and `!!map` outright, needs
        // `Yaml::PARSE_CUSTOM_TAGS` for a `!Foo` and then hands back a TaggedValue instead of the value, and it
        // decodes `!!binary` where we keep the source text. Inside a TaggedValue it detects the type of a scalar, so
        // `!Foo 1` holds the int 1 where we read the string '1'. The PHP YAML extension resolves every row the way we
        // do.
        '0041_tags_the_symfony_component_refuses.yaml',
        // Symfony throws `ParseException: Multiple documents are not supported`. On a single document it drops the
        // whole `---` line, so `--- plain` reads as null and `--- |+` loses its chomping. The PHP YAML extension and
        // the spec read the content behind the marker as the root node, as we do.
        '0046_content_behind_the_document_marker.yaml',
        // Symfony merges every spelling of `<<`, so a quoted or tagged `<<` merges there too. For the spec and the PHP
        // YAML extension only a plain `<<` is a merge key, and the other spellings stay the ordinary key "<<", as
        // here. Otherwise a file could not hold the key "<<" at all.
        '0049_quoted_merge_keys_stay_plain_keys.yaml',
        // Symfony throws `ParseException: Multiple documents are not supported`
        '0058_documents_with_scalar_roots.yaml',
        // Symfony throws `ParseException: Multiple documents are not supported`
        '0059_documents_with_crlf_line_breaks.yaml',
        // Symfony drops the spaces of a line of spaces in front of the first content line of a block scalar, puts a
        // line break in front of a folded body that starts with a line indented deeper, and drops the line break
        // behind a line indented deeper when a blank line follows it. The PHP YAML extension and the spec keep all
        // three, as we do.
        '0060_block_scalar_lines_indented_deeper.yaml',
        // Symfony throws `ParseException: Unable to parse … near "plain"`, because the file holds several documents
        '0064_lines_behind_a_root_node.yaml',
        // Symfony throws `ParseException: The built-in tag "!!str" is not implemented` for a `!!str` with no value
        // behind it on its line, and `Unable to parse` for a blank line between a key and the value below it. The PHP
        // YAML extension reads both, as we do.
        '0065_comments_between_a_key_and_its_value.yaml',
        // Symfony throws `ParseException: Multiple documents are not supported`
        '0066_comments_next_to_the_document_marker.yaml',
        // Symfony throws `ParseException: The built-in tag "!!map" is not implemented`. The PHP YAML extension reads
        // the tag below the comment line, as we do.
        '0067_comment_lines_above_a_root_tag.yaml',
        // Symfony throws `ParseException: The built-in tag "!!map" is not implemented`. The PHP YAML extension reads
        // the tag in front of the comment, as we do.
        '0068_comments_behind_a_tag_below_its_key.yaml',
        // Symfony throws `ParseException: The built-in tag "!!map" is not implemented`. The PHP YAML extension reads
        // the tag in front of the comment, as we do.
        '0069_comments_behind_a_root_tag.yaml',
        // Symfony keeps the byte order mark in the first line, so it reads `\u{FEFF}# Settings of the app` as content
        // and throws `ParseException: Mapping values are not allowed in multi-line blocks`. The PHP YAML extension
        // removes the mark, as we do.
        '0072_byte_order_mark.yaml',
        // Symfony throws `ParseException: Mapping values are not allowed in multi-line blocks` on a comment behind
        // `%YAML`, and it refuses a `%TAG` directive outright. The PHP YAML extension reads both, as we do.
        '0073_directives_with_comments.yaml',
        // Symfony throws `ParseException: Unable to parse … near "... # end of one"`, because the file holds several
        // documents
        '0074_comments_around_document_markers.yaml',
    ];

    /**
     * Fixtures the PHP YAML extension reads differently, because it implements YAML 1.1 or refuses where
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
        // ": v". That is a scanner error, not a YAML 1.1 reading. See YamlStringParser::supports().
        '0034_colons_without_a_key.yaml',
        // The extension refuses six flow spellings Symfony reads: an entry that is nothing but a comma (`[,]`,
        // `[1,,2]`), a key whose colon is glued to the closer (`{b:}`), the two indicators that start nothing in
        // flow style (`[- x, '? y']`), a colon inside a plain value (`{a: b: c}`), and a plain key whose colon is
        // glued to a collection (`{a:[1,2]}`). All six are scanner errors in the extension, not a YAML 1.1 reading.
        '0032_flow_collections_the_extension_refuses.yaml',
        // The extension refuses a plain scalar that starts with "@", "`" or "*" even behind a "!!str" tag, where
        // Symfony reads the tag and the scalar as one string. That is a scanner error, not a YAML 1.1 reading. See
        // YamlStringParser::parse() and YamlMappingKeyValuePairParser::parse().
        '0045_reserved_indicators_and_aliases_behind_a_string_tag.yaml',
        // The extension merges an alias only. It drops a mapping written behind `<<:`, in flow and in block style,
        // and an anchored one as well, where Symfony merges all of them. See MergeKeyTrait::$mergedCollections.
        '0048_merge_keys_the_extension_drops.yaml',
        // The extension ends an anchor name at the first character that is not a letter, a digit, "-" or "_", so it
        // reads `[&v: 1]` as `[{'': 1}]` and refuses the rest, where Symfony reads the anchor `v:`. That is a scanner
        // limit, not a YAML 1.1 reading, because YAML 1.1 allows a ":" in an anchor name as well. See
        // AbstractNodeParser::stripAnchor().
        '0056_anchor_names_ending_in_a_colon_in_flow_style.yaml',
    ];

    #[DataProvider('yamlFilesProvider')]
    public function testParseAgainstYamlExtension(string $yamlFile): void
    {
        if (\in_array(basename($yamlFile), self::SKIP_YAML_EXTENSION, true)) {
            $this->markTestSkipped(basename($yamlFile).' is parsed differently by the PHP YAML extension.');
        }

        // var_export() keeps the actual PHP type visible, and it is the only way to compare `.nan`
        $this->assertSame(
            var_export(yaml_parse_file($yamlFile, -1), true),
            var_export(new Parser()->parseFile($yamlFile)->dataOnly, true),
            \sprintf('Parsed data of `%s` does not match data returned from the PHP YAML extension.', basename($yamlFile)),
        );
    }

    #[DataProvider('yamlFilesProvider')]
    public function testParseAgainstSymfonyYaml(string $yamlFile): void
    {
        if (\in_array(basename($yamlFile), self::SKIP_SYMFONY, true)) {
            $this->markTestSkipped(basename($yamlFile).' can not be parsed by the Symfony YAML component.');
        }

        // Symfony only ever returns a single document, so it is compared against the first one
        $this->assertSame(
            var_export(SymfonyYaml::parseFile($yamlFile), true),
            var_export(new Parser()->parseFile($yamlFile)[0]->dataOnly, true),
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
            if (str_ends_with($yamlFile, '.recreated.yaml')) {
                continue;
            }

            yield [
                $yamlFile,
            ];
        }
    }
}
