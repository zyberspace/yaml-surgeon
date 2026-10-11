<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Support;

final class InMemoryFileWrapper
{
    /**
     * @var array<string, array{content: string, mode: int}>
     */
    public static array $files = [];

    public static bool $failToChmod = false;

    public static bool $failToWrite = false;

    private string $path = '';

    public static function reset(): void
    {
        self::$files = [];
        self::$failToChmod = false;
        self::$failToWrite = false;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        if (str_starts_with($mode, 'x') && isset(self::$files[$path])) {
            return false;
        }

        self::$files[$path] ??= ['content' => '', 'mode' => 0o100644];
        $this->path = $path;

        return true;
    }

    public function stream_write(string $data): int
    {
        if (self::$failToWrite) {
            return 0;
        }

        self::$files[$this->path]['content'] .= $data;

        return \strlen($data);
    }

    public function stream_close(): void
    {
    }

    public function stream_metadata(string $path, int $option, mixed $value): bool
    {
        if (self::$failToChmod || $option !== STREAM_META_ACCESS || !isset(self::$files[$path]) || !\is_int($value)) {
            return false;
        }

        self::$files[$path]['mode'] = 0o100000 | $value;

        return true;
    }

    /**
     * @return array{size: int, mode: int}|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        if (!isset(self::$files[$path])) {
            return false;
        }

        return [
            'size' => \strlen(self::$files[$path]['content']),
            'mode' => self::$files[$path]['mode'],
        ];
    }

    public function rename(string $from, string $to): bool
    {
        self::$files[$to] = self::$files[$from];
        unset(self::$files[$from]);

        return true;
    }

    public function unlink(string $path): bool
    {
        unset(self::$files[$path]);

        return true;
    }
}
