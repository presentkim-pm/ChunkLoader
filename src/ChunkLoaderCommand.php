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

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\Plugin;
use pocketmine\plugin\PluginOwned;
use pocketmine\utils\Config;
use pocketmine\world\World;
use function array_chunk;
use function array_filter;
use function array_shift;
use function array_values;
use function count;
use function implode;
use function is_array;
use function is_string;
use function preg_match;

/**
 * `/chunkloader <Register | Unregister | Clear | List>`
 */
final class ChunkLoaderCommand extends Command implements PluginOwned{
    /** Chunk coordinate limit, far beyond what a world can hold */
    private const MAX_COORDINATE = 16777216;

    public static function fromConfig(ChunkLoader $plugin, Config $config) : self{
        $name = $config->getNested("command.name", "chunkloader");
        $aliases = $config->getNested("command.aliases", []);
        $resolver = new SubcommandResolver($config->getNested("command.children", []));
        $lang = $plugin->getLanguage();

        $command = new self(
            $plugin,
            $resolver,
            is_string($name) && $name !== "" ? $name : "chunkloader",
            $lang->translate("commands.chunkloader.description"),
            $lang->translate("commands.chunkloader.usage", [implode(" | ", $resolver->getNames())]),
            is_array($aliases) ? array_values(array_filter($aliases, is_string(...))) : []
        );
        $command->setPermission(ChunkLoader::PERMISSION_MAIN);
        return $command;
    }

    /** @param string[] $aliases */
    public function __construct(
        private readonly ChunkLoader $owner,
        private readonly SubcommandResolver $resolver,
        string $name,
        string $description,
        string $usage,
        array $aliases = []
    ){
        parent::__construct($name, $description, $usage, $aliases);
    }

    public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
        if(!$this->testPermission($sender)){
            return;
        }

        $key = isset($args[0]) ? $this->resolver->resolve(array_shift($args)) : null;
        if($key === null){
            $sender->sendMessage($this->getUsage());
            return;
        }
        if(!$sender->hasPermission(ChunkLoader::PERMISSION_MAIN . "." . $key)){
            $sender->sendMessage($this->owner->getLanguage()->translate("commands.generic.permission"));
            return;
        }

