<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlNull;

/**
 * @internal
 */
#[CoversClass(YamlNull::class)]
final class YamlNullTest extends TestCase
{
    public function testDataCanBeNull(): void
    {
        $yamlNull = new YamlNull(null, null);

        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertNull($yamlNull->data, 'A YamlNull holds null.');
    }

    #[DataProvider('provideNonNullDataThrowsErrorCases')]
    public function testNonNullDataThrowsError(mixed $nonNullValue): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlNull data must be null.');

        // @phpstan-ignore argument.type
        new YamlNull($nonNullValue, null);
    }

    /**
     * @return iterable<string, array{nonNullValue: mixed}>
     */
    public static function provideNonNullDataThrowsErrorCases(): iterable
    {
        yield 'the string spelling of null' => [
            'nonNullValue' => 'null',
        ];

        yield 'empty string' => [
            'nonNullValue' => '',
        ];

        yield 'zero' => [
            'nonNullValue' => 0,
        ];

        yield 'false' => [
            'nonNullValue' => false,
        ];

        yield 'empty array' => [
            'nonNullValue' => [],
        ];

        yield 'object' => [
            'nonNullValue' => new \stdClass(),
        ];
    }

    public function testDataOnlyIsNull(): void
    {
        $yamlNull = new YamlNull(null, null);

        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertNull($yamlNull->dataOnly, 'A YamlNull is null as plain PHP data.');
    }
}
