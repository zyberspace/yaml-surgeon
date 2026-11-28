<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Dumper;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\Parser;

/**
 * @internal
 */
#[CoversNothing]
final class DumperTest extends TestCase
{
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
            if (str_ends_with($fixture, '.recreated.yaml')) {
                continue;
            }

            yield basename($fixture) => [
                'fixture' => $fixture,
            ];
        }
    }

    #[DataProvider('provideARecreatedFileIsDumpedByteForByteCases')]
    public function testARecreatedFileIsDumpedByteForByte(string $fixture, string $expectedFixture): void
    {
        $documents = new Parser()->parseFile($fixture);

        $this->assertSame(
            file_get_contents($expectedFixture),
            new Dumper()->asString($documents, forceRecreate: true),
            'A file regenerated from its nodes should match its ".recreated.yaml" fixture, or else the file itself.',
        );
    }

    /**
     * @return iterable<string, array{fixture: string, expectedFixture: string}>
     */
    public static function provideARecreatedFileIsDumpedByteForByteCases(): iterable
    {
        $fixtures = glob(__DIR__.'/fixtures/parser/*.{yaml,json}', GLOB_BRACE);
        if ($fixtures === false || $fixtures === []) {
            throw new \RuntimeException('No fixtures found.');
        }

        foreach ($fixtures as $fixture) {
            if (str_ends_with($fixture, '.recreated.yaml')) {
                continue;
            }

            $recreatedFixture = \dirname($fixture).'/'.basename($fixture, '.yaml').'.recreated.yaml';

            yield basename($fixture) => [
                'fixture' => $fixture,
                'expectedFixture' => is_file($recreatedFixture) ? $recreatedFixture : $fixture,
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
                $format = new NumberFormat();
                $mapping = new YamlMapping();
                $mapping['a'] = new YamlNumber(1, format: $format);
                $documents[0]->data = $mapping;
            },
            'expectedYaml' => "---\na: 1\n",
        ];

        yield 'document built in code added behind the last one' => [
            'yaml' => "a: 1\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                $mapping = new YamlMapping();
                $mapping['b'] = new YamlNumber(-2.5);
                $mapping['c'] = new YamlString('true');
                $documents[] = new YamlDocument($mapping);
            },
            'expectedYaml' => <<<'YAML'
                a: 1
                ---
                b: -2.5
                c: 'true'

                YAML,
        ];

        yield 'strings from block style moved into flow collections' => [
            'yaml' => <<<'YAML'
                a: x, y
                b: |
                  line
                c: plain
                d: other
                s: [1]
                m: {k: v}

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $s */
                $s = $documents[0]['s'];
                $s[] = $documents[0]['a'];
                $s[] = $documents[0]['b'];
                $s[] = $documents[0]['c'];

                /** @var YamlFlowMapping $m */
                $m = $documents[0]['m'];
                $m['l'] = $documents[0]['d'];
            },
            'expectedYaml' => <<<'YAML'
                a: x, y
                b: |
                  line
                c: plain
                d: other
                s: [1, 'x, y', "line\n", plain]
                m: {k: v, l: other}

                YAML,
        ];

        yield 'mapping without braces moved out of its flow sequence' => [
            'yaml' => <<<'YAML'
                s: [a: b, c: d]
                f: [1]

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $s */
                $s = $documents[0]['s'];

                /** @var YamlFlowSequence $f */
                $f = $documents[0]['f'];
                $f[] = $s[1];

                $documents[0]['x'] = $s[0];
            },
            'expectedYaml' => <<<'YAML'
                s: [a: b, c: d]
                f: [1, c: d]
                x: {a: b}

                YAML,
        ];

        yield 'item of a flow sequence spanning lines' => [
            'yaml' => <<<'YAML'
                ports: [
                  80,
                  443,
                ]

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $ports */
                $ports = $documents[0]['ports'];
                $ports[0]->data = 8080;
            },
            'expectedYaml' => <<<'YAML'
                ports: [
                  8080,
                  443,
                ]

                YAML,
        ];

        yield 'mapping holding a flow sequence spanning lines copied two columns deeper' => [
            'yaml' => <<<'YAML'
                a:
                  b: 1
                map:
                    k: [
                        1,
                    ]

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $map */
                $map = $documents[0]['map'];

                /** @var YamlFlowSequence $k */
                $k = $map['k'];
                $k[0]->data = 2;

                /** @var YamlMapping $a */
                $a = $documents[0]['a'];
                $a['c'] = $map;
            },
            'expectedYaml' => <<<'YAML'
                a:
                  b: 1
                  c:
                      k: [
                          2,
                      ]
                map:
                    k: [
                        2,
                    ]

                YAML,
        ];

        yield 'keys and values of a flow mapping that need another spelling' => [
            'yaml' => "m: {a:[1, 2], 'b':3, c:}\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowMapping $m */
                $m = $documents[0]['m'];
                $format = new NumberFormat();
                $m['a'] = new YamlNumber(7, format: $format);
                $m['c'] = new YamlNumber(8, format: $format);
                $m['d, e'] = new YamlNumber(9, format: $format);
                $m['<<'] = new YamlNumber(10, format: $format);
            },
            'expectedYaml' => "m: {a: 7, 'b':3, c: 8, 'd, e': 9, '<<': 10}\n",
        ];

        yield 'new text of scalars broken at a line break column' => [
            'yaml' => <<<'YAML'
                a:
                  text: >
                    The old text was written by hand and broken where the line reached column
                    eighty.
                  plain: The old plain text was written by hand too and broken where its line
                    reached column eighty.
                b: 1

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $a */
                $a = $documents[0]['a'];
                $a['text']->data = 'The new text is longer than the old one, so the dumper has to break it into more '
                    ."lines than before, at the column the file was written with.\n";
                $a['plain']->data = 'The new text is longer than the old one, so the dumper has to break it into '
                    .'more lines than before, at the column the file was written with.';
            },
            'expectedYaml' => <<<'YAML'
                a:
                  text: >
                    The new text is longer than the old one, so the dumper has to break it into
                    more lines than before, at the column the file was written with.
                  plain: The new text is longer than the old one, so the dumper has to break it
                    into more lines than before, at the column the file was written with.
                b: 1

                YAML,
        ];

        yield 'new text of a folded scalar moved two levels deeper' => [
            'yaml' => <<<'YAML'
                text: >-
                  The old text was written by hand and broken where the line reached column
                  eighty.
                deep:
                  deeper:
                    key: 1

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $deep */
                $deep = $documents[0]['deep'];

                /** @var YamlMapping $deeper */
                $deeper = $deep['deeper'];
                $deeper['text'] = $documents[0]['text'];
                $deeper['text']->data = 'The new text is longer than the old one, so the dumper has to break it into '
                    .'more lines than before, at the column the file was written with.';
            },
            'expectedYaml' => <<<'YAML'
                text: >-
                  The old text was written by hand and broken where the line reached column
                  eighty.
                deep:
                  deeper:
                    key: 1
                    text: >-
                      The new text is longer than the old one, so the dumper has to break it
                      into more lines than before, at the column the file was written with.

                YAML,
        ];

        yield 'pair added to a mapping without braces' => [
            'yaml' => "s: [a: b, c]\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $s */
                $s = $documents[0]['s'];

                /** @var YamlFlowMapping $mapping */
                $mapping = $s[0];
                $format = new StringFormat();
                $mapping['d'] = new YamlString('e', format: $format);
            },
            'expectedYaml' => "s: [{a: b, d: e}, c]\n",
        ];

        yield 'empty null moved into a flow sequence' => [
            'yaml' => <<<'YAML'
                s: [x]
                n:

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $s */
                $s = $documents[0]['s'];
                $s[] = $documents[0]['n'];
            },
            'expectedYaml' => <<<'YAML'
                s: [x, null]
                n:

                YAML,
        ];

        yield 'folded block scalar edited to two lines' => [
            'yaml' => <<<'YAML'
                a:
                    script: >
                        composer install
                    after: 1

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $a */
                $a = $documents[0]['a'];
                $a['script']->data = "composer update\ncomposer test";
            },
            'expectedYaml' => <<<'YAML'
                a:
                    script: >-
                        composer update

                        composer test
                    after: 1

                YAML,
        ];

        yield 'anchored value and merge key regenerated' => [
            'yaml' => <<<'YAML'
                base: &base
                  a: 1
                other: &other
                  b: 2
                use:
                  <<: *base
                  c: &c !!int 3
                  d: *c

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $use */
                $use = $documents[0]['use'];
                $use['c']->data = 4;

                /** @var YamlMappingMergeKey $mergeKey */
                $mergeKey = $use->data[0];
                $mergeKey->value = new YamlAlias('other');
            },
            'expectedYaml' => <<<'YAML'
                base: &base
                  a: 1
                other: &other
                  b: 2
                use:
                  <<: *other
                  c: &c !!int 4
                  d: *c

                YAML,
        ];

        yield 'properties and comments set on values that were never read' => [
            'yaml' => <<<'YAML'
                a: foo
                # About b
                b:
                  c: 1

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]['a']->anchor = new Anchor('x');
                $documents[0]['a']->tag = new Tag('!!str');
                $documents[0]['b']->lineComment = null;
            },
            'expectedYaml' => <<<'YAML'
                a: &x !!str foo
                b:
                  c: 1

                YAML,
        ];

        yield 'tags removed from values that read as another type without them' => [
            'yaml' => <<<'YAML'
                version: !!str 2.0
                empty: !!str
                custom: !Foo 1
                port: !!float 80
                kept: !!str abc
                errors:
                  !!str 404: Not Found

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]['version']->tag = null;
                $documents[0]['empty']->tag = null;
                $documents[0]['custom']->tag = null;
                $documents[0]['port']->tag = null;
                $documents[0]['kept']->tag = null;

                /** @var YamlMapping $errors */
                $errors = $documents[0]['errors'];

                /** @var YamlMappingKeyValuePair $pair */
                $pair = $errors->data[0];
                $pair->keyTag = null;
            },
            'expectedYaml' => <<<'YAML'
                version: '2.0'
                empty: ''
                custom: '1'
                port: 80.0
                kept: abc
                errors:
                  '404': Not Found

                YAML,
        ];

        yield 'values below comment lines and their tag regenerated' => [
            'yaml' => <<<'YAML'
                services:
                  # Loaded from the env file
                  !!map
                  db: postgres
                list:
                  -
                    # The default
                    !!str
                    a

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $services */
                $services = $documents[0]['services'];
                $services['db']->data = 'mysql';
                $services['cache'] = new Parser()->parseString('redis')[0]->data;

                /** @var YamlSequence $list */
                $list = $documents[0]['list'];
                $list[0]->data = 'b';
            },
            'expectedYaml' => <<<'YAML'
                services:
                  # Loaded from the env file
                  !!map
                  db: mysql
                  cache: redis
                list:
                  -
                    # The default
                    !!str
                    b

                YAML,
        ];

        yield 'commented values regenerated' => [
            'yaml' => <<<'YAML'
                # Database
                db: # Settings below
                  host: localhost  # Overridden in production
                                   # by an environment variable
                  # Connections
                  # per worker:
                  #   pool: 10
                  pool: 5
                list:
                  # First
                  - a # The first entry
                # Closing comment

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $db */
                $db = $documents[0]['db'];
                $db['host']->data = 'db.example.com';
                $db['pool']->data = 6;

                /** @var YamlSequence $list */
                $list = $documents[0]['list'];
                $list[0]->data = 'b';
            },
            'expectedYaml' => <<<'YAML'
                # Database
                db: # Settings below
                  host: db.example.com  # Overridden in production
                                        # by an environment variable
                  # Connections
                  # per worker:
                  #   pool: 10
                  pool: 6
                list:
                  # First
                  - b # The first entry
                # Closing comment

                YAML,
        ];

        yield 'commented flow collections edited' => [
            'yaml' => <<<'YAML'
                ports: [
                  # Web
                  80, # HTTP
                      # plain
                  443 # TLS
                  , 8080,
                  # nothing follows
                ]
                map: {a: # behind the colon
                  1, b: 2}

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $ports */
                $ports = $documents[0]['ports'];
                $ports[2]->data = 8081;

                /** @var YamlFlowMapping $map */
                $map = $documents[0]['map'];
                $map['b']->data = 3;
            },
            'expectedYaml' => <<<'YAML'
                ports: [
                  # Web
                  80, # HTTP
                      # plain
                  443 # TLS
                  , 8081,
                  # nothing follows
                ]
                map: {a: # behind the colon
                  1, b: 3}

                YAML,
        ];

        yield 'flow collections edited in front of comment lines without a trailing comma' => [
            'yaml' => <<<'YAML'
                scalar: {a: b
                  # behind the scalar
                }
                nested: {a: [1]
                  # behind the collection
                }
                list: [1, 2 # two
                            # still two
                  # end
                ]

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowMapping $scalar */
                $scalar = $documents[0]['scalar'];
                $scalar['a']->data = 'c';

                /** @var YamlFlowMapping $nested */
                $nested = $documents[0]['nested'];

                /** @var YamlFlowSequence $inner */
                $inner = $nested['a'];
                $inner[0]->data = 5;

                /** @var YamlFlowSequence $list */
                $list = $documents[0]['list'];
                $list[1]->data = 3;
            },
            'expectedYaml' => <<<'YAML'
                scalar: {a: c
                  # behind the scalar
                }
                nested: {a: [5]
                  # behind the collection
                }
                list: [1, 3 # two
                            # still two
                  # end
                ]

                YAML,
        ];

        yield 'comments added to a flow sequence' => [
            'yaml' => <<<'YAML'
                s: [1, 2]
                t: [x, y]

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $s */
                $s = $documents[0]['s'];
                $s[0]->trailingComment = new TrailingComment('one');

                /** @var YamlFlowSequence $t */
                $t = $documents[0]['t'];
                $t[1]->lineComment = new LineComment('in front');
                $t[1]->trailingComment = new TrailingComment("two\nlines");
            },
            'expectedYaml' => <<<'YAML'
                s: [1, # one
                  2]
                t: [x,
                  # in front
                  y # two
                    # lines
                ]

                YAML,
        ];

        yield 'key renamed in front of values whose comments span lines' => [
            'yaml' => <<<'YAML'
                k: foo # a
                       # b
                l: [1, # c
                       # d
                  2]

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $mapping */
                $mapping = $documents[0]->data;

                /** @var list<YamlMappingKeyValuePair> $pairs */
                $pairs = $mapping->data;
                $pairs[0]->key = 'key';
                $pairs[1]->key = 'list';
            },
            'expectedYaml' => <<<'YAML'
                key: foo # a
                         # b
                list: [1, # c
                          # d
                  2]

                YAML,
        ];

        yield 'block entries regenerated with their spacing and quoting' => [
            'yaml' => <<<'YAML'
                # Section

                # with a gap
                a  :   1

                "q": 2
                list:
                  -   x

                  -
                    y

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]['a']->data = 3;
                $documents[0]['q']->data = 4;

                /** @var YamlSequence $list */
                $list = $documents[0]['list'];
                $list[0]->data = 'z';
                $list[1]->data = 'w';

                /** @var YamlMapping $mapping */
                $mapping = $documents[0]->data;

                /** @var list<YamlMappingKeyValuePair> $pairs */
                $pairs = $mapping->data;
                $pairs[1]->key = 'true';
            },
            'expectedYaml' => <<<'YAML'
                # Section

                # with a gap
                a  :   3

                "true": 4
                list:
                  -   z

                  -
                    w

                YAML,
        ];

        yield 'comment lines and blank lines added to entries behind another indicator' => [
            'yaml' => <<<'YAML'
                list:
                  - - a
                    - b
                  - k: 1
                    l: 2

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlSequence $list */
                $list = $documents[0]['list'];

                /** @var YamlSequence $inner */
                $inner = $list[0];
                $inner[0]->lineComment = new LineComment('Inner');

                /** @var YamlMapping $mapping */
                $mapping = $list[1];

                /** @var list<YamlMappingKeyValuePair> $pairs */
                $pairs = $mapping->data;
                $pairs[0]->format = $pairs[0]->format->withBlankLinesBefore(1);
                $pairs[0]->lineComment = new LineComment('Key');
            },
            'expectedYaml' => <<<'YAML'
                list:
                  -
                    # Inner
                    - a
                    - b
                  -

                    # Key
                    k: 1
                    l: 2

                YAML,
        ];

        yield 'key renamed to one that needs quotes' => [
            'yaml' => "a: 1\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $mapping */
                $mapping = $documents[0]->data;

                /** @var list<YamlMappingKeyValuePair> $pairs */
                $pairs = $mapping->data;
                $pairs[0]->key = '12';
            },
            'expectedYaml' => "'12': 1\n",
        ];

        yield 'last item removed in front of a trailing comma' => [
            'yaml' => "s: [1, ]\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $s */
                $s = $documents[0]['s'];
                unset($s[0]);
            },
            'expectedYaml' => "s: [ ]\n",
        ];

        yield 'first entries removed from flow collections' => [
            'yaml' => <<<'YAML'
                locales: [en, de, fr]
                limits: {cpu: 1, memory: 2}

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $locales */
                $locales = $documents[0]['locales'];
                unset($locales[0]);

                /** @var YamlFlowMapping $limits */
                $limits = $documents[0]['limits'];
                unset($limits['cpu']);
            },
            'expectedYaml' => <<<'YAML'
                locales: [de, fr]
                limits: {memory: 2}

                YAML,
        ];

        yield 'first entries inserted into flow collections' => [
            'yaml' => <<<'YAML'
                locales: [en, de]
                limits: {cpu: 1, memory: 2}

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $locales */
                $locales = $documents[0]['locales'];
                $locales->data = [new YamlFlowSequenceItem(new YamlString('nl')), ...$locales->data];

                /** @var YamlFlowMapping $limits */
                $limits = $documents[0]['limits'];
                $limits->data = [new YamlFlowMappingKeyValuePair('disk', new YamlNumber(3)), ...$limits->data];
            },
            'expectedYaml' => <<<'YAML'
                locales: [nl, en, de]
                limits: {disk: 3, cpu: 1, memory: 2}

                YAML,
        ];

        yield 'last entries removed from flow collections with spaces in front of their commas' => [
            'yaml' => <<<'YAML'
                locales: [en , de , fr]
                limits: {cpu: 1 , memory: 2 , disk: 3}

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $locales */
                $locales = $documents[0]['locales'];
                unset($locales[2]);

                /** @var YamlFlowMapping $limits */
                $limits = $documents[0]['limits'];
                unset($limits['disk']);
            },
            'expectedYaml' => <<<'YAML'
                locales: [en , de]
                limits: {cpu: 1 , memory: 2}

                YAML,
        ];

        yield 'entries appended to flow collections behind a comment' => [
            'yaml' => <<<'YAML'
                locales: [en, de # German
                ]
                limits: {cpu: 1 # cores
                }

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $locales */
                $locales = $documents[0]['locales'];
                $locales[] = new YamlString('fr');

                /** @var YamlFlowMapping $limits */
                $limits = $documents[0]['limits'];
                $limits['memory'] = new YamlNumber(2);
            },
            'expectedYaml' => <<<'YAML'
                locales: [en, de # German
                , fr
                ]
                limits: {cpu: 1 # cores
                , memory: 2
                }

                YAML,
        ];

        yield 'root collections regenerated in front of their blank lines' => [
            'yaml' => <<<'YAML'
                a: 1

                # End

                ---
                - x


                ...

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]['a']->data = 2;
                $documents[1][0]->data = 'y';
                $documents[1]->format = $documents[1]->format->withBlankLinesBehindRootNode(1);
            },
            'expectedYaml' => <<<'YAML'
                a: 2

                # End

                ---
                - y

                ...

                YAML,
        ];

        yield 'root scalar regenerated in front of a comment line' => [
            'yaml' => <<<'YAML'
                foo
                # c

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->data->data = 'bar';
            },
            'expectedYaml' => <<<'YAML'
                bar
                # c

                YAML,
        ];

        yield 'root nodes that are no block collection regenerated in front of blank lines and comment lines' => [
            'yaml' => <<<'YAML'
                plain

                # after plain
                ---
                'quoted'
                # after quoted
                --- |
                  literal

                # after literal
                ---
                ~

                ---
                1
                # one
                # two

                ...
                --- true # own
                  # not its own
                ---
                [1, 2]


                --- {a: 1}

                # after map
                ...
                # behind the footer

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->data->data = 'edited';
                $documents[1]->data->data = 'edited';
                $documents[2]->data->data = "edited\n";
                $documents[3]->data = new YamlString('replaced');
                $documents[4]->data->data = 2;
                $documents[5]->data->data = false;
                $documents[7]['a']->data = 2;

                /** @var YamlFlowSequence $sequence */
                $sequence = $documents[6]->data;
                $format = new NumberFormat();
                $sequence[] = new YamlNumber(3, format: $format);
                $documents[6]->format = $documents[6]->format->withBlankLinesBehindRootNode(1);

                /** @var LineComment $comment */
                $comment = $documents[0]->closingComment;
                $documents[0]->closingComment = $comment->withText('edited comment');
            },
            'expectedYaml' => <<<'YAML'
                edited

                # edited comment
                ---
                'edited'
                # after quoted
                --- |
                  edited

                # after literal
                ---
                replaced

                ---
                2
                # one
                # two

                ...
                --- false # own
                  # not its own
                ---
                [1, 2, 3]

                --- {a: 2}

                # after map
                ...
                # behind the footer

                YAML,
        ];

        yield 'block scalars regenerated in front of blank lines' => [
            'yaml' => <<<'YAML'
                a:
                    script: |
                        composer install


                    after: 1
                list:
                    - >-
                        x

                    - y

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $a */
                $a = $documents[0]['a'];
                $a['script']->data = "composer update\n";

                /** @var YamlSequence $list */
                $list = $documents[0]['list'];
                $list[0]->data = 'w';
            },
            'expectedYaml' => <<<'YAML'
                a:
                    script: |
                        composer update


                    after: 1
                list:
                    - >-
                        w

                    - y

                YAML,
        ];
    }

    /**
     * @param \Closure(YamlDocumentCollection): void $edit
     */
    #[DataProvider('provideAnEditKeepsTheStepOfEachCollectionCases')]
    public function testAnEditKeepsTheStepOfEachCollection(string $yaml, \Closure $edit, string $expectedYaml): void
    {
        $documents = new Parser()->parseString($yaml);
        $edit($documents);

        $this->assertSame(
            $expectedYaml,
            new Dumper()->asString($documents),
            'Each collection should keep the distance between its entries and the key or "-" above it.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     edit: \Closure(YamlDocumentCollection): void,
     *     expectedYaml: string,
     * }>
     */
    public static function provideAnEditKeepsTheStepOfEachCollectionCases(): iterable
    {
        yield 'value below collections with mixed steps' => [
            'yaml' => <<<'YAML'
                four:
                    three:
                       zero:
                       - a
                       one:
                        -   b: 1
                            c: 2
                items:
                  - &anchored # A comment behind the anchor
                      name:
                        first: 1

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $four */
                $four = $documents[0]['four'];

                /** @var YamlMapping $three */
                $three = $four['three'];

                /** @var YamlSequence $one */
                $one = $three['one'];

                /** @var YamlMapping $entry */
                $entry = $one[0];
                $entry['c']->data = 3;

                /** @var YamlSequence $items */
                $items = $documents[0]['items'];

                /** @var YamlMapping $item */
                $item = $items[0];

                /** @var YamlMapping $name */
                $name = $item['name'];
                $name['first']->data = 9;
            },
            'expectedYaml' => <<<'YAML'
                four:
                    three:
                       zero:
                       - a
                       one:
                        -   b: 1
                            c: 3
                items:
                  - &anchored # A comment behind the anchor
                      name:
                        first: 9

                YAML,
        ];

        foreach (['copied' => false, 'regenerated' => true] as $mode => $isEdited) {
            yield $mode.' collection moved below a key with another step' => [
                'yaml' => <<<'YAML'
                    two:
                      a: 1
                    four:
                        b: 2

                    YAML,
                'edit' => static function (YamlDocumentCollection $documents) use ($isEdited): void {
                    /** @var YamlMapping $four */
                    $four = $documents[0]['four'];
                    if ($isEdited) {
                        $four['b']->data = 3;
                    }

                    /** @var YamlMapping $two */
                    $two = $documents[0]['two'];
                    $two['c'] = $four;
                },
                'expectedYaml' => $isEdited
                    ? <<<'YAML'
                        two:
                          a: 1
                          c:
                              b: 3
                        four:
                            b: 3

                        YAML
                    : <<<'YAML'
                        two:
                          a: 1
                          c:
                              b: 2
                        four:
                            b: 2

                        YAML,
            ];
        }

        yield 'mapping from behind an indicator moved below a key' => [
            'yaml' => <<<'YAML'
                list:
                -   k: v
                    l: w
                map:
                  a: 1

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlSequence $list */
                $list = $documents[0]['list'];

                /** @var YamlMapping $map */
                $map = $documents[0]['map'];
                $map['b'] = $list[0];
            },
            'expectedYaml' => <<<'YAML'
                list:
                -   k: v
                    l: w
                map:
                  a: 1
                  b:
                      k: v
                      l: w

                YAML,
        ];

        yield 'sequence in the column of its key moved below an indicator' => [
            'yaml' => <<<'YAML'
                zero:
                - a
                list:
                  - b

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlSequence $list */
                $list = $documents[0]['list'];
                $list[] = $documents[0]['zero'];
            },
            'expectedYaml' => <<<'YAML'
                zero:
                - a
                list:
                  - b
                  -
                   - a

                YAML,
        ];

        yield 'root collection of another file below a key' => [
            'yaml' => <<<'YAML'
                a:
                    b: 1

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $a */
                $a = $documents[0]['a'];
                $a['c'] = new Parser()->parseString("k: v\n")[0]->data;
            },
            'expectedYaml' => <<<'YAML'
                a:
                    b: 1
                    c:
                      k: v

                YAML,
        ];

        yield 'entries behind new comments in flow collections' => [
            'yaml' => <<<'YAML'
                a:
                  ports: [
                        80, 443,
                      ]
                  map: {
                      x: 1, y: 2,
                  }

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $a */
                $a = $documents[0]['a'];

                /** @var YamlFlowSequence $ports */
                $ports = $a['ports'];
                $ports[0]->trailingComment = new TrailingComment('HTTP');

                /** @var YamlFlowMapping $map */
                $map = $a['map'];
                $map['x']->trailingComment = new TrailingComment('first');
            },
            'expectedYaml' => <<<'YAML'
                a:
                  ports: [
                        80, # HTTP
                        443,
                      ]
                  map: {
                      x: 1, # first
                      y: 2,
                  }

                YAML,
        ];

        yield 'value behind a new comment behind the colon of a flow pair' => [
            'yaml' => <<<'YAML'
                map: {
                    a: 1,
                }

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowMapping $map */
                $map = $documents[0]['map'];
                $pairs = $map->data;
                $pairs[0]->trailingComment = new TrailingComment('key');
            },
            'expectedYaml' => <<<'YAML'
                map: {
                    a: # key
                      1,
                }

                YAML,
        ];
    }

    #[DataProvider('provideARegeneratedNodeKeepsItsGapsCases')]
    public function testARegeneratedNodeKeepsItsGaps(string $yaml): void
    {
        $this->assertSame(
            $yaml,
            new Dumper()->asString(new Parser()->parseString($yaml), forceRecreate: true),
            'A node written from its format should keep every line break and every space around it.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideARegeneratedNodeKeepsItsGapsCases(): iterable
    {
        yield 'root node behind the marker' => [
            'yaml' => "--- foo\n",
        ];

        yield 'root node indented below a blank line' => [
            'yaml' => <<<'YAML'
                ---

                  foo

                YAML,
        ];

        yield 'root node indented below its tag on the marker line' => [
            'yaml' => <<<'YAML'
                --- !t
                  foo

                YAML,
        ];

        yield 'tag and root node each indented on a line of their own' => [
            'yaml' => <<<'YAML'
                ---
                  !t

                    foo

                YAML,
        ];

        yield 'root node indented below its comment and a blank line' => [
            'yaml' => <<<'YAML'
                ---
                # c

                  foo

                YAML,
        ];

        yield 'root mapping indented below its tag' => [
            'yaml' => <<<'YAML'
                --- !t
                  a: 1

                YAML,
        ];

        yield 'root node below a blank line without a marker' => [
            'yaml' => "\nfoo\n",
        ];

        yield 'space in front of the colon and spaces behind it' => [
            'yaml' => "a :   1\n",
        ];

        yield 'flow sequence indented below its key' => [
            'yaml' => <<<'YAML'
                a:
                    [1, 2]

                YAML,
        ];

        yield 'tag below the comment behind the colon' => [
            'yaml' => <<<'YAML'
                a: # c
                  !t b

                YAML,
        ];

        yield 'value indented below its tag and a blank line' => [
            'yaml' => <<<'YAML'
                a: !t

                    b

                YAML,
        ];

        yield 'tag below the anchor and value below the tag' => [
            'yaml' => <<<'YAML'
                a: &x
                  !t
                  b

                YAML,
        ];

        yield 'aligned values' => [
            'yaml' => <<<'YAML'
                host:    localhost
                port:    5432

                YAML,
        ];

        yield 'spaces behind the indicator' => [
            'yaml' => "-   a\n",
        ];

        yield 'value below its tag and a blank line behind the indicator' => [
            'yaml' => <<<'YAML'
                - !t

                  b

                YAML,
        ];

        yield 'mapping behind spaces behind the indicator' => [
            'yaml' => <<<'YAML'
                -   a: 1
                    b: 2

                YAML,
        ];

        yield 'spaces inside the brackets and in front of a comma' => [
            'yaml' => "a: [ 1 , 2 ]\n",
        ];

        yield 'flow sequence entries indented below the opener and a blank line' => [
            'yaml' => <<<'YAML'
                a: [
                    1,

                    2
                  ]

                YAML,
        ];

        yield 'flow mapping values below their keys and a blank line' => [
            'yaml' => <<<'YAML'
                a: {
                  b:
                    1,
                  c: !t

                    2
                }

                YAML,
        ];

        yield 'comma on a line of its own' => [
            'yaml' => <<<'YAML'
                a: [1
                  , 2]

                YAML,
        ];

        yield 'closing comment behind a trailing comma and a blank line' => [
            'yaml' => <<<'YAML'
                a: [1,

                  # c
                ]

                YAML,
        ];

        yield 'key on the line below its tag in a flow mapping' => [
            'yaml' => <<<'YAML'
                x:
                  a: {!!str
                      404: Not Found}

                YAML,
        ];

        yield 'colon on a line of its own' => [
            'yaml' => <<<'YAML'
                a: {b
                  : 1}

                YAML,
        ];
    }

    /**
     * @param \Closure(YamlDocumentCollection): void $edit
     */
    #[DataProvider('provideAnEditOfAGapWritesValidYamlCases')]
    public function testAnEditOfAGapWritesValidYaml(string $yaml, \Closure $edit, string $expectedYaml): void
    {
        $documents = new Parser()->parseString($yaml);
        $edit($documents);
        $dumped = new Dumper()->asString($documents);

        $this->assertSame($expectedYaml, $dumped, 'The edited gap should be written with the usual spacing.');
        $this->assertSame(
            new Parser()->parseString($dumped)->dataOnly,
            $documents->dataOnly,
            'The written YAML should read back as the edited data.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     edit: \Closure(YamlDocumentCollection): void,
     *     expectedYaml: string,
     * }>
     */
    public static function provideAnEditOfAGapWritesValidYamlCases(): iterable
    {
        yield 'root node moved onto the marker line' => [
            'yaml' => <<<'YAML'
                ---
                foo

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->format = $documents[0]->format->withLineBreaksBeforeRootNode(0);
            },
            'expectedYaml' => "--- foo\n",
        ];

        yield 'root node moved off the marker line' => [
            'yaml' => "--- foo\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->format = $documents[0]->format->withLineBreaksBeforeRootNode(1);
            },
            'expectedYaml' => <<<'YAML'
                ---
                foo

                YAML,
        ];

        yield 'root node moved below its tag' => [
            'yaml' => "--- !t foo\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->format = $documents[0]->format->withLineBreaksBeforeRootNode(1);
            },
            'expectedYaml' => <<<'YAML'
                --- !t
                foo

                YAML,
        ];

        yield 'tag added in front of a root node below the marker' => [
            'yaml' => <<<'YAML'
                ---
                  foo

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->data->tag = new Tag('!t');
            },
            'expectedYaml' => <<<'YAML'
                --- !t
                  foo

                YAML,
        ];

        yield 'tag removed from a root node below it' => [
            'yaml' => <<<'YAML'
                --- !t
                  foo

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->data->tag = null;
            },
            'expectedYaml' => <<<'YAML'
                ---
                  foo

                YAML,
        ];

        yield 'marker removed in front of a root node on its line' => [
            'yaml' => "--- foo\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->hasStartMarker = false;
            },
            'expectedYaml' => "foo\n",
        ];

        yield 'negative spaces on the marker line' => [
            'yaml' => "--- foo\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->format = $documents[0]->format->withSpacesBeforeRootNode(-3);
            },
            'expectedYaml' => "--- foo\n",
        ];

        yield 'column left of the first column' => [
            'yaml' => <<<'YAML'
                ---
                foo

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]->format = $documents[0]->format->withSpacesBeforeRootNode(-2);
            },
            'expectedYaml' => <<<'YAML'
                ---
                foo

                YAML,
        ];

        yield 'value moved below its key' => [
            'yaml' => "a: b\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $root */
                $root = $documents[0]->data;

                /** @var YamlMappingKeyValuePair $pair */
                $pair = $root->data[0];
                $pair->format = $pair->format->withLineBreaksBeforeValue(1);
            },
            'expectedYaml' => <<<'YAML'
                a:
                  b

                YAML,
        ];

        yield 'value moved behind its key' => [
            'yaml' => <<<'YAML'
                a:
                  b

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $root */
                $root = $documents[0]->data;

                /** @var YamlMappingKeyValuePair $pair */
                $pair = $root->data[0];
                $pair->format = $pair->format->withLineBreaksBeforeValue(0);
            },
            'expectedYaml' => "a: b\n",
        ];

        yield 'tag added in front of a value below its key' => [
            'yaml' => <<<'YAML'
                a:
                  b

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]['a']->tag = new Tag('!t');
            },
            'expectedYaml' => <<<'YAML'
                a: !t
                  b

                YAML,
        ];

        yield 'tag removed from a value below it' => [
            'yaml' => <<<'YAML'
                a: !t
                  b

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0]['a']->tag = null;
            },
            'expectedYaml' => <<<'YAML'
                a:
                  b

                YAML,
        ];

        yield 'no space behind the colon of a plain key' => [
            'yaml' => "a: b\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $root */
                $root = $documents[0]->data;

                /** @var YamlMappingKeyValuePair $pair */
                $pair = $root->data[0];
                $pair->format = $pair->format->withSpacesBeforeValue(0);
            },
            'expectedYaml' => "a: b\n",
        ];

        yield 'negative spaces behind the colon' => [
            'yaml' => "a: b\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $root */
                $root = $documents[0]->data;

                /** @var YamlMappingKeyValuePair $pair */
                $pair = $root->data[0];
                $pair->format = $pair->format->withSpacesBeforeValue(-5);
            },
            'expectedYaml' => "a: b\n",
        ];

        yield 'pair moved into a deeper mapping with the spaces it records' => [
            'yaml' => <<<'YAML'
                a:
                    b
                c:
                  d: 1

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlMapping $root */
                $root = $documents[0]->data;
                $entries = $root->data;
                $pair = array_shift($entries);
                $root->data = $entries;

                /** @var YamlMapping $c */
                $c = $root['c'];
                $c->data = [...$c->data, $pair];
            },
            'expectedYaml' => <<<'YAML'
                c:
                  d: 1
                  a:
                      b

                YAML,
        ];

        yield 'value moved below the indicator' => [
            'yaml' => "- b\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlSequence $root */
                $root = $documents[0]->data;
                $item = $root->data[0];
                $item->format = $item->format->withLineBreaksBeforeValue(1);
            },
            'expectedYaml' => <<<'YAML'
                -
                  b

                YAML,
        ];

        yield 'mapping behind the indicator replaced with a scalar' => [
            'yaml' => <<<'YAML'
                -   a: 1
                    b: 2

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                $documents[0][0] = new YamlString('x');
            },
            'expectedYaml' => "- x\n",
        ];

        yield 'entry appended to a flow sequence with its closer on a line of its own' => [
            'yaml' => <<<'YAML'
                a: [
                  1,
                  2
                ]

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $sequence */
                $sequence = $documents[0]['a'];
                $sequence[] = new YamlNumber(3);
            },
            'expectedYaml' => <<<'YAML'
                a: [
                  1,
                  2, 3
                ]

                YAML,
        ];

        yield 'trailing comma added to a flow sequence with its closer on a line of its own' => [
            'yaml' => <<<'YAML'
                a: [
                  1,
                  2
                ]

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $sequence */
                $sequence = $documents[0]['a'];
                $sequence->format = $sequence->format->withHasTrailingComma(true);
            },
            'expectedYaml' => <<<'YAML'
                a: [
                  1,
                  2,
                ]

                YAML,
        ];

        yield 'closing comment added above a closer on a line of its own' => [
            'yaml' => <<<'YAML'
                ports: [
                  80,
                  443,
                ]

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $sequence */
                $sequence = $documents[0]['ports'];
                $sequence->closingComment = new LineComment('end')->withIndentation(2);
            },
            'expectedYaml' => <<<'YAML'
                ports: [
                  80,
                  443,
                  # end
                ]

                YAML,
        ];

        yield 'closing comment added behind the last entry' => [
            'yaml' => "ports: [80, 443]\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $sequence */
                $sequence = $documents[0]['ports'];
                $sequence->closingComment = new LineComment('end')->withIndentation(2);
            },
            'expectedYaml' => <<<'YAML'
                ports: [80, 443
                  # end
                ]

                YAML,
        ];

        yield 'flow sequence entry and closer moved to lines of their own' => [
            'yaml' => "a: [1, 2]\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $sequence */
                $sequence = $documents[0]['a'];
                $item = $sequence->data[1];
                $item->format = $item->format->withLineBreaksBefore(1);
                $sequence->format = $sequence->format->withLineBreaksBeforeCloser(1);
            },
            'expectedYaml' => <<<'YAML'
                a: [1,
                  2
                ]

                YAML,
        ];

        yield 'flow sequence closer moved behind the last entry' => [
            'yaml' => <<<'YAML'
                a: [
                  1,
                  2
                ]

                YAML,
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $sequence */
                $sequence = $documents[0]['a'];
                $sequence->format = $sequence->format->withLineBreaksBeforeCloser(0);
            },
            'expectedYaml' => <<<'YAML'
                a: [
                  1,
                  2]

                YAML,
        ];

        yield 'flow sequence value moved below its tag' => [
            'yaml' => "a: [!vault prod/api_key]\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowSequence $sequence */
                $sequence = $documents[0]['a'];
                $item = $sequence->data[0];
                $item->format = $item->format->withLineBreaksBeforeValue(1);
            },
            'expectedYaml' => <<<'YAML'
                a: [!vault
                      prod/api_key]

                YAML,
        ];

        yield 'flow mapping value moved below its key' => [
            'yaml' => "a: {b: 1, c: 2}\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                /** @var YamlFlowMapping $mapping */
                $mapping = $documents[0]['a'];
                $pair = $mapping->data[0];
                $pair->format = $pair->format->withLineBreaksBeforeValue(1);
            },
            'expectedYaml' => <<<'YAML'
                a: {b:
                      1, c: 2}

                YAML,
        ];

        yield 'tagged root node built in code' => [
            'yaml' => "a: 1\n",
            'edit' => static function (YamlDocumentCollection $documents): void {
                $root = new YamlString('foo');
                $root->tag = new Tag('!t');
                $documents[] = new YamlDocument($root, hasStartMarker: true);
            },
            'expectedYaml' => <<<'YAML'
                a: 1
                --- !t
                foo

                YAML,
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

    #[DataProvider('provideANodeFromInsideTheFileKeepsItsCommentsAndPropertiesAsTheRootNodeCases')]
    public function testANodeFromInsideTheFileKeepsItsCommentsAndPropertiesAsTheRootNode(
        string $yaml,
        bool $forceRecreate,
        string $expectedYaml,
    ): void {
        $documents = new Parser()->parseString($yaml);

        /** @var YamlMapping $a */
        $a = $documents[0]['a'];

        $this->assertSame(
            $expectedYaml,
            new Dumper()->asString($a['b'], forceRecreate: $forceRecreate),
            'A node dumped on its own should keep the comments and properties its pair writes otherwise.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, forceRecreate: bool, expectedYaml: string}>
     */
    public static function provideANodeFromInsideTheFileKeepsItsCommentsAndPropertiesAsTheRootNodeCases(): iterable
    {
        foreach (['copied' => false, 'regenerated' => true] as $mode => $forceRecreate) {
            yield $mode.' scalar with comments' => [
                'yaml' => <<<'YAML'
                    a:
                        # c
                        b: x # d

                    YAML,
                'forceRecreate' => $forceRecreate,
                'expectedYaml' => "# c\nx # d\n",
            ];

            yield $mode.' scalar with a tag' => [
                'yaml' => <<<'YAML'
                    a:
                        b: !!str 12

                    YAML,
                'forceRecreate' => $forceRecreate,
                'expectedYaml' => "!!str 12\n",
            ];

            yield $mode.' anchored mapping with a comment behind the anchor' => [
                'yaml' => <<<'YAML'
                    a:
                        b: &m # c
                            k: 1

                    YAML,
                'forceRecreate' => $forceRecreate,
                'expectedYaml' => "&m # c\nk: 1\n",
            ];
        }
    }

    public function testNodesReadFromTheFileSystemKeepTheirBytesWhenTheFileIsReplaced(): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
        copy(__DIR__.'/fixtures/parser/0035_anchors_and_aliases.yaml', $filename);

        $documents = new Parser()->parseFile($filename, memoryThreshold: 0);
        new Dumper()->writeFile(
            new YamlString('replaced'),
            $filename,
        );

        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/parser/0035_anchors_and_aliases.yaml',
            new Dumper()->asString($documents),
            'Nodes that read from the replaced file should still read the bytes they were parsed from.',
        );

        unlink($filename);
    }
}