        $args = array_values($args);
        try{
            match($key){
                SubcommandResolver::REGISTER => $this->registerChunk($sender, $args),
                SubcommandResolver::UNREGISTER => $this->unregisterChunk($sender, $args),
                SubcommandResolver::CLEAR => $this->clearChunks($sender, $args),
                default => $this->listChunks($sender, $args),
            };
        }catch(CommandArgumentException $e){
            $sender->sendMessage($e->isUsage() ? $this->translate("commands.chunkloader.$key.usage") : $e->getMessage());
        }
    }

    /** @param array<int, string|int> $params */
    private function translate(string $id, array $params = []) : string{
        return $this->owner->getLanguage()->translate($id, $params);
    }

    /**
     * @param string[] $args
     * @throws CommandArgumentException
     */
    private function registerChunk(CommandSender $sender, array $args) : void{
        [$chunkX, $chunkZ, $world] = $this->parseChunkArguments($sender, $args);
        $params = [$chunkX, $chunkZ, $world->getFolderName()];
        if(!$world->isChunkGenerated($chunkX, $chunkZ)){
            $sender->sendMessage($this->translate("commands.chunkloader.register.failure.notGenerated", $params));
        }elseif(!$this->owner->registerChunk($world, $chunkX, $chunkZ)){
            $sender->sendMessage($this->translate("commands.chunkloader.register.failure.already", $params));
        }else{
            $sender->sendMessage($this->translate("commands.chunkloader.register.success", $params));
        }
    }

    /**
     * @param string[] $args
     * @throws CommandArgumentException
     */
    private function unregisterChunk(CommandSender $sender, array $args) : void{
        [$chunkX, $chunkZ, $world] = $this->parseChunkArguments($sender, $args);
        $params = [$chunkX, $chunkZ, $world->getFolderName()];
        if(!$this->owner->unregisterChunk($world, $chunkX, $chunkZ)){
            $sender->sendMessage($this->translate("commands.chunkloader.unregister.failure.notRegistered", $params));
        }else{
            $sender->sendMessage($this->translate("commands.chunkloader.unregister.success", $params));
        }
    }

    /**
     * @param string[] $args
     * @throws CommandArgumentException
     */
    private function clearChunks(CommandSender $sender, array $args) : void{
        $world = $this->parseWorld($sender, $args[0] ?? null);
        if($this->owner->getByWorld($world) === null){
            $sender->sendMessage($this->translate("commands.generic.emptyWorld", [$world->getFolderName()]));
            return;
        }

        $this->owner->clearWorld($world);
        $sender->sendMessage($this->translate("commands.chunkloader.clear.success", [$world->getFolderName()]));
    }

    /**
     * @param string[] $args
     * @throws CommandArgumentException
     */
    private function listChunks(CommandSender $sender, array $args) : void{
        $world = $this->parseWorld($sender, $args[0] ?? null);
        $chunkHashes = $this->owner->getByWorld($world);
        if($chunkHashes === null){
            $sender->sendMessage($this->translate("commands.generic.emptyWorld", [$world->getFolderName()]));
            return;
        }

        $pages = array_chunk($chunkHashes, max(1, $sender->getScreenLineHeight()));
        $page = $this->parseInt($args[1] ?? "1", 1, count($pages));

        $sender->sendMessage($this->translate("commands.chunkloader.list.head", [$world->getFolderName(), $page, count($pages)]));
        foreach($pages[$page - 1] as $chunkHash){
            World::getXZ($chunkHash, $chunkX, $chunkZ);
            $sender->sendMessage($this->translate("commands.chunkloader.list.item", [$chunkX, $chunkZ]));
        }
    }

    /**
     * Reads `[chunkX] [chunkZ] [WorldName]`, the omitted ones are taken from the player.
     *
     * @param string[] $args
     * @return array{int, int, World}
     * @throws CommandArgumentException
     */
    private function parseChunkArguments(CommandSender $sender, array $args) : array{
        $position = $sender instanceof Player ? $sender->getPosition() : null;
        if($position === null && (!isset($args[0]) || !isset($args[1]))){
            throw CommandArgumentException::usage();
        }

        $chunkX = isset($args[0]) ? $this->parseInt($args[0], -self::MAX_COORDINATE, self::MAX_COORDINATE) : $position->getFloorX() >> 4;
        $chunkZ = isset($args[1]) ? $this->parseInt($args[1], -self::MAX_COORDINATE, self::MAX_COORDINATE) : $position->getFloorZ() >> 4;
        return [$chunkX, $chunkZ, $this->parseWorld($sender, $args[2] ?? null)];
    }

    /** @throws CommandArgumentException */
    private function parseWorld(CommandSender $sender, ?string $argument) : World{
        if($argument !== null){
            return $this->owner->getServer()->getWorldManager()->getWorldByName($argument)
                ?? throw new CommandArgumentException($this->translate("commands.generic.invalidWorld", [$argument]));
        }
        return $sender instanceof Player ? $sender->getWorld() : throw CommandArgumentException::usage();
    }

    /** @throws CommandArgumentException if the argument is not an integer in the range */
    private function parseInt(string $argument, int $min, int $max) : int{
        if(preg_match('/^[+-]?\d{1,15}$/', $argument) !== 1){
            throw new CommandArgumentException($this->translate("commands.generic.invalidNumber", [$argument]));
        }
        $value = (int) $argument;
        if($value > $max){
            throw new CommandArgumentException($this->translate("commands.generic.num.tooBig", [$value, $max]));
        }
        if($value < $min){
            throw new CommandArgumentException($this->translate("commands.generic.num.tooSmall", [$value, $min]));
        }
        return $value;
    }

    public function getOwningPlugin() : Plugin{
        return $this->owner;
    }
}
