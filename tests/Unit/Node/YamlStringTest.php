<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlString;

/**
 * @internal
 */
#[CoversClass(YamlString::class)]
final class YamlStringTest extends TestCase
{
    public function testDataCanBeAString(): void
    {
        $yamlString = new YamlString('This is a string', null);

        $this->assertSame('This is a string', $yamlString->data);
    }

    #[DataProvider('provideNonStringDataThrowsExceptionCases')]
    public function testNonStringDataThrowsException(mixed $nonStringValue): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlString data must be a string');

        // @phpstan-ignore argument.type
        new YamlString($nonStringValue, null);
    }

    /**
     * @return iterable<array{0: mixed}>
     */
    public static function provideNonStringDataThrowsExceptionCases(): iterable
    {
        yield [23];

        yield [24.0];

        yield [new \stdClass()];
    }
}
