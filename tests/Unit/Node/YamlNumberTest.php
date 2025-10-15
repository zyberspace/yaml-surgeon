<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlNumber;

/**
 * @internal
 */
#[CoversClass(YamlNumber::class)]
final class YamlNumberTest extends TestCase
{
    public function testDataCanBeAnInteger(): void
    {
        $yamlNumber = new YamlNumber(23, null);

        $this->assertSame(23, $yamlNumber->data);
    }

    public function testDataCanBeAFloat(): void
    {
        $yamlNumber = new YamlNumber(24.0, null);

        $this->assertSame(24.0, $yamlNumber->data);
    }

    #[DataProvider('provideNonNumberDataThrowsExceptionCases')]
    public function testNonNumberDataThrowsException(mixed $nonNumberValue): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlNumber data must be an integer or a float');

        // @phpstan-ignore argument.type
        new YamlNumber($nonNumberValue, null);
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
