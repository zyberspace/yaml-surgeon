<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlString::class)]
final class YamlStringTest extends TestCase
{
    public function testDataCanBeAString(): void
    {
        $yamLString = new YamlString($this->createMock(YamlReference::class), 'This is a string', null);

        $this->assertSame('This is a string', $yamLString->data);
    }

    #[DataProvider('nonStringDataThrowsExceptionDataProvider')]
    public function testNonStringDataThrowsException(mixed $nonStringValue): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlString data must be a string');

        // @phpstan-ignore argument.type
        new YamlString($this->createMock(YamlReference::class), $nonStringValue, null);
    }

    /**
     * @return iterable<array{0: mixed}>
     */
    public static function nonStringDataThrowsExceptionDataProvider(): iterable
    {
        yield [23];

        yield [24.0];

        yield [new \stdClass()];
    }
}
