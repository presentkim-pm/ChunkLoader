<?php

declare(strict_types=1);

namespace blugin\chunkloader\tests;

use blugin\chunkloader\ChunkListCodec;
use PHPUnit\Framework\TestCase;

final class ChunkListCodecTest extends TestCase{
    public function testRoundTrip() : void{
        $chunks = [[0, 0], [-1, 5], [123456, -654321]];
        self::assertSame($chunks, ChunkListCodec::decode(ChunkListCodec::encode($chunks)));
        self::assertSame([], ChunkListCodec::decode(ChunkListCodec::encode([])));
    }

    public function testLegacyHashes() : void{
        foreach([[0, 0], [1, 2], [-1, -1], [-300, 7], [7, -300], [2147483647, -2147483648]] as [$x, $z]){
            self::assertSame([$x, $z], ChunkListCodec::fromLegacyHash(ChunkListCodec::toLegacyHash($x, $z)));
        }
        self::assertSame([[1, 2], [-1, -1]], ChunkListCodec::decode("[" . ChunkListCodec::toLegacyHash(1, 2) . "," . ChunkListCodec::toLegacyHash(-1, -1) . "]"));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidProvider() : iterable{
        yield "not json" => ["{"];
        yield "scalar" => ["5"];
        yield "string entry" => ['["a"]'];
        yield "short pair" => ["[[1]]"];
        yield "float pair" => ["[[1.5, 2]]"];
        yield "long pair" => ["[[1, 2, 3]]"];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidProvider')]
    public function testInvalid(string $content) : void{
        $this->expectException(\InvalidArgumentException::class);
        ChunkListCodec::decode($content);
    }
}
