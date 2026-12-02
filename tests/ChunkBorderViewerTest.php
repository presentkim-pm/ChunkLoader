<?php

declare(strict_types=1);

namespace blugin\chunkloader\tests;

use blugin\chunkloader\ChunkBorderViewer;
use PHPUnit\Framework\TestCase;

final class ChunkBorderViewerTest extends TestCase{

    public function testEdgeColumnsAreTheOuterRingOfTheChunk() : void{
        $columns = ChunkBorderViewer::getEdgeColumns(-1, 2);

        self::assertCount(60, $columns);
        self::assertCount(60, array_unique(array_map(static fn(array $c) : string => $c[0] . "," . $c[1], $columns)));
        foreach($columns as [$x, $z]){
            self::assertGreaterThanOrEqual(-16, $x);
            self::assertLessThanOrEqual(-1, $x);
            self::assertGreaterThanOrEqual(32, $z);
            self::assertLessThanOrEqual(47, $z);
            self::assertTrue($x === -16 || $x === -1 || $z === 32 || $z === 47);
        }
    }

    public function testCornerColumnsAreOnTheEdge() : void{
        $corners = ChunkBorderViewer::getCornerColumns(1, 1);

        self::assertSame([[16, 16], [31, 16], [16, 31], [31, 31]], $corners);
        $edge = array_map(static fn(array $c) : string => $c[0] . "," . $c[1], ChunkBorderViewer::getEdgeColumns(1, 1));
        foreach($corners as [$x, $z]){
            self::assertContains($x . "," . $z, $edge);
        }
    }
}
