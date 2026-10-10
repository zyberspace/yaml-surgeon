<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Dumper;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Parser;

/**
 * @internal
 */
#[CoversNothing]
final class DumperTest extends TestCase
{
    // TODO: Remove this constant once every fixture can be recreated
    /**
     * The numbers of the fixtures in "fixtures/parser/" that hold nodes we can not regenerate yet, alone or as a span.
     *
     * @var string[]
     */
    private const array UNRECREATABLE_FIXTURES = [
        '1',
        '3',
        '7-10',
        '14',
        '17-18',
        '20-21',
        '24-26',
        '28-38',
        '40-52',
        '54-57',
    ];

    #[DataProvider('provideAnUnchangedFileIsDumpedByteForByteCases')]
    public function testAnUnchangedFileIsDumpedByteForByte(string $fixture): void
    {
        $documents = new Parser()->parseFile($fixture);

        $this->assertSame(
            file_get_contents($fixture),
            new Dumper()->asString($documents),
            'An unchanged file should be dumped exactly as it was read.',
        );
    }

    /**
     * @return iterable<string, array{fixture: string}>
     */
    public static function provideAnUnchangedFileIsDumpedByteForByteCases(): iterable
    {
        $fixtures = glob(__DIR__.'/fixtures/*/*.{yaml,json,md}', GLOB_BRACE);
        if ($fixtures === false || $fixtures === []) {
            throw new \RuntimeException('No fixtures found.');
        }

        foreach ($fixtures as $fixture) {
            yield basename($fixture) => [
                'fixture' => $fixture,
            ];
        }
    }

    #[DataProvider('provideARecreatedFileIsDumpedByteForByteCases')]
    public function testARecreatedFileIsDumpedByteForByte(string $fixture): void
    {
        $documents = new Parser()->parseFile($fixture);

        $this->assertSame(
            file_get_contents($fixture),
            new Dumper()->asString($documents, forceRecreate: true),
            'A file regenerated from its nodes should be dumped exactly as it was read.',
        );
    }

    /**
     * @return iterable<string, array{fixture: string}>
     */
    public static function provideARecreatedFileIsDumpedByteForByteCases(): iterable
    {
        $unrecreatable = [];
        foreach (self::UNRECREATABLE_FIXTURES as $span) {
            [$first, $last] = explode('-', $span) + [1 => $span];
            foreach (range((int) $first, (int) $last) as $number) {
                $unrecreatable[$number] = true;
            }
        }

        $fixtures = glob(__DIR__.'/fixtures/parser/*.{yaml,json}', GLOB_BRACE);
        if ($fixtures === false || $fixtures === []) {
            throw new \RuntimeException('No fixtures found.');
        }

        foreach ($fixtures as $fixture) {
            if (isset($unrecreatable[(int) basename($fixture)])) {
                continue;
            }

            yield basename($fixture) => [
                'fixture' => $fixture,
            ];
        }
    }

    /**
     * @param \Closure(YamlDocumentCollection): void $edit
     */
    #[DataProvider('provideAnEditChangesOnlyWhatItTouchesCases')]
    public function testAnEditChangesOnlyWhatItTouches(string $yaml, \Closure $edit, string $expectedYaml): void
    {
        $documents = new Parser()->parseString($yaml);
        $edit($documents);

        $this->assertSame(
            $expectedYaml,
            new Dumper()->asString($documents),
            'Only the edited part of the file should change.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     edit: \Closure(YamlDocumentCollection): void,
     *     expectedYaml: string,
     * }>
     */
    public static function provideAnEditChangesOnlyWhatItTouchesCases(): iterable
    {
        yield 'value below two collections' => [
            'yaml' => <<<'YAML'
                a:
                    b: 1 # kept
                    c:
                        - x
                        -   y: 1
                            z: 2
                d:   2

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $a */
                $a = $documents[0]['a'];

                /** @var YamlSequence $c */
                $c = $a['c'];

                /** @var YamlMapping $item */
                $item = $c[1];
                $item['z']->data = 3;
            },
            'expectedYaml' => <<<'YAML'
                a:
                    b: 1 # kept
                    c:
                        - x
                        -   y: 1
                            z: 3
                d:   2

                YAML,
        ];

        yield 'root node of another file below a new key that needs quotes' => [
            'yaml' => <<<'YAML'
                a:
                    b: 1
                c: 2

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $a */
                $a = $documents[0]['a'];
                $a['true'] = new Parser()->parseString('x')[0]->data;
            },
            'expectedYaml' => <<<'YAML'
                a:
                    b: 1
                    'true': x
                c: 2

                YAML,
        ];

        yield 'removed key' => [
            'yaml' => <<<'YAML'
                a: 1
                b:
                  - x
                c: 3

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                unset($documents[0]['b']);
            },
            'expectedYaml' => <<<'YAML'
                a: 1
                c: 3

                YAML,
        ];

        yield 'collection moved into a sequence' => [
            'yaml' => <<<'YAML'
                list:
                - a
                map:
                    k: v
                    l: w

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlSequence $list */
                $list = $documents[0]['list'];
                $list[] = $documents[0]['map'];
            },
            'expectedYaml' => <<<'YAML'
                list:
                - a
                -
                    k: v
                    l: w
                map:
                    k: v
                    l: w

                YAML,
        ];

        yield 'mapping replacing a scalar behind the document marker' => [
            'yaml' => "--- 1\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->data = new Parser()->parseString("a: 1\n")[0]->data;
            },
            'expectedYaml' => "---\na: 1\n",
        ];
    }

    public function testANodeFromInsideTheFileIsDumpedAsTheRootNode(): void
    {
        $documents = new Parser()->parseString(<<<'YAML'
            a:
                b:
                    - x
                    -   y: 1
                        z: 2

            YAML);

        /** @var YamlMapping $a */
        $a = $documents[0]['a'];

        $this->assertSame(
            <<<'YAML'
                - x
                -   y: 1
                    z: 2

                YAML,
            new Dumper()->asString($a['b']),
            'A node from inside the file should lose the indentation it had there.',
        );
    }

    public function testNodesReadFromTheFileSystemKeepTheirBytesWhenTheFileIsReplaced(): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
        copy(__DIR__.'/fixtures/parser/0035_anchors_and_aliases.yaml', $filename);

        $documents = new Parser()->parseFile($filename, memoryThreshold: 0);
        new Dumper()->writeFile(new Parser()->parseString("replaced: true\n"), $filename);

        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/parser/0035_anchors_and_aliases.yaml',
            new Dumper()->asString($documents),
            'Nodes that read from the replaced file should still read the bytes they were parsed from.',
        );

        unlink($filename);
    }
}
