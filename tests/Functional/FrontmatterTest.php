<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Parser;

/**
 * @internal
 */
#[CoversNothing]
final class FrontmatterTest extends TestCase
{
    private const string FIXTURE = __DIR__.'/fixtures/frontmatter/2026-03-14-test-blog-post.md';

    public function testFrontmatterIsParsedAndTheMarkdownIsLeftAlone(): void
    {
        $documents = new Parser()->parseFile(self::FIXTURE);

        $this->assertCount(2, $documents, 'A Markdown file with front matter holds two "YAML" documents.');

        [$frontMatter, $markdown] = [$documents[0], $documents[1]];

        $reflection = new \ReflectionClass(YamlDocument::class);
        $this->assertTrue(
            $reflection->isUninitializedLazyObject($frontMatter),
            'Frontmatter should be uninitialized before first access.',
        );
        $this->assertTrue(
            $reflection->isUninitializedLazyObject($markdown),
            'Markdown document should always be uninitialized.',
        );

        $this->assertStringStartsWith("---\n# Test blog post\n", $markdown->raw);
        $this->assertTrue(
            $reflection->isUninitializedLazyObject($markdown),
            'Reading `raw` must not initialize the Markdown document.',
        );

        // Meanwhile the front matter is fully usable
        $data = $frontMatter->data;
        $this->assertInstanceOf(YamlMapping::class, $data);
        $this->assertSame('Test Blog Post', $data['title']->data);
        $this->assertSame('2026-03-14', $data['date']->data);
        $this->assertSame('Eric Enold', $data['author']->data);
    }

    public function testTheDocumentsTileTheFile(): void
    {
        $documents = new Parser()->parseFile(self::FIXTURE);

        $rebuilt = '';
        foreach ($documents as $document) {
            $rebuilt .= $document->raw;
        }

        $this->assertSame(
            file_get_contents(self::FIXTURE),
            $rebuilt,
            'The documents have to cover the file exactly, or bytes would be lost when dumping.',
        );
    }

    public function testEditingTheFrontmatterMarksTheCollectionAsChanged(): void
    {
        $documents = new Parser()->parseFile(self::FIXTURE);

        $this->assertFalse($documents->wasChanged, 'A freshly parsed file is not changed.');

        $data = $documents[0]->data;
        $this->assertInstanceOf(YamlMapping::class, $data);
        $data['title']->data = 'Updated Blog Post Title';

        $this->assertSame('Updated Blog Post Title', $data['title']->data);
        $this->assertTrue($documents->wasChanged, 'An edit has to propagate up to the collection.');
        $this->assertTrue($documents[0]->wasChanged);

        // The Markdown half is untouched by an edit to the front matter
        $this->assertFalse($documents[1]->wasChanged);
        $this->assertTrue(
            new \ReflectionClass(YamlDocument::class)->isUninitializedLazyObject($documents[1]),
            'Editing the front matter must not parse the Markdown',
        );
    }

    public function testDataOnlyReturnsTheFrontmatterAsPlainPhpData(): void
    {
        $documents = new Parser()->parseFile(self::FIXTURE);

        $this->assertSame([
            'title' => 'Test Blog Post',
            'date' => '2026-03-14',
            'author' => 'Eric Enold',
        ], $documents[0]->dataOnly, 'The front matter should come out as plain PHP data.');

        $this->assertTrue(
            new \ReflectionClass(YamlDocument::class)->isUninitializedLazyObject($documents[1]),
            'Reading the front matter as plain PHP data must not parse the Markdown.',
        );
    }
}
