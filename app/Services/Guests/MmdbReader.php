<?php

namespace App\Services\Guests;

use RuntimeException;

/** Reads a MaxMind DB (.mmdb) file from disk, without loading it into memory. */
final class MmdbReader
{
    private const MARKER = "\xab\xcd\xefMaxMind.com";

    /** @var resource */
    private $handle;

    /** @var array<string, mixed> */
    public readonly array $metadata;

    private int $nodes;

    private int $recordBits;

    private int $treeSize;

    /** Where the section that pointers count from starts. */
    private int $base = 0;

    public function __construct(string $file)
    {
        $this->handle = @fopen($file, 'rb') ?: throw new RuntimeException("Cannot open {$file}");
        $size = fstat($this->handle)['size'];
        $tailStart = max(0, $size - 131_072);
        fseek($this->handle, $tailStart);
        $tail = (string) stream_get_contents($this->handle);
        $marker = strrpos($tail, self::MARKER);
        if ($marker === false) {
            throw new RuntimeException("{$file} is not a MaxMind DB");
        }
        $this->base = $tailStart + $marker + strlen(self::MARKER);
        $this->metadata = (array) $this->decode($this->base)[0];
        $this->nodes = (int) ($this->metadata['node_count'] ?? 0);
        $this->recordBits = (int) ($this->metadata['record_size'] ?? 0);
        if ($this->nodes < 1 || ! in_array($this->recordBits, [24, 28, 32], true)) {
            throw new RuntimeException("{$file} has an unknown layout");
        }
        $this->treeSize = intdiv($this->recordBits * 2, 8) * $this->nodes;
        $this->base = $this->treeSize + 16;
    }

    public function __destruct()
    {
        if (isset($this->handle) && is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /** @return ?array<string, mixed> what the database says about the address */
    public function get(string $ip): ?array
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return null;
        }
        if ((int) $this->metadata['ip_version'] === 6 && strlen($packed) === 4) {
            $packed = str_repeat("\0", 12).$packed;
        } elseif ((int) $this->metadata['ip_version'] === 4 && strlen($packed) === 16) {
            return null;
        }
        $node = 0;
        for ($bit = 0, $bits = strlen($packed) * 8; $bit < $bits && $node < $this->nodes; $bit++) {
            $node = $this->child($node, (ord($packed[$bit >> 3]) >> (7 - ($bit & 7))) & 1);
        }
        if ($node <= $this->nodes) {
            return null;
        }
        $value = $this->decode($this->treeSize + $node - $this->nodes)[0];

        return is_array($value) ? $value : null;
    }

    private function child(int $node, int $side): int
    {
        $size = intdiv($this->recordBits * 2, 8);
        $b = array_values(unpack('C*', $this->read($node * $size, $size)));

        return match ($this->recordBits) {
            24 => ($b[$side * 3] << 16) | ($b[$side * 3 + 1] << 8) | $b[$side * 3 + 2],
            28 => $side === 0 ? (($b[3] & 0xF0) << 20) | ($b[0] << 16) | ($b[1] << 8) | $b[2]
                : (($b[3] & 0x0F) << 24) | ($b[4] << 16) | ($b[5] << 8) | $b[6],
            default => ($b[$side * 4] << 24) | ($b[$side * 4 + 1] << 16) | ($b[$side * 4 + 2] << 8) | $b[$side * 4 + 3],
        };
    }

    /** @return array{0: mixed, 1: int} the value at this offset and the offset after it */
    private function decode(int $at, int $depth = 0): array
    {
        if ($depth > 32) {
            throw new RuntimeException('MaxMind DB nested too deeply');
        }
        $control = ord($this->read($at++, 1));
        $type = $control >> 5;
        if ($type === 1) {
            $extra = ($control >> 3) & 3;
            $bytes = $this->read($at, $extra + 1);
            $value = $this->int($bytes);
            $pointer = $extra === 3 ? $value : ((($control & 7) << (8 * ($extra + 1))) | $value) + [0, 2048, 526336][$extra];

            return [$this->decode($this->base + $pointer, $depth + 1)[0], $at + $extra + 1];
        }
        if ($type === 0) {
            $type = 7 + ord($this->read($at++, 1));
        }
        $size = $control & 31;
        if ($size >= 29) {
            $extra = $size - 28;
            $size = [1 => 29, 2 => 285, 3 => 65821][$extra] + $this->int($this->read($at, $extra));
            $at += $extra;
        }

        switch ($type) {
            case 7: // map
            case 11: // array
                $out = [];
                for ($i = 0; $i < $size; $i++) {
                    $key = $i;
                    if ($type === 7) {
                        [$key, $at] = $this->decode($at, $depth + 1);
                    }
                    [$out[$key], $at] = $this->decode($at, $depth + 1);
                }

                return [$out, $at];
            case 14: // boolean: the size is the value
                return [$size !== 0, $at];
        }
        $raw = $size === 0 ? '' : $this->read($at, $size);
        $value = match ($type) {
            2, 4 => $raw,
            3 => unpack('E', $raw)[1],
            15 => unpack('G', $raw)[1],
            5, 6, 9 => $this->int($raw),
            default => bin2hex($raw),
        };

        return [$value, $at + $size];
    }

    private function int(string $bytes): int
    {
        $value = 0;
        foreach (str_split($bytes) as $byte) {
            $value = ($value << 8) | ($byte === '' ? 0 : ord($byte));
        }

        return $value;
    }

    private function read(int $at, int $length): string
    {
        fseek($this->handle, $at);
        $bytes = fread($this->handle, $length);
        if ($bytes === false || strlen($bytes) !== $length) {
            throw new RuntimeException('MaxMind DB ends too early');
        }

        return $bytes;
    }
}
