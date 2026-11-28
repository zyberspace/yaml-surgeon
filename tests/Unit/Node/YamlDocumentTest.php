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
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Directive;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlDocument::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(Directive::class)]
#[UsesClass(DocumentFormat::class)]
#[UsesClass(NullFormat::class)]
#[UsesClass(YamlNull::class)]
#[UsesClass(YamlNumber::class)]
#[UsesClass(NumberFormat::class)]
#[UsesClass(YamlString::class)]
#[UsesClass(StringFormat::class)]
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
        yield 'directives' => [
            'property' => 'directives',
            'value' => [new Directive('%YAML 1.2')],
        ];

        yield 'start marker' => [
            'property' => 'hasStartMarker',
            'value' => false,
        ];

        yield 'comment above the start marker' => [
            'property' => 'startMarkerLineComment',
            'value' => new LineComment('c'),
        ];

        yield 'comment behind the start marker' => [
            'property' => 'startMarkerTrailingComment',
            'value' => new TrailingComment('c'),
        ];

        yield 'end marker' => [
            'property' => 'hasEndMarker',
            'value' => false,
        ];

        yield 'comment behind the end marker' => [
            'property' => 'endMarkerTrailingComment',
            'value' => new TrailingComment('c'),
        ];

        yield 'comment below the end marker' => [
            'property' => 'endMarkerClosingComment',
            'value' => new LineComment('c'),
        ];
    }

    /**
     * @param array{
     *     format?: DocumentFormat,
     *     directives?: list<Directive>,
     *     hasStartMarker?: bool,
     *     startMarkerLineComment?: LineComment,
     *     startMarkerTrailingComment?: TrailingComment,
     *     hasEndMarker?: bool,
     *     endMarkerTrailingComment?: TrailingComment,
     *     endMarkerClosingComment?: LineComment,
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
     *         startMarkerLineComment?: LineComment,
     *         startMarkerTrailingComment?: TrailingComment,
     *         hasEndMarker?: bool,
     *         endMarkerTrailingComment?: TrailingComment,
     *         endMarkerClosingComment?: LineComment,
     *     },
     *     expectedMessage: string,
     * }>
     */
    public static function provideAPartOfAMissingMarkerThrowsCases(): iterable
    {
        $startMessage = 'A YamlDocument without a "---" line can not have directives, nor comments or blank lines '
            .'around that line.';
        $endMessage = 'A YamlDocument without a "..." line can not have comments or blank lines behind that line.';

        yield 'directives' => [
            'arguments' => ['directives' => [new Directive('%YAML 1.2')]],
            'expectedMessage' => $startMessage,
        ];

        yield 'comment above the start marker' => [
            'arguments' => ['startMarkerLineComment' => new LineComment('c')],
            'expectedMessage' => $startMessage,
        ];

        yield 'comment behind the start marker' => [
            'arguments' => ['startMarkerTrailingComment' => new TrailingComment('c')],
            'expectedMessage' => $startMessage,
        ];

        yield 'blank lines above the start marker' => [
            'arguments' => ['format' => new DocumentFormat()->withBlankLinesBeforeStartMarker(1)],
            'expectedMessage' => $startMessage,
        ];

        yield 'comment behind the end marker' => [
            'arguments' => ['endMarkerTrailingComment' => new TrailingComment('c')],
            'expectedMessage' => $endMessage,
        ];

        yield 'comment below the end marker' => [
            'arguments' => ['endMarkerClosingComment' => new LineComment('c')],
            'expectedMessage' => $endMessage,
        ];

        yield 'blank lines behind the end marker' => [
            'arguments' => ['format' => new DocumentFormat()->withBlankLinesBehindEndMarker(1)],
            'expectedMessage' => $endMessage,
        ];
    }

    public function testEveryPartOfBothMarkersIsAcceptedWithTheMarkers(): void
    {
        $directives = [new Directive('%YAML 1.2')];
        $format = new DocumentFormat()
            ->withBlankLinesBeforeStartMarker(1)
            ->withLineBreaksBeforeRootNode(0)
            ->withBlankLinesBehindEndMarker(1)
        ;

        $document = new YamlDocument(
            format: $format,
            directives: $directives,
            hasStartMarker: true,
            startMarkerLineComment: new LineComment('a'),
            startMarkerTrailingComment: new TrailingComment('b'),
            hasEndMarker: true,
            endMarkerTrailingComment: new TrailingComment('c'),
            endMarkerClosingComment: new LineComment('d'),
        );

        $this->assertSame($directives, $document->directives, 'The document should keep its directives.');
        $this->assertSame($format, $document->format, 'The document should keep its format.');
        $this->assertSame('a', $document->startMarkerLineComment?->text, 'The comment above "---" should stay.');
        $this->assertSame(
            'b',
            $document->startMarkerTrailingComment?->text,
            'The comment behind "---" should stay.',
        );
        $this->assertSame('c', $document->endMarkerTrailingComment?->text, 'The comment behind "..." should stay.');
        $this->assertSame('d', $document->endMarkerClosingComment?->text, 'The comment below "..." should stay.');
    }

    /**
     * @param array{
     *     format?: DocumentFormat,
     *     directives?: list<Directive>,
     *     hasStartMarker?: bool,
     *     startMarkerLineComment?: LineComment,
     *     startMarkerTrailingComment?: TrailingComment,
     *     hasEndMarker?: bool,
     *     endMarkerTrailingComment?: TrailingComment,
     *     endMarkerClosingComment?: LineComment,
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
     *         startMarkerLineComment?: LineComment,
     *         startMarkerTrailingComment?: TrailingComment,
     *         hasEndMarker?: bool,
     *         endMarkerTrailingComment?: TrailingComment,
     *         endMarkerClosingComment?: LineComment,
     *     },
     *     property: string,
     *     value: mixed,
     *     expectedMessage: string,
     * }>
     */
    public static function provideASetterGuardsTheMarkerItNeedsCases(): iterable
    {
        $startMessage = 'A YamlDocument without a "---" line can not have directives, nor comments or blank lines '
            .'around that line.';
        $endMessage = 'A YamlDocument without a "..." line can not have comments or blank lines behind that line.';

        yield 'removing the start marker of a document with directives' => [
            'arguments' => ['directives' => [new Directive('%YAML 1.2')], 'hasStartMarker' => true],
            'property' => 'hasStartMarker',
            'value' => false,
            'expectedMessage' => $startMessage,
        ];

        yield 'removing the start marker of a document with a comment above it' => [
            'arguments' => ['startMarkerLineComment' => new LineComment('c'), 'hasStartMarker' => true],
            'property' => 'hasStartMarker',
            'value' => false,
            'expectedMessage' => $startMessage,
        ];

        yield 'removing the start marker of a document with a comment behind it' => [
            'arguments' => ['startMarkerTrailingComment' => new TrailingComment('c'), 'hasStartMarker' => true],
            'property' => 'hasStartMarker',
            'value' => false,
            'expectedMessage' => $startMessage,
        ];

        yield 'removing the start marker of a document with blank lines above it' => [
            'arguments' => [
                'format' => new DocumentFormat()->withBlankLinesBeforeStartMarker(1),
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
            'value' => new LineComment('c'),
            'expectedMessage' => $startMessage,
        ];

        yield 'adding a comment behind a missing start marker' => [
            'arguments' => [],
            'property' => 'startMarkerTrailingComment',
            'value' => new TrailingComment('c'),
            'expectedMessage' => $startMessage,
        ];

        yield 'removing the end marker of a document with a comment behind it' => [
            'arguments' => ['endMarkerTrailingComment' => new TrailingComment('c'), 'hasEndMarker' => true],
            'property' => 'hasEndMarker',
            'value' => false,
            'expectedMessage' => $endMessage,
        ];

        yield 'removing the end marker of a document with a comment below it' => [
            'arguments' => ['endMarkerClosingComment' => new LineComment('c'), 'hasEndMarker' => true],
            'property' => 'hasEndMarker',
            'value' => false,
            'expectedMessage' => $endMessage,
        ];

        yield 'removing the end marker of a document with blank lines below it' => [
            'arguments' => [
                'format' => new DocumentFormat()->withBlankLinesBehindEndMarker(1),
                'hasEndMarker' => true,
            ],
            'property' => 'hasEndMarker',
            'value' => false,
            'expectedMessage' => $endMessage,
        ];

        yield 'adding a comment behind a missing end marker' => [
            'arguments' => [],
            'property' => 'endMarkerTrailingComment',
            'value' => new TrailingComment('c'),
            'expectedMessage' => $endMessage,
        ];

        yield 'adding a comment below a missing end marker' => [
            'arguments' => [],
            'property' => 'endMarkerClosingComment',
            'value' => new LineComment('c'),
            'expectedMessage' => $endMessage,
        ];

        yield 'adding blank lines below a missing end marker' => [
            'arguments' => [],
            'property' => 'format',
            'value' => new DocumentFormat()->withBlankLinesBehindEndMarker(1),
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
        yield 'version 1.2' => [
            'directives' => ['%YAML 1.2'],
        ];

        yield 'version 1.1, which YAML 1.2 reads too' => [
            'directives' => ['%YAML 1.1'],
        ];

        yield 'a later minor version' => [
            'directives' => ['%YAML 1.3'],
        ];

        yield 'the directive OpenCV writes, which names no version' => [
            'directives' => ['%YAML:1.0', '%YAML:1.0'],
        ];

        yield 'a version and two handles' => [
            'directives' => ['%YAML 1.2', '%TAG !a! tag:a.com,2026:', '%TAG !b! tag:a.com,2026:'],
        ];

        yield 'unknown directives' => [
            'directives' => ['%FOO  bar baz', '%FOO  bar baz'],
        ];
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
        $closingComment = new LineComment('done')->withIndentation(0);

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

        $closingComment = new LineComment('done')->withIndentation(0);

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
            closingComment: new LineComment('done'),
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
            ->setRawValue($anchoredNode, new Anchor('base'))
        ;

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $pair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$pair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('base', [1], isKey: false),
            'An alias resolves to the node the anchor of its name sits on.',
        );
    }

    public function testFindAnchoredNodeReturnsNullForAnUndefinedName(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor('base'))
        ;

        $anchoredNodePair = $this->createStub(YamlMappingKeyValuePair::class);
        $anchoredNodePair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$anchoredNodePair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertNull(
            $document->findAnchoredNode('other', [1], isKey: false),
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
            ->setRawValue($anchoredNode, new Anchor('base'))
        ;

        $anchoredNodePair = $this->createStub(YamlMappingKeyValuePair::class);
        $anchoredNodePair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $firstBody = $this->createStub(YamlMapping::class);
        new \ReflectionObject($firstBody)->getProperty('data')->setRawValue($firstBody, [$anchoredNodePair]);
        new \ReflectionObject($firstBody)->getProperty('anchor')->setRawValue($firstBody, null);
        new \ReflectionObject($firstBody)->getProperty('yaml')->setValue($firstBody, null);
        $first = new YamlDocument($firstBody, format: $this->createStub(DocumentFormat::class), parent: $collection);

        $secondBody = $this->createStub(YamlMapping::class);
        new \ReflectionObject($secondBody)->getProperty('data')->setRawValue($secondBody, []);
        new \ReflectionObject($secondBody)->getProperty('anchor')->setRawValue($secondBody, null);
        new \ReflectionObject($secondBody)->getProperty('yaml')->setValue($secondBody, null);
        $second = new YamlDocument(
            $secondBody,
            format: $this->createStub(DocumentFormat::class),
            hasStartMarker: true,
            parent: $collection,
        );

        $this->assertSame(
            $anchoredNode,
            $first->findAnchoredNode('base', [1], isKey: false),
            'The document the anchor is written in resolves it.',
        );
        $this->assertNull(
            $second->findAnchoredNode('base', [1], isKey: false),
            'A document below it does not, however close the anchor sits.',
        );
    }

    /**
     * @param list<int>             $path
     * @param null|'first'|'second' $expectedNode
     */
    #[DataProvider('provideFindAnchoredNodeTakesTheLastAnchorInFrontOfThePathCases')]
    public function testFindAnchoredNodeTakesTheLastAnchorInFrontOfThePath(
        array $path,
        bool $isKey,
        ?string $expectedNode,
    ): void {
        $first = $this->createStub(YamlNode::class);
        new \ReflectionObject($first)->getProperty('anchor')->setRawValue($first, new Anchor('base'));
        $firstPair = $this->createStub(YamlMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('value'))->willReturn($first);

        $second = $this->createStub(YamlNode::class);
        new \ReflectionObject($second)->getProperty('anchor')->setRawValue($second, new Anchor('base'));
        $secondPair = $this->createStub(YamlMappingKeyValuePair::class);
        $secondPair->method(PropertyHook::get('value'))->willReturn($second);

        $inner = $this->createStub(YamlMapping::class);
        new \ReflectionObject($inner)->getProperty('data')->setRawValue($inner, [$firstPair, $secondPair]);
        new \ReflectionObject($inner)->getProperty('anchor')->setRawValue($inner, null);
        new \ReflectionObject($inner)->getProperty('yaml')->setValue($inner, $this->createStub(YamlReference::class));
        $inner->possibleAnchors = ['base'];
        $innerPair = $this->createStub(YamlMappingKeyValuePair::class);
        $innerPair->method(PropertyHook::get('value'))->willReturn($inner);

        $outer = $this->createStub(YamlMapping::class);
        new \ReflectionObject($outer)->getProperty('data')->setRawValue($outer, [$innerPair]);
        new \ReflectionObject($outer)->getProperty('anchor')->setRawValue($outer, null);
        new \ReflectionObject($outer)->getProperty('yaml')->setValue($outer, $this->createStub(YamlReference::class));
        $outer->possibleAnchors = ['base'];
        $outerPair = $this->createStub(YamlMappingKeyValuePair::class);
        $outerPair->method(PropertyHook::get('value'))->willReturn($outer);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$outerPair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            match ($expectedNode) {
                'first' => $first,
                'second' => $second,
                null => null,
            },
            $document->findAnchoredNode('base', $path, $isKey),
            'An alias resolves to the last anchor of its name that is written in front of it.',
        );
    }

    /**
     * @return iterable<string, array{path: list<int>, isKey: bool, expectedNode: null|'first'|'second'}>
     */
    public static function provideFindAnchoredNodeTakesTheLastAnchorInFrontOfThePathCases(): iterable
    {
        yield 'a path behind both anchors' => [
            'path' => [0, 0, 2],
            'isKey' => false,
            'expectedNode' => 'second',
        ];

        yield 'a path inside the node of the second anchor' => [
            'path' => [0, 0, 1, 0],
            'isKey' => false,
            'expectedNode' => 'second',
        ];

        yield 'a path inside the node of the first anchor' => [
            'path' => [0, 0, 0, 3],
            'isKey' => false,
            'expectedNode' => 'first',
        ];

        yield 'a path above both anchors' => [
            'path' => [0, 0],
            'isKey' => false,
            'expectedNode' => null,
        ];

        yield 'the value of the entry the second anchor sits on' => [
            'path' => [0, 0, 1],
            'isKey' => false,
            'expectedNode' => 'second',
        ];

        yield 'the key of the entry the second anchor sits on, which comes in front of its value' => [
            'path' => [0, 0, 1],
            'isKey' => true,
            'expectedNode' => 'first',
        ];

        yield 'the key of an entry behind both anchors' => [
            'path' => [0, 0, 2],
            'isKey' => true,
            'expectedNode' => 'second',
        ];
    }

    /**
     * @param class-string<YamlNumber|YamlString> $expectedClass
     */
    #[DataProvider('provideFindAnchoredNodeReadsACopyOfAnAnchoredKeyCases')]
    public function testFindAnchoredNodeReadsACopyOfAnAnchoredKey(int|string $key, string $expectedClass): void
    {
        $value = $this->createStub(YamlNode::class);
        new \ReflectionObject($value)->getProperty('anchor')->setRawValue($value, null);
        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $pair->method(PropertyHook::get('value'))->willReturn($value);
        $pair->method(PropertyHook::get('key'))->willReturn($key);
        new \ReflectionObject($pair)->getProperty('keyAnchor')->setRawValue($pair, new Anchor('base'));

        $body = $this->createStub(YamlFlowMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$pair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $keyNode = $document->findAnchoredNode('base', [1], isKey: false);
        $this->assertInstanceOf($expectedClass, $keyNode, 'A key is no node, so the alias should read a copy of it.');
        $this->assertSame($key, $keyNode->data, 'The copy should hold the key.');
        $this->assertNull(
            $document->findAnchoredNode('other', [1], isKey: false),
            'A key anchor of another name resolves nothing.',
        );
    }

    /**
     * @return iterable<string, array{key: int|string, expectedClass: class-string<YamlNumber|YamlString>}>
     */
    public static function provideFindAnchoredNodeReadsACopyOfAnAnchoredKeyCases(): iterable
    {
        yield 'a string' => [
            'key' => 'base',
            'expectedClass' => YamlString::class,
        ];

        yield 'an integer' => [
            'key' => 80,
            'expectedClass' => YamlNumber::class,
        ];
    }

    public function testFindAnchoredNodeGivesAnAnchoredKeyThePathOfItsPair(): void
    {
        $keyValue = $this->createStub(YamlNode::class);
        new \ReflectionObject($keyValue)->getProperty('anchor')->setRawValue($keyValue, null);
        $keyPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $keyPair->method(PropertyHook::get('value'))->willReturn($keyValue);
        $keyPair->method(PropertyHook::get('key'))->willReturn('a');
        new \ReflectionObject($keyPair)->getProperty('keyAnchor')->setRawValue($keyPair, new Anchor('base'));

        $inner = $this->createStub(YamlFlowMapping::class);
        new \ReflectionObject($inner)->getProperty('data')->setRawValue($inner, [$keyPair]);
        new \ReflectionObject($inner)->getProperty('anchor')->setRawValue($inner, null);
        new \ReflectionObject($inner)->getProperty('yaml')->setValue($inner, $this->createStub(YamlReference::class));
        $inner->possibleAnchors = ['base'];

        $first = $this->createStub(YamlNode::class);
        new \ReflectionObject($first)->getProperty('anchor')->setRawValue($first, null);
        $firstPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('value'))->willReturn($first);
        new \ReflectionObject($firstPair)->getProperty('keyAnchor')->setRawValue($firstPair, null);
        $innerPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $innerPair->method(PropertyHook::get('value'))->willReturn($inner);
        new \ReflectionObject($innerPair)->getProperty('keyAnchor')->setRawValue($innerPair, null);

        $body = $this->createStub(YamlFlowMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$firstPair, $innerPair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertNull(
            $document->findAnchoredNode('base', [0], isKey: false),
            'An alias in front of the mapping that holds the key comes before the anchor of the key.',
        );
        $this->assertNotNull(
            $document->findAnchoredNode('base', [2], isKey: false),
            'An alias behind that mapping comes after the anchor of the key.',
        );
    }

    public function testFindAnchoredNodePutsTheAnchorOfAValueBehindTheAnchorOfItsKey(): void
    {
        $value = $this->createStub(YamlNode::class);
        new \ReflectionObject($value)->getProperty('anchor')->setRawValue($value, new Anchor('base'));
        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $pair->method(PropertyHook::get('value'))->willReturn($value);
        $pair->method(PropertyHook::get('key'))->willReturn('a');
        new \ReflectionObject($pair)->getProperty('keyAnchor')->setRawValue($pair, new Anchor('base'));

        $body = $this->createStub(YamlFlowMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$pair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $value,
            $document->findAnchoredNode('base', [1], isKey: false),
            'The value comes behind its key, so its anchor is the later one.',
        );
    }

    public function testFindAnchoredNodeSkipsAParsedRootNodeThatCanNotHoldTheName(): void
    {
        $pair = $this->createMock(YamlMappingKeyValuePair::class);
        $pair->expects($this->never())->method(PropertyHook::get('value'));

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$pair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, $this->createStub(YamlReference::class));
        $body->possibleAnchors = ['other'];

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertNull(
            $document->findAnchoredNode('base', [1], isKey: false),
            'A name the root node can not hold resolves to nothing without a walk through its entries.',
        );
    }

    public function testFindAnchoredNodeFindsTheAnchorOfTheRootNode(): void
    {
        $unanchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($unanchoredNode)->getProperty('anchor')->setRawValue($unanchoredNode, null);

        $unanchoredNodePair = $this->createStub(YamlMappingKeyValuePair::class);
        $unanchoredNodePair->method(PropertyHook::get('value'))->willReturn($unanchoredNode);

        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor('base'))
        ;

        $anchoredNodePair = $this->createStub(YamlMappingKeyValuePair::class);
        $anchoredNodePair->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')
            ->setRawValue($body, [$unanchoredNodePair, $anchoredNodePair])
        ;
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, new Anchor('base'));
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            hasStartMarker: true,
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $body,
            $document->findAnchoredNode('base', [0], isKey: false),
            'An alias above the second definition resolves to the anchored root node.',
        );
        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('base', [2], isKey: false),
            'An anchor below the root node is more recent than the anchor of the root node.',
        );
    }

    /**
     * @param list<string> $possibleAnchors
     */
    #[DataProvider('provideFindAnchoredNodeDescendsOnlyIntoABranchThatMayHoldTheNameCases')]
    public function testFindAnchoredNodeDescendsOnlyIntoABranchThatMayHoldTheName(
        array $possibleAnchors,
        bool $wasChanged,
        bool $hasSource,
        bool $expectedDescent,
    ): void {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor('base'))
        ;

        $anchoredNodePair = $this->createMock(YamlMappingKeyValuePair::class);
        $anchoredNodePair->expects($expectedDescent ? $this->once() : $this->never())
            ->method(PropertyHook::get('value'))
            ->willReturn($anchoredNode)
        ;

        $branch = $this->createStub(YamlMapping::class);
        new \ReflectionObject($branch)->getProperty('data')->setRawValue($branch, [$anchoredNodePair]);
        new \ReflectionObject($branch)->getProperty('anchor')->setRawValue($branch, null);
        new \ReflectionObject($branch)->getProperty('wasChanged')->setValue($branch, $wasChanged);
        new \ReflectionObject($branch)->getProperty('yaml')
            ->setValue($branch, $hasSource ? $this->createStub(YamlReference::class) : null)
        ;
        $branch->possibleAnchors = $possibleAnchors;

        $branchPair = $this->createStub(YamlMappingKeyValuePair::class);
        $branchPair->method(PropertyHook::get('value'))->willReturn($branch);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$branchPair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $expectedDescent ? $anchoredNode : null,
            $document->findAnchoredNode('base', [1], isKey: false),
            'Only a branch that may hold the name should be walked into.',
        );
    }

    /**
     * @return iterable<string, array{
     *     possibleAnchors: list<string>,
     *     wasChanged: bool,
     *     hasSource: bool,
     *     expectedDescent: bool,
     * }>
     */
    public static function provideFindAnchoredNodeDescendsOnlyIntoABranchThatMayHoldTheNameCases(): iterable
    {
        yield 'a parsed branch without the name' => [
            'possibleAnchors' => ['other'],
            'wasChanged' => false,
            'hasSource' => true,
            'expectedDescent' => false,
        ];

        yield 'a parsed branch with the name' => [
            'possibleAnchors' => ['base'],
            'wasChanged' => false,
            'hasSource' => true,
            'expectedDescent' => true,
        ];

        yield 'a changed branch, whose possible names may be out of date' => [
            'possibleAnchors' => ['other'],
            'wasChanged' => true,
            'hasSource' => true,
            'expectedDescent' => true,
        ];

        yield 'a branch built in code, which has no possible names' => [
            'possibleAnchors' => [],
            'wasChanged' => false,
            'hasSource' => false,
            'expectedDescent' => true,
        ];
    }

    public function testFindAnchoredNodeFindsTheAnchorOnTheValueOfAMergeKeyWithoutMerging(): void
    {
        $anchoredNode = $this->createStub(YamlMapping::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor('defaults'))
        ;
        new \ReflectionObject($anchoredNode)->getProperty('data')->setRawValue($anchoredNode, []);
        new \ReflectionObject($anchoredNode)->getProperty('yaml')
            ->setValue($anchoredNode, $this->createStub(YamlReference::class))
        ;
        $anchoredNode->possibleAnchors = [];

        $mergeKey = $this->createMock(YamlMappingMergeKey::class);
        $mergeKey->expects($this->never())->method(PropertyHook::get('mergedCollections'));
        $mergeKey->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$mergeKey]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('defaults', [1], isKey: false),
            'The walk should read the value of a merge key like the value of a pair, and merge nothing.',
        );
    }

    public function testFindAnchoredNodeWalksTheDocumentOnlyOncePerName(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor('base'))
        ;

        $pair = $this->createMock(YamlMappingKeyValuePair::class);
        $pair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$pair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $document->findAnchoredNode('base', [1], isKey: false);

        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('base', [1], isKey: false),
            'The second lookup of a name is answered from the index instead of walking again.',
        );
    }

    public function testAChangeBelowTheDocumentMakesTheNextLookupWalkAgain(): void
    {
        $anchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($anchoredNode)->getProperty('anchor')
            ->setRawValue($anchoredNode, new Anchor('base'))
        ;

        $pair = $this->createMock(YamlMappingKeyValuePair::class);
        $pair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($anchoredNode);

        $body = $this->createStub(YamlMapping::class);
        new \ReflectionObject($body)->getProperty('data')->setRawValue($body, [$pair]);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument($body, format: $this->createStub(DocumentFormat::class));
        new \ReflectionObject($body)->getProperty('parent')->setRawValue($body, $document);

        $document->findAnchoredNode('base', [1], isKey: false);
        new \ReflectionMethod($body, 'markAsChanged')->invoke($body);

        $this->assertSame(1, $document->revision, 'A change below the document should count as a new revision.');
        $this->assertSame(
            $anchoredNode,
            $document->findAnchoredNode('base', [1], isKey: false),
            'The lookup after a change should walk the document again.',
        );
    }

    public function testANewRootNodeMakesTheNextLookupWalkAgain(): void
    {
        $oldAnchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($oldAnchoredNode)->getProperty('anchor')
            ->setRawValue($oldAnchoredNode, new Anchor('base'))
        ;

        $oldPair = $this->createStub(YamlMappingKeyValuePair::class);
        $oldPair->method(PropertyHook::get('value'))->willReturn($oldAnchoredNode);

        $oldBody = $this->createStub(YamlMapping::class);
        new \ReflectionObject($oldBody)->getProperty('data')->setRawValue($oldBody, [$oldPair]);
        new \ReflectionObject($oldBody)->getProperty('anchor')->setRawValue($oldBody, null);
        new \ReflectionObject($oldBody)->getProperty('yaml')->setValue($oldBody, null);

        $newAnchoredNode = $this->createStub(YamlNode::class);
        new \ReflectionObject($newAnchoredNode)->getProperty('anchor')
            ->setRawValue($newAnchoredNode, new Anchor('base'))
        ;

        $newPair = $this->createStub(YamlMappingKeyValuePair::class);
        $newPair->method(PropertyHook::get('value'))->willReturn($newAnchoredNode);

        $newBody = $this->createStub(YamlMapping::class);
        new \ReflectionObject($newBody)->getProperty('data')->setRawValue($newBody, [$newPair]);
        new \ReflectionObject($newBody)->getProperty('anchor')->setRawValue($newBody, null);
        new \ReflectionObject($newBody)->getProperty('yaml')->setValue($newBody, null);

        $document = new YamlDocument($oldBody, format: $this->createStub(DocumentFormat::class));

        $document->findAnchoredNode('base', [1], isKey: false);
        $document->data = $newBody;

        $this->assertSame(1, $document->revision, 'A new root node should count as a new revision.');
        $this->assertSame(
            $newAnchoredNode,
            $document->findAnchoredNode('base', [1], isKey: false),
            'The lookup after a new root node should find the anchors of that node.',
        );
    }

    public function testFindAnchoredNodeResolvesNothingInADocumentWithAScalarBody(): void
    {
        $body = $this->createStub(YamlNode::class);
        new \ReflectionObject($body)->getProperty('anchor')->setRawValue($body, null);
        new \ReflectionObject($body)->getProperty('yaml')->setValue($body, null);

        $document = new YamlDocument(
            $body,
            format: $this->createStub(DocumentFormat::class),
            parent: $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertNull(
            $document->findAnchoredNode('base', [1], isKey: false),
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
