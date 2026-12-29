<?php

declare(strict_types=1);

namespace JsonStreamingParser\Listener;

/**
 * Streams one object at a time from a GeoJSON FeatureCollection or a top-level
 * array, without building the entire collection in memory.
 */
class GeoJsonListener implements ListenerInterface
{
    protected $json;

    protected $stack;
    protected $key;

    // Level is required so we know how nested we are.
    protected $level;

    /**
     * @var callable
     */
    protected $callback;

    private $rootIsArray;

    /**
     * @param callable $callback
     */
    public function __construct($callback = null)
    {
        $this->callback = $callback;
    }

    public function getJson()
    {
        return $this->json;
    }

    public function startDocument(): void
    {
        $this->json = null;
        $this->rootIsArray = false;
        $this->stack = [];
        $this->level = 0;
        // Key is an array so that we can can remember keys per level to avoid
        // it being reset when processing child keys.
        $this->key = [];
    }

    public function endDocument(): void
    {
        // w00t!
    }

    public function startObject(): void
    {
        $this->level++;
        if (2 === $this->level) {
            // Skip the features wrapper, but keep the object itself in a root array.
            $this->stack = [];
            $this->key[$this->level] = null;
            if (!$this->rootIsArray) {
                return;
            }
            $this->json = null;
        }
        $this->stack[] = [];
    }

    public function endObject(): void
    {
        $this->endContainer(true);
    }

    public function startArray(): void
    {
        if (0 === $this->level) {
            $this->rootIsArray = true;
        }
        $this->startObject();
    }

    public function endArray(): void
    {
        $this->endContainer(false);
    }

    public function key(string $key): void
    {
        $this->key[$this->level] = $key;
    }

    /**
     * Value may be a string, integer, boolean, null.
     */
    public function value($value): void
    {
        $obj = array_pop($this->stack);
        if (isset($this->key[$this->level])) {
            $obj[$this->key[$this->level]] = $value;
            $this->key[$this->level] = null;
        } else {
            $obj[] = $value;
        }
        $this->stack[] = $obj;
    }

    public function whitespace(string $whitespace): void
    {
    }

    private function endContainer(bool $isObject): void
    {
        $this->level--;
        $obj = array_pop($this->stack);
        if (!empty($this->stack)) {
            $this->value($obj);

            return;
        }

        $this->json = $obj;
        $isItem = $this->rootIsArray ? ($isObject && 1 === $this->level) : 2 === $this->level;
        if ($isItem && \is_callable($this->callback)) {
            \call_user_func($this->callback, $this->json);
        }
    }
}
