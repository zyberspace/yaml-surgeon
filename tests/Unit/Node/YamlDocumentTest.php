<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\Directive;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlDocument::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(Comment::class)]
#[UsesClass(Directive::class)]
#[UsesClass(DocumentFormat::class)]
#[UsesClass(NullFormat::class)]
#[UsesClass(YamlNull::class)]
final class YamlDocumentTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $document = new YamlDocument();

        $this->assertInstanceOf(YamlNull::class, $document->data, 'A new document should be empty.');
        $this->assertNull($document->data->parent, 'A new document should not adopt its root node.');
        $this->assertSame([], $document->directives, 'A new document should have no directives.');
        $this->assertFalse($document->hasStartMarker, 'A new document should start without a "---" line.');
        $this->assertNull($document->startMarkerLineComment, 'A new document should have no comment above "---".');
        $this->assertNull($document->startMarkerTrailingComment, 'A new document should have no comment behind "---".');
        $this->assertFalse($document->hasEndMarker, 'A new document should end without a "..." line.');
        $this->assertNull($document->endMarkerTrailingComment, 'A new document should have no comment behind "...".');
        $this->assertNull($document->endMarkerClosingComment, 'A new document should have no comment below "...".');
        $this->assertNull($document->closingComment, 'A new document should have no closing comment.');
        $this->assertNull($document->parent, 'A new document should belong to no collection yet.');
    }

    public function testInvalidDataThrowsError(): void
    {
        $document = new YamlDocument(
            $this->createStub(YamlNode::class),
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlDocument data must be an a YamlNode.');

        $document->data = '';
    }

    #[DataProvider('provideChangingAMarkerPropertyMarksTheDocumentAsChangedCases')]
    public function testChangingAMarkerPropertyMarksTheDocumentAsChanged(string $property, mixed $value): void
    {
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        $collection = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionObject($collection)->getProperty('parent')->setRawValue($collection, null);

        $document = new YamlDocument(
            $this->createStub(YamlNode::class),
            format: $this->createStub(DocumentFormat::class),
            hasStartMarker: true,
            hasEndMarker: true,
            parent: $collection,
        );

        $this->assertFalse($document->wasChanged, 'A freshly parsed document is not changed.');

        $document->{$property} = $value;

        $this->assertSame($value, $document->{$property}, 'The document should carry the value it was given.');
        $this->assertTrue($document->wasChanged, 'Changing the property marks the document as changed.');
        $this->assertTrue($collection->wasChanged, 'Changing the property marks the collection as changed too.');
    }

    /**
     * @return iterable<string, array{property: string, value: mixed}>
     */
    public static function provideChangingAMarkerPropertyMarksTheDocumentAsChangedCases(): iterable
    {
        yield 'directives' => ['property' => 'directives', 'value' => [new Directive('%YAML 1.2')]];

        yield 'start marker' => ['property' => 'hasStartMarker', 'value' => false];

        yield 'comment above the start marker' => ['property' => 'startMarkerLineComment', 'value' => new Comment('c')];

        yield 'comment behind the start marker' => [
            'property' => 'startMarkerTrailingComment',
            'value' => new Comment('c'),
        ];

        yield 'end marker' => ['property' => 'hasEndMarker', 'value' => false];

        yield 'comment behind the end marker' => [
            'property' => 'endMarkerTrailingComment',
            'value' => new Comment('c'),
        ];

        yield 'comment below the end marker' => ['property' => 'endMarkerClosingComment', 'value' => new Comment('c')];
    }

    /**
     * @param array{
     *     format?: DocumentFormat,
     *     directives?: list<Directive>,
     *     hasStartMarker?: bool,
     *     startMarkerLineComment?: Comment,
     *     startMarkerTrailingComment?: Comment,
     *     hasEndMarker?: bool,
     *     endMarkerTrailingComment?: Comment,
     *     endMarkerClosingComment?: Comment,
     * } $arguments
     */
    #[DataProvider('provideAPartOfAMissingMarkerThrowsCases')]
    public function testAPartOfAMissingMarkerThrows(array $arguments, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new YamlDocument(...$arguments);
    }

    /**
     * @return iterable<string, array{
     *     arguments: array{
     *         format?: DocumentFormat,
     *         directives?: list<Directive>,
     *         hasStartMarker?: bool,
     *         startMarkerLineComment?: Comment,
     *         startMarkerTrailingComment?: Comment,
     *         hasEndMarker?: bool,
     *         endMarkerTrailingComment?: Comment,
     *         endMarkerClosingComment?: Comment,
     *     },
     *     expectedMessage: string,
     * }>
     */
    public static function provideAPartOfAMissingMarkerThrowsCases(): iterable
    {
        $startMessage = 'A YamlDocument without a "---" line can not have directives, nor comments, blank lines or '
            .'spaces around that line.';
        $endMessage = 'A YamlDocument without a "..." line can not have comments or blank lines behind that line.';

        yield 'directives' => [
            'arguments' => ['directives' => [new Directive('%YAML 1.2')]],
            'expectedMessage' => $startMessage,
        ];

        yield 'comment above the start marker' => [
            'arguments' => ['startMarkerLineComment' => new Comment('c')],
            'expectedMessage' => $startMessage,
        ];

        yield 'comment behind the start marker' => [
            'arguments' => ['startMarkerTrailingComment' => new Comment('c')],
            'expectedMessage' => $startMessage,
        ];

        yield 'blank lines above the start marker' => [
            'arguments' => ['format' => new DocumentFormat()->withBlankLinesBeforeStartMarker("\n")],
            'expectedMessage' => $startMessage,
        ];

        yield 'spaces behind the start marker' => [
            'arguments' => ['format' => new DocumentFormat()->withWhitespaceBehindStartMarker(' ')],
            'expectedMessage' => $startMessage,
        ];

        yield 'comment behind the end marker' => [
            'arguments' => ['endMarkerTrailingComment' => new Comment('c')],
            'expectedMessage' => $endMessage,
        ];

        yield 'comment below the end marker' => [
            'arguments' => ['endMarkerClosingComment' => new Comment('c')],
            'expectedMessage' => $endMessage,
        ];

        yield 'blank lines behind the end marker' => [
            'arguments' => ['format' => new DocumentFormat()->withBlankLinesBehindEndMarker("\n")],
            'expectedMessage' => $endMessage,
        ];
    }

    public function testEveryPartOfBothMarkersIsAcceptedWithTheMarkers(): void
    {
        $directives = [new Directive('%YAML 1.2')];
        $format = new DocumentFormat()
            ->withBlankLinesBeforeStartMarker("\n")
            ->withWhitespaceBehindStartMarker(' ')
            ->withBlankLinesBehindEndMarker("\n")
        ;

        $document = new YamlDocument(
            format: $format,
            directives: $directives,
            hasStartMarker: true,
            startMarkerLineComment: new Comment('a'),
            startMarkerTrailingComment: new Comment('b'),
            hasEndMarker: true,
            endMarkerTrailingComment: new Comment('c'),
            endMarkerClosingComment: new Comment('d'),
        );

        $this->assertSame($directives, $document->directives, 'The document should keep its directives.');
        $this->assertSame($format, $document->format, 'The document should keep its format.');
        $this->assertSame('a', $document->startMarkerLineComment?->comment, 'The comment above "---" should stay.');
        $this->assertSame(
            'b',
            $document->startMarkerTrailingComment?->comment,
            'The comment behind "---" should stay.',
        );
        $this->assertSame('c', $document->endMarkerTrailingComment?->comment, 'The comment behind "..." should stay.');
        $this->assertSame('d', $document->endMarkerClosingComment?->comment, 'The comment below "..." should stay.');
    }

    /**
     * @param array{
     *     format?: DocumentFormat,
     *     directives?: list<Directive>,
     *     hasStartMarker?: bool,
     *     startMarkerLineComment?: Comment,
     *     startMarkerTrailingComment?: Comment,
     *     hasEndMarker?: bool,
     *     endMarkerTrailingComment?: Comment,
     *     endMarkerClosingComment?: Comment,
     * } $arguments
     */
    #[DataProvider('provideASetterGuardsTheMarkerItNeedsCases')]
    public function testASetterGuardsTheMarkerItNeeds(
        array $arguments,
        string $property,
        mixed $value,
        string $expectedMessage,
    ): void {
        $document = new YamlDocument(...$arguments);

        try {
            $document->{$property} = $value;
            $this->fail('The setter should have thrown.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame($expectedMessage, $exception->getMessage(), 'The setter should name the missing marker.');
        }

        $this->assertNotSame($value, $document->{$property}, 'A value the guard refuses should not be set.');
        $this->assertFalse($document->wasChanged, 'A value the guard refuses should not mark the document.');
    }

    /**
     * @return iterable<string, array{
     *     arguments: array{
     *         format?: DocumentFormat,
     *         directives?: list<Directive>,
     *         hasStartMarker?: bool,
     *         startMarkerLineComment?: Comment,
     *         startMarkerTrailingComment?: Comment,
     *         hasEndMarker?: bool,
     *         endMarkerTrailingComment?: Comment,
     *         endMarkerClosingComment?: Comment,
     *     },
     *     property: string,
     *     value: mixed,
     *     expectedMessage: string,
     * }>
     */
    public static function provideASetterGuardsTheMarkerItNeedsCases(): iterable
    {
        $startMessage = 'A YamlDocument without a "---" line can not have directives, nor comments, blank lines or '
            .'spaces around that line.';
        $endMessage = 'A YamlDocument without a "..." line can not have comments or blank lines behind that line.';

        yield 'removing the start marker of a document with directives' => [
            'arguments' => ['directives' => [new Directive('%YAML 1.2')], 'hasStartMarker' => true],
            'property' => 'hasStartMarker',
            'value' => false,
            'expectedMessage' => $startMessage,
        ];

        yield 'removing the start marker of a document with a comment above it' => [
            'arguments' => ['startMarkerLineComment' => new Comment('c'), 'hasStartMarker' => true],
            'property' => 'hasStartMarker',
            'value' => false,
            'expectedMessage' => $startMessage,
        ];

        yield 'removing the start marker of a document with a comment behind it' => [
            'arguments' => ['startMarkerTrailingComment' => new Comment('c'), 'hasStartMarker' => true],
            'property' => 'hasStartMarker',
            'value' => false,
            'expectedMessage' => $startMessage,
        ];

        yield 'removing the start marker of a document with blank lines above it' => [
            'arguments' => [
                'format' => new DocumentFormat()->withBlankLinesBeforeStartMarker("\n"),
                'hasStartMarker' => true,
            ],
            'property' => 'hasStartMarker',
            'value' => false,
            'expectedMessage' => $startMessage,
        ];

        yield 'adding directives without a start marker' => [
            'arguments' => [],
            'property' => 'directives',
            'value' => [new Directive('%YAML 1.2')],
            'expectedMessage' => $startMessage,
        ];

        yield 'adding a comment above a missing start marker' => [
            'arguments' => [],
            'property' => 'startMarkerLineComment',
            'value' => new Comment('c'),
            'expectedMessage' => $startMessage,
        ];

        yield 'adding a comment behind a missing start marker' => [
            'arguments' => [],
            'property' => 'startMarkerTrailingComment',
            'value' => new Comment('c'),
            'expectedMessage' => $startMessage,
        ];

        yield 'adding spaces behind a missing start marker' => [
            'arguments' => [],
            'property' => 'format',
            'value' => new DocumentFormat()->withWhitespaceBehindStartMarker(' '),
            'expectedMessage' => $startMessage,
        ];

        yield 'removing the end marker of a document with a comment behind it' => [
            'arguments' => ['endMarkerTrailingComment' => new Comment('c'), 'hasEndMarker' => true],
            'property' => 'hasEndMarker',
            'value' => false,
            'expectedMessage' => $endMessage,
        ];

        yield 'removing the end marker of a document with a comment below it' => [
            'arguments' => ['endMarkerClosingComment' => new Comment('c'), 'hasEndMarker' => true],
            'property' => 'hasEndMarker',
            'value' => false,
            'expectedMessage' => $endMessage,
        ];

        yield 'removing the end marker of a document with blank lines below it' => [
            'arguments' => [
                'format' => new DocumentFormat()->withBlankLinesBehindEndMarker("\n"),
                'hasEndMarker' => true,
            ],
            'property' => 'hasEndMarker',
            'value' => false,
            'expectedMessage' => $endMessage,
        ];

        yield 'adding a comment behind a missing end marker' => [
            'arguments' => [],
            'property' => 'endMarkerTrailingComment',
            'value' => new Comment('c'),
            'expectedMessage' => $endMessage,
        ];

        yield 'adding a comment below a missing end marker' => [
            'arguments' => [],
            'property' => 'endMarkerClosingComment',
            'value' => new Comment('c'),
            'expectedMessage' => $endMessage,
        ];

        yield 'adding blank lines below a missing end marker' => [
            'arguments' => [],
            'property' => 'format',
            'value' => new DocumentFormat()->withBlankLinesBehindEndMarker("\n"),
            'expectedMessage' => $endMessage,
        ];
    }

    /**
     * @param list<string> $directives
     */
    #[DataProvider('provideDirectivesThatCanShareADocumentCases')]
    public function testDirectivesThatCanShareADocument(array $directives): void
    {
        $directives = array_map(static fn (string $text): Directive => new Directive($text), $directives);

        $document = new YamlDocument(directives: $directives, hasStartMarker: true);
        $document->directives = $directives;

        $this->assertSame($directives, $document->directives, 'The document should keep the directives.');
    }

    /**
     * @return iterable<string, array{directives: list<string>}>
     */
    public static function provideDirectivesThatCanShareADocumentCases(): iterable
    {
        yield 'version 1.2' => ['directives' => ['%YAML 1.2']];

        yield 'version 1.1, which YAML 1.2 reads too' => ['directives' => ['%YAML 1.1']];

        yield 'a later minor version' => ['directives' => ['%YAML 1.3']];

        yield 'the directive OpenCV writes, which names no version' => ['directives' => ['%YAML:1.0', '%YAML:1.0']];

        yield 'a version and two handles' => [
            'directives' => ['%YAML 1.2', '%TAG !a! tag:a.com,2026:', '%TAG !b! tag:a.com,2026:'],
        ];

        yield 'unknown directives' => ['directives' => ['%FOO  bar baz', '%FOO  bar baz']];
    }

    /**
     * @param list<string> $directives
     */
    #[DataProvider('provideDirectivesThatCanNotShareADocumentCases')]
    public function testDirectivesThatCanNotShareADocumentThrowInTheConstructor(
        array $directives,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new YamlDocument(
            directives: array_map(static fn (string $text): Directive => new Directive($text), $directives),
            hasStartMarker: true,
        );
    }

    /**
     * @param list<string> $directives
     */
    #[DataProvider('provideDirectivesThatCanNotShareADocumentCases')]
    public function testDirectivesThatCanNotShareADocumentThrowInTheSetter(
        array $directives,
        string $expectedMessage,
    ): void {
        $document = new YamlDocument(hasStartMarker: true);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $document->directives = array_map(static fn (string $text): Directive => new Directive($text), $directives);
    }

    /**
     * @return iterable<string, array{directives: list<string>, expectedMessage: string}>
     */
    public static function provideDirectivesThatCanNotShareADocumentCases(): iterable
    {
        yield 'two versions' => [
            'directives' => ['%YAML 1.2', '%YAML 1.2'],
            'expectedMessage' => 'A YamlDocument can not have more than one %YAML directive.',
        ];

        yield 'two versions apart' => [
            'directives' => ['%YAML 1.1', '%TAG !a! tag:a.com,2026:', '%YAML 1.2'],
            'expectedMessage' => 'A YamlDocument can not have more than one %YAML directive.',
        ];

        yield 'version 2' => [
            'directives' => ['%YAML 2.0'],
            'expectedMessage' => 'A YamlDocument can not have the directive "%YAML 2.0", because YAML Surgeon reads '
                .'YAML 1 only.',
        ];

        yield 'version 11' => [
            'directives' => ['%YAML 11.0'],
            'expectedMessage' => 'A YamlDocument can not have the directive "%YAML 11.0", because YAML Surgeon reads '
                .'YAML 1 only.',
        ];

        yield 'no version' => [
            'directives' => ['%YAML'],
            'expectedMessage' => 'A YamlDocument can not have the directive "%YAML", because YAML Surgeon reads YAML 1 '
                .'only.',
        ];

        yield 'two prefixes for one handle' => [
            'directives' => ['%TAG !a! tag:a.com,2026:', '%TAG !a! tag:b.com,2026:'],
            'expectedMessage' => 'A YamlDocument can not have more than one %TAG directive for the handle "!a!".',
        ];
    }

    public function testChangingTheFormatMarksTheDocumentAsChanged(): void
    {
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        $collection = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionObject($collection)->getProperty('parent')->setRawValue($collection, null);

        $format = $this->createStub(DocumentFormat::class);
        $newFormat = $this->createStub(DocumentFormat::class);

        $document = new YamlDocument($this->createStub(YamlNode::class), format: $format, parent: $collection);

        $this->assertSame($format, $document->format, 'The document should keep the format it was parsed with.');
        $this->assertFalse($document->wasChanged, 'A freshly parsed document is not changed.');

        $document->format = $newFormat;

        $this->assertSame($newFormat, $document->format, 'The document should carry the format it was given.');
        $this->assertTrue($document->wasChanged, 'Changing the format marks the document as changed.');
        $this->assertTrue($collection->wasChanged, 'Changing the format marks the collection as changed too.');
    }

    public function testAClosingCommentIsKeptWithoutMarkingTheDocumentAsChanged(): void
    {
        $closingComment = new Comment(comment: 'done')->withSpacesBefore(0);

        $document = new YamlDocument(
            $this->createStub(YamlNode::class),
            format: $this->createStub(DocumentFormat::class),
            closingComment: $closingComment,
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $closingComment,
            $document->closingComment,
            'The document should keep the closing comment it was parsed with.',
        );
        $this->assertFalse($document->wasChanged, 'A freshly parsed document is not changed.');
    }

    public function testSettingAClosingCommentMarksTheDocumentAsChanged(): void
    {
        $collection = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionObject($collection)->getProperty('parent')->setRawValue($collection, null);

        $closingComment = new Comment(comment: 'done')->withSpacesBefore(0);

        $document = new YamlDocument(
            $this->createStub(YamlNode::class),
            format: $this->createStub(DocumentFormat::class),
            parent: $collection,
        );
        $this->assertNull($document->closingComment, 'A document without a closing comment carries none.');

        $document->closingComment = $closingComment;

        $this->assertSame(
            $closingComment,
            $document->closingComment,
            'The document should carry the comment it was given.',
        );
        $this->assertTrue($document->wasChanged, 'Setting a closing comment marks the document as changed.');
    }

    public function testAClosingCommentCanBeRemoved(): void
    {
        $collection = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionObject($collection)->getProperty('parent')->setRawValue($collection, null);

        $document = new YamlDocument(
            $this->createStub(YamlNode::class),
            format: $this->createStub(DocumentFormat::class),
            closingComment: new Comment(comment: 'done')->withSpacesBefore(0),
            parent: $collection,
        );

        $document->closingComment = null;

        $this->assertNull($document->closingComment, 'The closing comment should be gone.');
        $this->assertTrue($document->wasChanged, 'Removing the closing comment marks the document as changed.');
    }

    public function testRawReturnsTheUnmodifiedSourceOfTheDocument(): void
    {
        $yaml = "---\ntitle: x\n";
        $reference = $this->createMock(YamlReference::class);
        $reference->expects($this->once())->method('__toString')->with()->willReturn($yaml);

        $document = new YamlDocument(
            $this->createStub(YamlNode::class),
            format: $this->createStub(DocumentFormat::class),
            hasStartMarker: true,
            parent: $this->createStub(YamlDocumentCollection::class),
            yaml: $reference,
        );

        $this->assertSame($yaml, $document->raw);
    }

    public function testRawIsEmptyWithoutAYamlReference(): void
    {
        $document = new YamlDocument(
            $this->createStub(YamlNode::class),
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame('', $document->raw);
    }

    public function testDataOnlyIsThePlainDataOfTheNodeItWraps(): void
    {
        $data = $this->createMock(YamlNode::class);
        $data->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['title' => 'A title']);

        $document = new YamlDocument(
            $data,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            ['title' => 'A title'],
            $document->dataOnly,
            'A document should hand out the plain data of the node it wraps.',
        );
    }

    public function testFindAnchoredNodeReturnsTheAnchoredNode(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor(name: 'base', start: 10))
        ;

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $pair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$pair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('base', 100),
            'An alias resolves to the node the anchor of its name sits on.',
        );
    }

    public function testFindAnchoredNodeReturnsNullForAnUndefinedName(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor(name: 'base', start: 10))
        ;

        $anchoredNodePair = $this->createStub(YamlMappingKeyValuePair::class);
        $anchoredNodePair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$anchoredNodePair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertNull(
            $document->findAnchoredNode('other', 100),
            'A name the document never defines resolves to nothing.',
        );
    }

    public function testFindAnchoredNodeDoesNotSeeAnAnchorInAnotherDocument(): void
    {
        // Anchor scope is per document (YAML 1.2.2 section 7.1), so a lookup may never leave its own body. Only a
        // name defined in a sibling document and nowhere else can show that.
        $collection = $this->createStub(YamlDocumentCollection::class);
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor(name: 'base', start: 10))
        ;

        $anchoredNodePair = $this->createStub(YamlMappingKeyValuePair::class);
        $anchoredNodePair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $firstBody = $this->createStub(YamlMapping::class);
        new \ReflectionObject($firstBody)->getProperty('data')->setRawValue($firstBody, [$anchoredNodePair]);
        new \ReflectionObject($firstBody)->getProperty('anchor')->setRawValue($firstBody, null);
        $first = new YamlDocument($firstBody, format: $this->createStub(DocumentFormat::class), parent: $collection);

        $secondBody = $this->createStub(YamlMapping::class);
        new \ReflectionObject($secondBody)->getProperty('data')->setRawValue($secondBody, []);
        new \ReflectionObject($secondBody)->getProperty('anchor')->setRawValue($secondBody, null);
        $second = new YamlDocument(
            $secondBody,
            format: $this->createStub(DocumentFormat::class),
            hasStartMarker: true,
            parent: $collection,
        );

        $this->assertSame(
            $anchoredNode,
            $first->findAnchoredNode('base', 100),
            'The document the anchor is written in resolves it.',
        );
        $this->assertNull(
            $second->findAnchoredNode('base', 100),
            'A document below it does not, however close the anchor sits.',
        );
    }

    public function testFindAnchoredNodeIgnoresAnAnchorBelowTheAlias(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor(name: 'base', start: 200))
        ;

        $anchoredNodePair = $this->createStub(YamlMappingKeyValuePair::class);
        $anchoredNodePair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$anchoredNodePair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertNull(
            $document->findAnchoredNode('base', 100),
            'An alias only ever points backwards, so an anchor written below it does not count.',
        );
    }

    public function testFindAnchoredNodeCountsAnAnchorAtTheAliasOffsetItself(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor(name: 'base', start: 100))
        ;

        $anchoredNodePair = $this->createStub(YamlMappingKeyValuePair::class);
        $anchoredNodePair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$anchoredNodePair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('base', 100),
            'Only an anchor written past the alias is out of reach, not one written at the very same offset.',
        );
    }

    public function testFindAnchoredNodeTakesTheClosestDefinitionAboveTheAlias(): void
    {
        $shadowed = $this->createStub(YamlNode::class);
        new \ReflectionObject($shadowed)->getProperty('anchor')->setRawValue($shadowed, new Anchor(
            name: 'base',
            start: 10,
        ));
        $winner = $this->createStub(YamlNode::class);
        new \ReflectionObject($winner)->getProperty('anchor')->setRawValue($winner, new Anchor(
            name: 'base',
            start: 50,
        ));

        $shadowedPair = $this->createStub(YamlMappingKeyValuePair::class);
        $shadowedPair->method(PropertyHook::get('value'))->willReturn($shadowed);

        $winnerPair = $this->createStub(YamlMappingKeyValuePair::class);
        $winnerPair->method(PropertyHook::get('value'))->willReturn($winner);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$shadowedPair, $winnerPair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $winner,
            $document->findAnchoredNode('base', 100),
            'A name defined twice resolves to the most recent definition in front of the alias.',
        );
        $this->assertSame(
            $shadowed,
            $document->findAnchoredNode('base', 30),
            'An alias between the two definitions still resolves to the first one.',
        );
    }

    public function testFindAnchoredNodeFindsTheAnchorOfTheRootNode(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor(name: 'base', start: 50))
        ;

        $anchoredNodePair = $this->createStub(YamlMappingKeyValuePair::class);
        $anchoredNodePair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$anchoredNodePair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, new Anchor(name: 'base', start: 4)
            ->withWhitespaceAfter("\n"));

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            hasStartMarker: true,
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $body,
            $document->findAnchoredNode('base', 30),
            'An alias above the second definition resolves to the anchored root node.',
        );
        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('base', 100),
            'An anchor below the root node is more recent than the anchor of the root node.',
        );
    }

    public function testFindAnchoredNodeSkipsABranchThatCanNotHoldTheName(): void
    {
        $unreadPair = $this->createMock(YamlMappingKeyValuePair::class);
        $unreadPair->expects($this->never())->method(PropertyHook::get('value'));

        $branch = $this->createStub(YamlMapping::class);
        new \ReflectionObject($branch)->getProperty('data')->setRawValue($branch, [$unreadPair]);
        new \ReflectionObject($branch)->getProperty('anchor')->setRawValue($branch, null);
        $branch->possibleAnchors = ['other'];

        $branchPair = $this->createStub(YamlMappingKeyValuePair::class);
        $branchPair->method(PropertyHook::get('value'))->willReturn($branch);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$branchPair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertNull(
            $document->findAnchoredNode('base', 100),
            'A branch whose candidate list does not carry the name resolves to nothing.',
        );
    }

    public function testFindAnchoredNodeDescendsIntoABranchThatMayHoldTheName(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor(name: 'base', start: 30))
        ;

        $anchoredNodePair = $this->createStub(YamlMappingKeyValuePair::class);
        $anchoredNodePair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $branch = $this->createStub(YamlMapping::class);
        new \ReflectionObject($branch)->getProperty('data')->setRawValue($branch, [$anchoredNodePair]);
        new \ReflectionObject($branch)->getProperty('anchor')->setRawValue($branch, null);
        $branch->possibleAnchors = ['base'];

        $branchPair = $this->createStub(YamlMappingKeyValuePair::class);
        $branchPair->method(PropertyHook::get('value'))->willReturn($branch);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$branchPair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('base', 100),
            'A branch whose candidate list carries the name is walked into.',
        );
    }

    public function testFindAnchoredNodeFindsTheAnchorOnTheValueOfAMergeKeyWithoutMerging(): void
    {
        $anchoredNode = $this->createStub(YamlMapping::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor(name: 'defaults', start: 10)->withWhitespaceAfter("\n"))
        ;
        new \ReflectionObject($anchoredNode)->getProperty('data')->setRawValue($anchoredNode, []);
        $anchoredNode->possibleAnchors = [];

        $mergeKey = $this->createMock(YamlMappingMergeKey::class);
        $mergeKey->expects($this->never())->method(PropertyHook::get('mergedCollections'));
        $mergeKey->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$mergeKey]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('defaults', 100),
            'The walk should read the value of a merge key like the value of a pair, and merge nothing.',
        );
    }

    public function testFindAnchoredNodeWalksTheDocumentOnlyOncePerName(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor(name: 'base', start: 10))
        ;

        $pair = $this->createMock(YamlMappingKeyValuePair::class);
        $pair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$pair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $document->findAnchoredNode('base', 100);

        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('base', 100),
            'The second lookup of a name is answered from the index instead of walking again.',
        );
    }

    public function testForgetAnchorsMakesTheNextLookupWalkAgain(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor(name: 'base', start: 10))
        ;

        $pair = $this->createMock(YamlMappingKeyValuePair::class);
        $pair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$pair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $document->findAnchoredNode('base', 100);
        $document->forgetAnchors('base');

        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('base', 100),
            'A forgotten name is discovered again on the next lookup.',
        );
    }

    public function testFindAnchoredNodeResolvesNothingInADocumentWithAScalarBody(): void
    {
        $body = $this->createStub(YamlNode::class);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertNull(
            $document->findAnchoredNode('base', 100),
            'A document whose body holds no children defines no anchors.',
        );
    }

    public function testIssetAsksTheBody(): void
    {
        $body = $this->createMock(YamlMapping::class);
        $body->expects($this->once())->method('offsetExists')->with('title')->willReturn(true);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertTrue(isset($document['title']), 'A document should ask its body whether a key exists.');
    }

    public function testIssetIsFalseForAScalarBody(): void
    {
        $document = new YamlDocument(
            $this->createStub(YamlString::class),
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertFalse(isset($document['title']), 'A document whose body is a scalar holds no keys.');
    }

    public function testOffsetGetReturnsTheNodeOfTheBody(): void
    {
        $node = $this->createStub(YamlNode::class);
        $body = $this->createMock(YamlMapping::class);
        $body->expects($this->once())->method('offsetGet')->with('title')->willReturn($node);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame($node, $document['title'], 'A document should hand out the node its body holds.');
    }

    public function testOffsetGetThrowsForAScalarBody(): void
    {
        $document = new YamlDocument(
            $this->createStub(YamlString::class),
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'YamlDocument can only be used as an array when its data is a mapping or a sequence.',
        );

        $document->offsetGet('title');
    }

    public function testOffsetSetSetsTheNodeOnTheBody(): void
    {
        $node = $this->createStub(YamlNode::class);
        $body = $this->createMock(YamlMapping::class);
        $body->expects($this->once())->method('offsetSet')->with('title', $node);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $document['title'] = $node; // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetSetWithoutKeyAppendsToTheBody(): void
    {
        $node = $this->createStub(YamlNode::class);
        $body = $this->createMock(YamlSequence::class);
        $body->expects($this->once())->method('offsetSet')->with(null, $node);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $document[] = $node; // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetSetThrowsForAScalarBody(): void
    {
        $document = new YamlDocument(
            $this->createStub(YamlString::class),
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'YamlDocument can only be used as an array when its data is a mapping or a sequence.',
        );

        $document['title'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetUnsetRemovesTheKeyFromTheBody(): void
    {
        $body = $this->createMock(YamlMapping::class);
        $body->expects($this->once())->method('offsetUnset')->with('title');

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        unset($document['title']);
    }

    public function testOffsetUnsetThrowsForAScalarBody(): void
    {
        $document = new YamlDocument(
            $this->createStub(YamlString::class),
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'YamlDocument can only be used as an array when its data is a mapping or a sequence.',
        );

        unset($document['title']);
    }

    public function testSettingTheValueMakesTheNodeItsParent(): void
    {
        $collection = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($collection, null);
        $node = new YamlDocument(
            $this->createStub(YamlNode::class),
            format: $this->createStub(DocumentFormat::class),
            parent: $collection,
        );
        $value = $this->createStub(YamlNode::class);

        $node->data = $value;

        $this->assertSame($node, $value->parent, 'The node should become the parent of its new value.');
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlDocument($this->createStub(YamlNode::class), format: $this->createStub(DocumentFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlDocument format must be a DocumentFormat.');

        $node->format = new \stdClass();
    }
}
