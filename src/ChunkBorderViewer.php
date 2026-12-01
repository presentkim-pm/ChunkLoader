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

use kim\present\utils\selectionvisualize\Selection;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\World;
use WeakMap;

/**
 * Shows the border of a chunk to a player for a few seconds, using a client side structure block.
 *
 * The box is {@see self::HEIGHT} blocks tall around the player's height, because the client does not draw very large
 * structure boxes.
 */
final class ChunkBorderViewer{
    /** How long the border is shown, in ticks */
    public const DURATION = 100;
    private const BELOW = 8;
    private const HEIGHT = 32;

    /** @var WeakMap<Player, array{Selection, int}> the shown selection and the id of its show call */
    private WeakMap $shown;

    private int $showCount = 0;

    public function __construct(private readonly ChunkLoader $plugin){
        $this->shown = new WeakMap();
    }

    /** Shows the chunk border, it is removed after {@see self::DURATION} ticks or when another one is shown */
    public function show(Player $player, World $world, int $chunkX, int $chunkZ) : void{
        if($player->getWorld() !== $world){
            return;
        }

        $this->hide($player);
        $minY = max($world->getMinY(), $player->getPosition()->getFloorY() - self::BELOW);
        $maxY = min($world->getMaxY() - 1, $minY + self::HEIGHT - 1);
        $selection = new Selection(
            new Vector3($chunkX << 4, $minY, $chunkZ << 4),
            new Vector3(($chunkX << 4) + 15, $maxY, ($chunkZ << 4) + 15)
        );
        $selection->sendTo($player);

        $id = ++$this->showCount;
        $this->shown[$player] = [$selection, $id];
        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $id) : void{
            if(($this->shown[$player][1] ?? null) === $id){
                $this->hide($player);
            }
        }), self::DURATION);
    }

    /** Removes the border shown to the player, if any */
    public function hide(Player $player) : void{
        if(!isset($this->shown[$player])){
            return;
        }
        $this->shown[$player][0]->restoreFrom($player);
        unset($this->shown[$player]);
    }

    /** Forgets the player without sending packets, when the player left */
    public function release(Player $player) : void{
        unset($this->shown[$player]);
        Selection::releaseAll($player);
    }
}
