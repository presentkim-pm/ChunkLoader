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

use kim\present\configreader\ConfigReader;
use kim\present\libmultilingual\traits\MultilingualPluginTrait;
use kim\present\utils\playsound\FeedbackPreferences;
use kim\present\utils\playsound\FirstUseHints;
use kim\present\utils\toast\ToastUtils;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\world\WorldLoadEvent;
use pocketmine\event\world\WorldUnloadEvent;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ResourcePackException;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\ChunkLoader as PMChunkLoader;
use pocketmine\world\ChunkTicker;
use pocketmine\world\World;
use function array_keys;
use function array_values;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function rename;
use function rtrim;
use const LOCK_EX;

/**
 * Keeps the chunks you registered loaded all the time.
 *
 * The plugin itself is the {@see PMChunkLoader} registered to the chunks of the world; the registered chunk list of a
 * world is saved in `<world folder>/chunkloads.json`.
 */
final class ChunkLoader extends PluginBase implements PMChunkLoader, Listener{
    use MultilingualPluginTrait;

    public const PERMISSION_MAIN = "chunkloader.cmd";
    public const SAVE_FILE_NAME = "chunkloads.json";

    private static ?self $instance = null;

    /** @var array<string, array<int, true>> world folder name => [chunk hash => true] */
    private array $loadList = [];

    private ChunkBorderViewer $borderViewer;
    private bool $feedbackSound = true;
    private bool $toast = true;
    private ChunkTicker $ticker;
    private bool $tickChunks = false;

    public static function getInstance() : ?self{
        return self::$instance;
    }

    protected function onLoad() : void{
        self::$instance = $this;
    }

    protected function onEnable() : void{
        $this->ticker = new ChunkTicker();

        //Load config file
        $this->saveDefaultConfig();
        $this->reloadConfig();
        $config = ConfigReader::fromConfig($this->getConfig());
        $this->tickChunks = $config->section("settings")->bool("tick-chunks", false);
        $this->feedbackSound = $config->bool("feedback-sound", true);
        $this->toast = $config->bool("toast", true);
        if($this->toast){
            try{
                ToastUtils::register($this);
            }catch(ResourcePackException $e){
                // The phar was built without the pack of toast-utils: the results are shown on the action bar instead
                $this->getLogger()->warning("Could not register the toast resource pack, toasts fall back to the action bar: " . $e->getMessage());
            }
        }

        //Register main command with subcommands
        $this->borderViewer = new ChunkBorderViewer($this);
        $this->getServer()->getCommandMap()->register(
            $this->getName(),
            ChunkLoaderCommand::fromConfig($this, $this->borderViewer, $config)
        );
        $config->logWarnings($this->getLogger());
        FeedbackPreferences::registerCommand($this);

        //Load chunk loader data of all world
        foreach($this->getServer()->getWorldManager()->getWorlds() as $world){
            $this->loadWorld($world);
        }

        $this->getServer()->getPluginManager()->registerEvents($this, $this);
    }

    protected function onDisable() : void{
        //Save chunk loader data of all world and release the chunks
        foreach($this->getServer()->getWorldManager()->getWorlds() as $world){
            $this->unloadWorld($world);
        }
    }

    public function onWorldLoadEvent(WorldLoadEvent $event) : void{
        $this->loadWorld($event->getWorld());
    }

    public function onPlayerQuitEvent(PlayerQuitEvent $event) : void{
        $this->borderViewer->release($event->getPlayer());
    }

    /** @priority MONITOR */
    public function onWorldUnloadEvent(WorldUnloadEvent $event) : void{
        $this->unloadWorld($event->getWorld());
    }

    public function loadWorld(World $world) : void{
        $worldName = $world->getFolderName();
        $this->loadList[$worldName] ??= [];

        $listPath = self::getListPath($world);
        if(!file_exists($listPath)){
            return;
        }

        $content = file_get_contents($listPath);
        try{
            if($content === false){
                throw new \InvalidArgumentException("Unable to read the file");
            }
            $chunks = ChunkListCodec::decode($content);
        }catch(\InvalidArgumentException $e){
            $this->getLogger()->error("Invalid " . self::SAVE_FILE_NAME . " of $worldName world ({$e->getMessage()}), it is moved to " . self::SAVE_FILE_NAME . ".broken");
            @rename($listPath, $listPath . ".broken");
            return;
        }

        foreach($chunks as [$chunkX, $chunkZ]){
            $this->registerChunk($world, $chunkX, $chunkZ, false);
        }
    }

