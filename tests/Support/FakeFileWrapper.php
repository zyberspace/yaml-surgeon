<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Support;

final class FakeFileWrapper
{
    private const array INITIAL_OPTIONS = [
        'size' => 0,
        'fail_to_open' => false,
        'fail_to_read' => false,
        'fail_to_lock' => false,
    ];

    public static int $lockAttempts = 0;

    /**
     * @var array{
     *     size: int,
     *     fail_to_open: bool,
     *     fail_to_read: bool,
     *     fail_to_lock: bool,
     * }
     */
    private static array $defaultOptions = self::INITIAL_OPTIONS;

    /**
     * @var array{
     *     size: int,
     *     fail_to_open: bool,
     *     fail_to_read: bool,
     *     fail_to_lock: bool,
     * }
     */
    private array $options = self::INITIAL_OPTIONS;

    private int $position = 0;

    public static function setDefaultSize(int $size): void
    {
        self::$defaultOptions['size'] = $size;
    }

    public static function setDefaultFailToOpen(bool $failToOpen): void
    {
        self::$defaultOptions['fail_to_open'] = $failToOpen;
    }

    public static function setDefaultFailToRead(bool $failToRead): void
    {
        self::$defaultOptions['fail_to_read'] = $failToRead;
    }

    public static function resetDefaultOptions(): void
    {
        self::$defaultOptions = self::INITIAL_OPTIONS;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        $this->options = $this->parseOptions($path);
        $this->position = 0;

        return !$this->options['fail_to_open'];
    }

    public function stream_lock(int $operation): bool
    {
        self::$lockAttempts++;

        return !$this->options['fail_to_lock'];
    }

    public function stream_seek(int $offset, int $whence = SEEK_SET): bool
    {
        if ($whence === SEEK_SET) {
            $this->position = $offset;
        } elseif ($whence === SEEK_CUR) {
            $this->position += $offset;
        } elseif ($whence === SEEK_END) {
            $this->position = $this->options['size'] + $offset;
        }

        return $this->position >= 0 && $this->position <= $this->options['size'];
    }

    public function stream_read(int $count): false|string
    {
        if ($this->options['fail_to_read']) {
            return false;
        }

        if ($this->position >= $this->options['size']) {
            return '';
        }

        $bytesToRead = min($count, $this->options['size'] - $this->position);
        $this->position += $bytesToRead;

        return str_repeat('a', $bytesToRead);
    }

    /**
     * @return array{size: int, mode: int}
     */
    public function url_stat(string $path, int $flags): array
    {
        $options = $this->parseOptions($path);

        return [
            'size' => $options['size'],
            'mode' => 0o100644, // Required for the is_file() check
        ];
    }

    /**
     * @return array{
     *     size: int,
     *     fail_to_open: bool,
     *     fail_to_read: bool,
     *     fail_to_lock: bool,
     * }
     */
    private function parseOptions(string $path): array
    {
        $parts = parse_url($path);
        parse_str($parts['query'] ?? '', $query);

        $options = self::$defaultOptions;

        // Size can be a string like '30MB' or '30M' or '30K' or '30KB'
        if (isset($query['size']) && \is_string($query['size'])) {
            $options['size'] = ini_parse_quantity($query['size']);
        }

        if (isset($query['fail_to_open'])) {
            $options['fail_to_open'] = $query['fail_to_open'] === 'true';
        }

        if (isset($query['fail_to_read'])) {
            $options['fail_to_read'] = $query['fail_to_read'] === 'true';
        }

        if (isset($query['fail_to_lock'])) {
            $options['fail_to_lock'] = $query['fail_to_lock'] === 'true';
        }

        return $options;
    }
}
