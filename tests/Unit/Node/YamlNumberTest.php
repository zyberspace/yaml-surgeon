<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlNumber::class)]
final class YamlNumberTest extends TestCase
{
    public function testDataCanBeAnInteger(): void
    {
        $yamLString = new YamlNumber($this->createMock(YamlReference::class), 23, null);

        $this->assertSame(23, $yamLString->data);
    }

    public function testDataCanBeAFloat(): void
    {
        $yamLString = new YamlNumber($this->createMock(YamlReference::class), 24.0, null);

        $this->assertSame(24.0, $yamLString->data);
    }

    #[DataProvider('provideNonNumberDataThrowsExceptionCases')]
    public function testNonNumberDataThrowsException(mixed $nonNumberValue): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlNumber data must be an integer or a float');

        // @phpstan-ignore argument.type
        new YamlNumber($this->createMock(YamlReference::class), $nonNumberValue, null);
    }

    /**
     * @return iterable<array{0: mixed}>
     */
    public static function provideNonNumberDataThrowsExceptionCases(): iterable
    {
        yield ['This is a string'];

        yield [new \stdClass()];
    }
}
