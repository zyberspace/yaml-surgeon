<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Dumper;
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
            yield basename($fixture) => [
                'fixture' => $fixture,
            ];
        }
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
