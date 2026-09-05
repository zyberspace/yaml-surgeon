<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlBoolean;

/**
 * @internal
 */
#[CoversClass(YamlBoolean::class)]
final class YamlBooleanTest extends TestCase
{
    public function testDataCanBeTrue(): void
    {
        $yamlBoolean = new YamlBoolean(true, null);

        $this->assertTrue($yamlBoolean->data, 'A YamlBoolean holds true.');
    }

    public function testDataCanBeFalse(): void
    {
        $yamlBoolean = new YamlBoolean(false, null);

        $this->assertFalse($yamlBoolean->data, 'A YamlBoolean holds false.');
    }

    #[DataProvider('provideNonBooleanDataThrowsErrorCases')]
    public function testNonBooleanDataThrowsError(mixed $nonBooleanValue): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlBoolean data must be a boolean.');

        // @phpstan-ignore argument.type
        new YamlBoolean($nonBooleanValue, null);
    }

    /**
     * @return iterable<string, array{nonBooleanValue: mixed}>
     */
    public static function provideNonBooleanDataThrowsErrorCases(): iterable
    {
        yield 'the string spelling of true' => [
            'nonBooleanValue' => 'true',
        ];

        yield 'one' => [
            'nonBooleanValue' => 1,
        ];

        yield 'zero' => [
            'nonBooleanValue' => 0,
        ];

        yield 'null' => [
            'nonBooleanValue' => null,
        ];

        yield 'object' => [
            'nonBooleanValue' => new \stdClass(),
        ];
    }

    public function testDataOnlyIsTheBoolean(): void
    {
        $yamlBooleanTrue = new YamlBoolean(true, null);
        $yamlBooleanFalse = new YamlBoolean(false, null);

        $this->assertTrue($yamlBooleanTrue->dataOnly, 'A true YamlBoolean is true as plain PHP data.');
        $this->assertFalse($yamlBooleanFalse->dataOnly, 'A false YamlBoolean is false as plain PHP data.');
    }
}
