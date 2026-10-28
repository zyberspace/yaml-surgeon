<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;

/**
 * @internal
 */
#[CoversClass(DumpOptions::class)]
final class DumpOptionsTest extends TestCase
{
    public function testTheOptionsAreOffByDefault(): void
    {
        $options = new DumpOptions();

        $this->assertTrue($options->withDirectives, 'Directives should be written by default.');
        $this->assertFalse($options->forceRecreate, 'Unchanged nodes should be copied by default.');
    }

    public function testTheOptionsKeepTheirValues(): void
    {
        $options = new DumpOptions(withDirectives: false, forceRecreate: true);

        $this->assertFalse($options->withDirectives, 'The option to leave out the directives should be kept.');
        $this->assertTrue($options->forceRecreate, 'The option to regenerate every node should be kept.');
    }
}
