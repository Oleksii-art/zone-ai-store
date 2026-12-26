<?php
declare(strict_types=1);

/** Small local persistence layer. A separate lock protects atomic read-modify-write. */
final class Store {
    public function __construct(private readonly string $dir) {}

    public function read(): array { return $this->access(false, static fn(array $state): array => $state); }
    public function change(callable $callback): mixed { return $this->access(true, $callback); }

    private function access(bool $write, callable $callback): mixed {
        if (!is_dir($this->dir) && !mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new RuntimeException('Cannot create storage');
        }
        $lock = fopen($this->dir . '/state.lock', 'c');
        if (!$lock) throw new RuntimeException('Cannot open storage lock');
        try {
            if (!flock($lock, $write ? LOCK_EX : LOCK_SH)) throw new RuntimeException('Cannot lock storage');
            $file = $this->dir . '/state.json';
            $state = is_file($file)
                ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)
                : ['products'=>[], 'users'=>[], 'conversations'=>[], 'orders'=>[], 'prompts'=>[], 'limits'=>[]];
            if (!is_array($state)) throw new RuntimeException('Invalid storage');
            $result = $callback($state);
            if ($write) {
                $json = json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                $tmp = tempnam($this->dir, 'state-');
                if ($tmp === false) throw new RuntimeException('Cannot create temporary file');
                try {
                    if (file_put_contents($tmp, $json) !== strlen($json) || !chmod($tmp, 0600) || !rename($tmp, $file)) {
                        throw new RuntimeException('Cannot commit storage');
                    }
                } finally { if (is_file($tmp)) unlink($tmp); }
            }
            return $result;
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }
}
