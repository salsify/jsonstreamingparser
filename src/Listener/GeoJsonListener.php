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
    private $skippingArray;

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
        $this->skippingArray = false;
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
        if (!$this->skippingArray) {
            $this->stack[] = [];
        }
    }

    public function endObject(): void
    {
        $this->level--;
        if ($this->skippingArray) {
            $this->skippingArray = $this->level > 1;

            return;
        }

        $obj = array_pop($this->stack);
        if (!empty($this->stack)) {
            $this->value($obj);

            return;
        }

        $this->json = $obj;
        $itemLevel = $this->rootIsArray ? 1 : 2;
        if ($itemLevel === $this->level && \is_callable($this->callback)) {
            \call_user_func($this->callback, $this->json);
        }
    }

    public function startArray(): void
    {
        if (0 === $this->level) {
            $this->rootIsArray = true;
        } elseif ($this->rootIsArray && 1 === $this->level) {
            // A direct array is not an object to emit. Track only its nesting depth.
            $this->skippingArray = true;
        }
        $this->startObject();
    }

    public function endArray(): void
    {
        $this->endObject();
    }

    public function key(string $key): void
    {
        if (!$this->skippingArray) {
            $this->key[$this->level] = $key;
        }
    }

    /**
     * Value may be a string, integer, boolean, null.
     */
    public function value($value): void
    {
        if ($this->skippingArray) {
            return;
        }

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
}
