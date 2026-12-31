<?php

declare(strict_types=1);

namespace JsonStreamingParser\Test;

use JsonStreamingParser\Listener\GeoJsonListener;
use JsonStreamingParser\Parser;
use PHPUnit\Framework\TestCase;

class GeoJsonListenerTest extends TestCase
{
    public function testExample(): void
    {
        $filePath = __DIR__.'/data/example.geojson';

        $coordsCount = 0;
        $figures = [];

        $listener = new GeoJsonListener(function ($item) use (&$coordsCount, &$figures): void {
            $coordsCount += \count($item['geometry']['coordinates']);
            $figures[] = $item['geometry']['type'];
        });
        $stream = fopen($filePath, 'r');
        try {
            $parser = new Parser($stream, $listener);
            $parser->parse();
            fclose($stream);
        } catch (\Exception $e) {
            fclose($stream);
            throw $e;
        }

        $this->assertSame(9, $coordsCount);

        $expectedFigures = ['Point', 'LineString', 'Polygon', 'Point'];
        $this->assertSame($expectedFigures, $figures);
    }

    public function testTopLevelArrayEmitsEachCompleteObject(): void
    {
        $json = '[
            {"id":707860,"coord":{"lon":34.283333,"lat":44.549999}},
            {"id":519188,"coord":{"lon":37.666668,"lat":55.683334}},
            {"id":1283378,"coord":{"lon":84.633331,"lat":28},"tags":[{"name":"Gorkhā"}]},
            {"id":1270260,"coord":{"lon":76,"lat":29},"name":"State of Haryāna"}
        ]';
        $items = [];
        $listener = new GeoJsonListener(function ($item) use (&$items): void {
            $items[] = $item;
        });

        $this->parse($json, $listener);

        $this->assertSame(json_decode($json, true), $items);
        $this->assertNull($listener->getJson());
    }

    public function testReusingListenerAcrossArraysAndFeatureCollections(): void
    {
        $items = [];
        $listener = new GeoJsonListener(function ($item) use (&$items): void {
            $items[] = $item;
        });

        $this->parse('[{}]', $listener);
        $this->assertSame([[]], $items);
        $this->assertNull($listener->getJson());

        $this->parse('[]', $listener);
        $this->assertSame([[]], $items);
        $this->assertSame([], $listener->getJson());

        $this->parse('{"type":"FeatureCollection","features":[{"type":"Feature","id":1}]}', $listener);
        $this->assertSame([[], ['type' => 'Feature', 'id' => 1]], $items);
        $this->assertNull($listener->getJson());
    }

    public function testOnlyDirectObjectsInTheRootArrayAreEmitted(): void
    {
        $items = [];
        $listener = new GeoJsonListener(function ($item) use (&$items): void {
            $items[] = $item;
        });

        $this->parse('[null,{"id":1},[{"id":2},[{"id":3}]],{"id":4,"":false,"0":null,"data":[{"id":5}]}]', $listener);

        $this->assertSame([
            ['id' => 1],
            ['id' => 4, '' => false, 0 => null, 'data' => [['id' => 5]]],
        ], $items);
    }

    public function testSkippedArrayIsNotRetainedAsTheCurrentItem(): void
    {
        $listener = new GeoJsonListener();
        $listener->startDocument();
        $listener->startArray();
        $listener->startArray();
        $listener->startObject();
        $listener->key('id');
        $listener->value(1);
        $listener->endObject();
        $listener->endArray();

        $this->assertNull($listener->getJson());

        $listener->endArray();
        $listener->endDocument();
    }

    private function parse(string $json, GeoJsonListener $listener): void
    {
        $stream = fopen('php://memory', 'w+');
        try {
            fwrite($stream, $json);
            rewind($stream);
            (new Parser($stream, $listener))->parse();
        } finally {
            fclose($stream);
        }
    }
}
