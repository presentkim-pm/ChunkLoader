<?php

/*
 *
 *  ____  _             _         _____
 * | __ )| |_   _  __ _(_)_ __   |_   _|__  __ _ _ __ ___
 * |  _ \| | | | |/ _` | | '_ \    | |/ _ \/ _` | '_ ` _ \
 * | |_) | | |_| | (_| | | | | |   | |  __/ (_| | | | | | |
 * |____/|_|\__,_|\__, |_|_| |_|   |_|\___|\__,_|_| |_| |_|
 *                |___/
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author  Blugin team
 * @link    https://github.com/Blugin
 * @license https://www.gnu.org/licenses/lgpl-3.0 LGPL-3.0 License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 */

declare(strict_types=1);

namespace blugin\chunkloader;

use function array_values;
use function count;
use function is_array;
use function is_int;
use function json_decode;
use function json_encode;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;

/**
 * Reads and writes the `chunkloads.json` file of a world.
 *
 * Current format: a JSON array of `[chunkX, chunkZ]` pairs.
 * Legacy format (ChunkLoader 3.x for API 3): a JSON array of ints, each `(chunkX << 32) | (chunkZ & 0xFFFFFFFF)`.
 * Both are accepted when reading, only the current one is written.
 */
final class ChunkListCodec{
    private function __construct(){
    }

    /**
     * @return list<array{int, int}> chunk [x, z] pairs
     * @throws \InvalidArgumentException when the content is not a valid chunk list
     */
    public static function decode(string $content) : array{
        try{
            $list = json_decode($content, true, 8, JSON_THROW_ON_ERROR);
        }catch(\JsonException $e){
            throw new \InvalidArgumentException("Invalid JSON: " . $e->getMessage(), 0, $e);
        }
        if(!is_array($list)){
            throw new \InvalidArgumentException("Must be an array");
        }

        $result = [];
        foreach(array_values($list) as $entry){
            if(is_int($entry)){
                $result[] = self::fromLegacyHash($entry);
            }elseif(is_array($entry) && count($entry) === 2 && is_int($entry[0] ?? null) && is_int($entry[1] ?? null)){
                $result[] = [$entry[0], $entry[1]];
            }else{
                throw new \InvalidArgumentException("Must be an array of [chunkX, chunkZ] pairs");
            }
        }
        return $result;
    }

    /** @param list<array{int, int}> $chunks */
    public static function encode(array $chunks) : string{
        return json_encode($chunks, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /** @return array{int, int} */
    public static function fromLegacyHash(int $hash) : array{
        return [$hash >> 32, (($hash & 0xFFFFFFFF) << 32) >> 32];
    }

    public static function toLegacyHash(int $chunkX, int $chunkZ) : int{
        return (($chunkX & 0xFFFFFFFF) << 32) | ($chunkZ & 0xFFFFFFFF);
    }
}
