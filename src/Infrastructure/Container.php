<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure;

defined('ABSPATH') || exit;

use RuntimeException;

final class Container
{
    /** @var array<string, callable(self): object> */
    private array $bindings = [];

    /** @var array<string, object> */
    private array $instances = [];

    /**
     * @param callable(self):object $factory
     */
    public function bind(string $id, callable $factory): void
    {
        $this->bindings[$id] = $factory;
    }

    public function singleton(string $id, object $instance): void
    {
        $this->instances[$id] = $instance;
    }

    /**
     * Resolve an entry from the container.
     *
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            /** @var T */
            return $this->instances[$id];
        }

        if (!isset($this->bindings[$id])) {
            throw new RuntimeException('No binding found for requested service.');
        }

        $obj = ($this->bindings[$id])($this);

        $this->instances[$id] = $obj;

        /** @var T */
        return $obj;
    }
}
