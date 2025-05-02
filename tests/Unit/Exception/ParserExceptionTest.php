<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Exception;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class ParserExceptionTest extends TestCase
{
    public function testConstructorDefaultValues(): void
    {
        $exception = new ParserException('Test message');

        $this->assertSame('Test message', $exception->getMessage());
        $this->assertNull($exception->yaml);
        $this->assertSame(0, $exception->getCode());
        $this->assertNull($exception->getPrevious());
    }

    public function testWithoutYaml(): void
    {
        $exception = new ParserException('Test message');

        $this->assertSame('Test message', $exception->getMessage());
        $this->assertNull($exception->yaml);
    }

    public function testWithYaml(): void
    {
        $yaml = new YamlReference(new YamlDataHolder(<<<'YAML'
            foo: bar
            fuz: baz

            YAML));

        $exception = new ParserException('Test message', $yaml);

        $this->assertSame($yaml, $exception->yaml);
        $this->assertSame(<<<'MESSAGE'
            Test message
            """
            foo: bar
            fuz: baz
            """
            MESSAGE, $exception->getMessage());
    }
}