    /** Saves the chunk list of the world and unregisters its chunks */
    public function unloadWorld(World $world) : void{
        $worldName = $world->getFolderName();
        if(!isset($this->loadList[$worldName])){
            return;
        }

        $this->saveWorld($world);
        foreach(array_keys($this->loadList[$worldName]) as $chunkHash){
            World::getXZ($chunkHash, $chunkX, $chunkZ);
            $this->release($world, $chunkX, $chunkZ);
        }
        unset($this->loadList[$worldName]);
    }

    public function saveWorld(World $world) : void{
        $chunks = [];
        foreach(array_keys($this->loadList[$world->getFolderName()] ?? []) as $chunkHash){
            World::getXZ($chunkHash, $chunkX, $chunkZ);
            $chunks[] = [$chunkX, $chunkZ];
        }

        $listPath = self::getListPath($world);
        if($chunks === [] && !file_exists($listPath)){
            return;
        }
        if(file_put_contents($listPath, ChunkListCodec::encode($chunks), LOCK_EX) === false){
            $this->getLogger()->error("Unable to save " . self::SAVE_FILE_NAME . " of {$world->getFolderName()} world");
        }
    }

    private static function getListPath(World $world) : string{
        return rtrim($world->getProvider()->getPath(), "/\\") . "/" . self::SAVE_FILE_NAME;
    }

    /**
     * @return int[]|null return chunk hash array ({@see World::chunkHash()}), if empty return null.
     */
    public function getByWorld(World $world) : ?array{
        $list = $this->loadList[$world->getFolderName()] ?? [];
        return $list === [] ? null : array_keys($list);
    }

    /**
     * @return bool true if the chunk registered successfully, false if not.
     */
    public function registerChunk(World $world, int $chunkX, int $chunkZ, bool $save = true) : bool{
        $worldName = $world->getFolderName();
        $chunkHash = World::chunkHash($chunkX, $chunkZ);
        if(isset($this->loadList[$worldName][$chunkHash])){
            return false;
        }

        $world->registerChunkLoader($this, $chunkX, $chunkZ);
        if($this->tickChunks){
            $world->registerTickingChunk($this->ticker, $chunkX, $chunkZ);
        }
        $this->loadList[$worldName][$chunkHash] = true;
        if($save){
            $this->saveWorld($world);
        }
        return true;
    }

    /**
     * @return bool true if the chunk unregistered successfully, false if not.
     */
    public function unregisterChunk(World $world, int $chunkX, int $chunkZ, bool $save = true) : bool{
        $worldName = $world->getFolderName();
        $chunkHash = World::chunkHash($chunkX, $chunkZ);
        if(!isset($this->loadList[$worldName][$chunkHash])){
            return false;
        }

        $this->release($world, $chunkX, $chunkZ);
        unset($this->loadList[$worldName][$chunkHash]);
        if($save){
            $this->saveWorld($world);
        }
        return true;
    }

    /**
     * Unregisters all chunks of the world
     *
     * @return int the number of unregistered chunks
     */
    public function clearWorld(World $world) : int{
        $count = 0;
        foreach(array_values($this->getByWorld($world) ?? []) as $chunkHash){
            World::getXZ($chunkHash, $chunkX, $chunkZ);
            if($this->unregisterChunk($world, $chunkX, $chunkZ, false)){
                ++$count;
            }
        }
        $this->saveWorld($world);
        return $count;
    }

    private function release(World $world, int $chunkX, int $chunkZ) : void{
        $world->unregisterChunkLoader($this, $chunkX, $chunkZ);
        $world->unregisterTickingChunk($this->ticker, $chunkX, $chunkZ);
    }

    /**
     * Shows the action bar hint to the player the first time only.
     *
     * @param string $id         unique id of the hint in this plugin
     * @param string $messageKey locale key of the message
     * @param int    $delay      ticks to wait, for the hint not to replace a toast that is shown on the action bar
     */
    public function showFirstUseHint(Player $player, string $id, string $messageKey, int $delay = 0) : void{
        if($delay > 0){
            $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $id, $messageKey) : void{
                if($player->isOnline()){
                    $this->showFirstUseHint($player, $id, $messageKey);
                }
            }), $delay);
            return;
        }
        try{
            if(!FirstUseHints::once($player, "chunkloader." . $id)){
                return;
            }
        }catch(\RuntimeException $e){
            $this->getLogger()->warning("Could not record the hint '$id': " . $e->getMessage());
            return;
        }
        $player->sendActionBarMessage($this->translate($messageKey, [], $player));
    }

    public function isFeedbackSound() : bool{
        return $this->feedbackSound;
    }

    /** Whether the result of a command is shown to a player as a toast (`toast` of the config) */
    public function isToastEnabled() : bool{
        return $this->toast;
    }
}
