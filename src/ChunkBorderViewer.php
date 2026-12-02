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

use kim\present\utils\selectionvisualize\BlockPreview;
use kim\present\utils\selectionvisualize\PreviewEntry;
use pocketmine\block\utils\DyeColor;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\Position;
use pocketmine\world\World;
use WeakMap;

/**
 * Shows the borders of chunks to a player for a few seconds with colored glass: green for registered chunks and red
 * for unregistered ones.
 *
 * The glass is sent on the liquid layer of the blocks around the player's height, and the real block is sent on the
 * normal layer, so no block disappears from the client. A chunk border is drawn along its edge and as a pillar at its
 * four corners.
 */
final class ChunkBorderViewer{
    /** How long the border is shown, in ticks */
    public const DURATION = 100;
    /** How far from the player's height a free block is searched for the edge of the chunk */
    private const SEARCH = 6;
    private const PILLAR_BELOW = 3;
    private const PILLAR_ABOVE = 12;

    private readonly BlockPreview $preview;

    /** @var WeakMap<Player, int> the id of the last show call of the player */
    private WeakMap $shown;

    private int $showCount = 0;

    public function __construct(private readonly ChunkLoader $plugin){
        $this->preview = new BlockPreview($plugin);
        $this->shown = new WeakMap();
    }

    /**
     * Shows the borders of the chunks, they are removed after {@see self::DURATION} ticks or when others are shown.
     *
     * @param array<int, array{int, int}> $chunks     chunk coordinates [chunkX, chunkZ]
     * @param bool                        $registered true to draw them in green (registered), false in red (unregistered)
     */
    public function show(Player $player, World $world, array $chunks, bool $registered) : void{
        if($player->getWorld() !== $world){
            return;
        }

        $glass = VanillaBlocks::STAINED_GLASS()->setColor($registered ? DyeColor::LIME() : DyeColor::RED());
        $playerY = $player->getPosition()->getFloorY();

        /** @var array<int, PreviewEntry> $entries block hash => entry, so a block is previewed once */
        $entries = [];
        $add = static function(int $x, int $y, int $z) use ($world, $glass, &$entries) : void{
            $hash = World::blockHash($x, $y, $z);
            if(!isset($entries[$hash])){
                $entries[$hash] = new PreviewEntry(new Position($x, $y, $z, $world), $world->getBlockAt($x, $y, $z), $glass);
            }
        };
        foreach($chunks as [$chunkX, $chunkZ]){
            //An unloaded chunk would have to be loaded to read its blocks
            if(!$world->isChunkLoaded($chunkX, $chunkZ)){
                continue;
            }

            foreach(self::getEdgeColumns($chunkX, $chunkZ) as [$x, $z]){
                $y = $this->findY($world, $x, $z, $playerY);
                if($y !== null){
                    $add($x, $y, $z);
                }
            }
            foreach(self::getCornerColumns($chunkX, $chunkZ) as [$x, $z]){
                $minY = max($world->getMinY(), $playerY - self::PILLAR_BELOW);
                $maxY = min($world->getMaxY() - 1, $playerY + self::PILLAR_ABOVE);
                for($y = $minY; $y <= $maxY; ++$y){
                    if(!$world->getBlockAt($x, $y, $z)->isSolid()){
                        $add($x, $y, $z);
                    }
                }
            }
        }

        $this->preview->show($player, ...array_values($entries));

        $id = ++$this->showCount;
        $this->shown[$player] = $id;
        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $id) : void{
            if(($this->shown[$player] ?? null) === $id){
                $this->hide($player);
            }
        }), self::DURATION);
    }

    /** Removes the border shown to the player, if any */
    public function hide(Player $player) : void{
        unset($this->shown[$player]);
        $this->preview->clear($player);
    }

    /** Forgets the player when the player left */
    public function release(Player $player) : void{
        unset($this->shown[$player]);
    }

    /** The y of the free block nearest to the player's height in the column, null if there is none close enough */
    private function findY(World $world, int $x, int $z, int $playerY) : ?int{
        for($offset = 0; $offset <= self::SEARCH; ++$offset){
            foreach($offset === 0 ? [0] : [$offset, -$offset] as $delta){
                $y = $playerY + $delta;
                if($y >= $world->getMinY() && $y < $world->getMaxY() && !$world->getBlockAt($x, $y, $z)->isSolid()){
                    return $y;
                }
            }
        }
        return null;
    }

    /**
     * The 60 block columns along the edge of the chunk.
     *
     * @return array<int, array{int, int}> [x, z]
     */
    public static function getEdgeColumns(int $chunkX, int $chunkZ) : array{
        $minX = $chunkX << 4;
        $minZ = $chunkZ << 4;
        $columns = [];
        for($i = 0; $i < 16; ++$i){
            $columns[] = [$minX + $i, $minZ];
            $columns[] = [$minX + $i, $minZ + 15];
            if($i > 0 && $i < 15){
                $columns[] = [$minX, $minZ + $i];
                $columns[] = [$minX + 15, $minZ + $i];
            }
        }
        return $columns;
    }

    /**
     * The 4 block columns at the corners of the chunk.
     *
     * @return array<int, array{int, int}> [x, z]
     */
    public static function getCornerColumns(int $chunkX, int $chunkZ) : array{
        $minX = $chunkX << 4;
        $minZ = $chunkZ << 4;
        return [[$minX, $minZ], [$minX + 15, $minZ], [$minX, $minZ + 15], [$minX + 15, $minZ + 15]];
    }
}
