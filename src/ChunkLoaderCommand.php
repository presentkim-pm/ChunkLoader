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
use kim\present\lib\command\BaseCommand;
use kim\present\lib\command\config\CommandConfigData;
use kim\present\lib\command\overload\NamedOverload;
use kim\present\lib\command\overload\Overload;
use kim\present\lib\command\parameter\additions\ConstParameter;
use kim\present\lib\command\parameter\additions\WorldParameter;
use kim\present\lib\command\parameter\defaults\IntegerParameter;
use kim\present\lib\command\translator\ClosureMessageTranslator;
use kim\present\utils\closureform\BaseConfirmForm;
use kim\present\utils\playsound\FeedbackSounds;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\world\World;

/**
 * `/chunkloader <Register | Unregister | Clear | List>`, built with libcommand so that the clients autocomplete it.
 *
 * The names and aliases of the command and of its subcommands are read from the `command` section of `config.yml`.
 */
final class ChunkLoaderCommand{
    public const REGISTER = "register";
    public const UNREGISTER = "unregister";
    public const CLEAR = "clear";
    public const LIST = "list";
    public const HELP = "help";

    /** Chunk coordinate limit, far beyond what a world can hold */
    private const MAX_COORDINATE = 16777216;

    private const CONFIRM = "confirm";

    /** Translation key of the name that the usage shows for a world */
    private const WORLD_DISPLAY_NAME = "commands.chunkloader.parameter.world";

    private const DEFAULT_ALIASES = [
        self::REGISTER => ["r", "add"],
        self::UNREGISTER => ["u", "remove"],
        self::CLEAR => ["c"],
        self::LIST => ["l"],
        self::HELP => ["h"]
    ];

    private function __construct(
        private readonly ChunkLoader $plugin,
        private readonly ChunkBorderViewer $borderViewer
    ){}

    public static function fromConfig(ChunkLoader $plugin, ChunkBorderViewer $borderViewer, ConfigReader $config) : BaseCommand{
        $self = new self($plugin, $borderViewer);
        $command = new BaseCommand(
            "chunkloader",
            $plugin,
            self::parseConfigData($config),
            new ClosureMessageTranslator($self->translateMessage(...))
        );

        $command->addOverload($self->createChunkOverload($command, self::REGISTER, true));
        $command->addOverload($self->createChunkOverload($command, self::UNREGISTER, false));
        $command->addOverload(
            (new NamedOverload($command, self::CLEAR))
                ->addParameter((new WorldParameter("world", true))->setExact(false)->setDisplayName(self::WORLD_DISPLAY_NAME))
                ->addParameter((new ConstParameter(self::CONFIRM))->setOptional(true))
                ->setHandler($self->clear(...))
        );
        $command->addOverload(
            (new NamedOverload($command, self::LIST))
                ->addParameter((new WorldParameter("world", true))->setExact(false)->setDisplayName(self::WORLD_DISPLAY_NAME))
                ->addParameter((new IntegerParameter("page", true))->setMin(1)->setDefault(1))
                ->setHandler($self->list(...))
        );
        $command->enableHelp();
        return $command;
    }

    /** Reads the `command` section of the config, the missing or invalid values use the defaults */
    private static function parseConfigData(ConfigReader $config) : CommandConfigData{
        $command = $config->section("command");
        $children = $command->section("children");

        $childrenData = [];
        foreach(self::DEFAULT_ALIASES as $key => $defaultAliases){
            $entry = $children->section($key);
            $childrenData[$key] = [
                "name" => $entry->string("name", ucfirst($key)),
                "aliases" => $entry->stringList("aliases", $defaultAliases),
                "permission" => "op"
            ];
        }

        return new CommandConfigData("chunkloader", [
            "name" => $command->string("name", "chunkloader"),
            "aliases" => $command->stringList("aliases", ["cl", "chunkload"]),
            "permission" => "op",
            "children" => $childrenData
        ]);
    }

    /** @param array<int|string, string|int|float> $params */
    private function translateMessage(string $id, array $params, ?CommandSender $sender) : ?string{
        $translator = $this->plugin->getTranslator();
        return $translator->getFallbackLanguage()->get($id) === null
            ? null
            : $translator->translate($id, $params, $sender);
    }

    /** @param array<int, string|int|float> $params */
    private function translate(CommandSender $sender, string $id, array $params = []) : string{
        return $this->plugin->translate($id, $params, $sender);
    }

    /** `register|unregister [x] [z] [world]`, the omitted ones are taken from the player */
    private function createChunkOverload(BaseCommand $command, string $key, bool $register) : NamedOverload{
        return (new NamedOverload($command, $key))
            ->addParameter($this->createCoordinate("x"))
            ->addParameter($this->createCoordinate("z"))
            ->addParameter((new WorldParameter("world", true))->setExact(false)->setDisplayName(self::WORLD_DISPLAY_NAME))
            ->setHandler(fn(CommandSender $sender, array $args, Overload $overload) : bool => $this->changeChunk($sender, $args, $overload, $register));
    }

    private function createCoordinate(string $name) : IntegerParameter{
        return (new IntegerParameter($name, true))->setMin(-self::MAX_COORDINATE)->setMax(self::MAX_COORDINATE);
    }

    /** @param array<int|string, mixed> $args */
    private function changeChunk(CommandSender $sender, array $args, Overload $overload, bool $register) : bool{
        $key = $register ? self::REGISTER : self::UNREGISTER;
        $chunkX = $args["x"];
        $chunkZ = $args["z"];
        $world = $args["world"];
        if($sender instanceof Player){
            $chunkX ??= $sender->getPosition()->getFloorX() >> 4;
            $chunkZ ??= $sender->getPosition()->getFloorZ() >> 4;
            $world ??= $sender->getWorld();
        }elseif($chunkX === null || $chunkZ === null || $world === null){
            $sender->sendMessage($this->translate($sender, "commands.chunkloader.needArguments", [$overload->getBaseCommand()->getName(), $overload->getName()]));
            return true;
        }
        if(!$world instanceof World || !is_int($chunkX) || !is_int($chunkZ)){
            return false;
        }

        $params = [$chunkX, $chunkZ, $world->getFolderName()];
        $failure = null;
        if($register){
            if(!$world->isChunkGenerated($chunkX, $chunkZ)){
                $failure = "notGenerated";
            }elseif(!$this->plugin->registerChunk($world, $chunkX, $chunkZ)){
                $failure = "already";
            }
        }elseif(!$this->plugin->unregisterChunk($world, $chunkX, $chunkZ)){
            $failure = "notRegistered";
        }

        if($failure !== null){
            $sender->sendMessage($this->translate($sender, "commands.chunkloader.$key.failure.$failure", $params));
            $this->playFeedback($sender, false);
            return true;
        }

        $sender->sendMessage($this->translate($sender, "commands.chunkloader.$key.success", $params));
        $this->playFeedback($sender, true);
        if($sender instanceof Player){
            $this->borderViewer->show($sender, $world, [[$chunkX, $chunkZ]], $register);
        }
        return true;
    }

    /** @param array<int|string, mixed> $args */
    private function clear(CommandSender $sender, array $args, Overload $overload) : bool{
        $world = $args["world"] ?? ($sender instanceof Player ? $sender->getWorld() : null);
        if($world === null){
            $sender->sendMessage($this->translate($sender, "commands.chunkloader.needWorld", [$overload->getBaseCommand()->getName(), $overload->getName()]));
            return true;
        }
        if(!$world instanceof World){
            return false;
        }

        $count = count($this->plugin->getByWorld($world) ?? []);
        if($count === 0){
            $this->sendEmptyWorld($sender, $world);
            return true;
        }

        if(isset($args[self::CONFIRM])){
            $this->clearWorld($sender, $world);
        }elseif($sender instanceof Player){
            $this->openClearForm($sender, $world, $count);
        }else{
            $sender->sendMessage($this->translate($sender, "commands.chunkloader.clear.console", [
                $count,
                $world->getFolderName(),
                $overload->getBaseCommand()->getName()
            ]));
        }
        return true;
    }

    private function openClearForm(Player $player, World $world, int $count) : void{
        $params = [$count, $world->getFolderName()];
        $player->sendForm(BaseConfirmForm::create(
            $this->translate($player, "commands.chunkloader.clear.form.title"),
            $this->translate($player, "commands.chunkloader.clear.form.content", $params),
            $this->translate($player, "commands.chunkloader.clear.form.yes"),
            $this->translate($player, "commands.chunkloader.clear.form.no"),
            onConfirm: function(Player $player) use ($world) : void{
                //The world may have been unloaded or changed while the form was open
                if($world->isLoaded()){
                    $this->clearWorld($player, $world);
                }
            },
            dangerous: true
        ));
        if($this->plugin->isFeedbackSound()){
            FeedbackSounds::warn()->send($player);
        }
    }

    private function clearWorld(CommandSender $sender, World $world) : void{
        $count = $this->plugin->clearWorld($world);
        if($count === 0){
            $this->sendEmptyWorld($sender, $world);
            return;
        }
        $sender->sendMessage($this->translate($sender, "commands.chunkloader.clear.success", [$count, $world->getFolderName()]));
        if($sender instanceof Player && $this->plugin->isFeedbackSound()){
            FeedbackSounds::dispose()->send($sender);
        }
    }

    private function sendEmptyWorld(CommandSender $sender, World $world) : void{
        $sender->sendMessage($this->translate($sender, "commands.chunkloader.emptyWorld", [$world->getFolderName()]));
        $this->playFeedback($sender, false);
    }

    /** @param array<int|string, mixed> $args */
    private function list(CommandSender $sender, array $args, Overload $overload) : bool{
        $world = $args["world"] ?? ($sender instanceof Player ? $sender->getWorld() : null);
        if($world === null){
            $sender->sendMessage($this->translate($sender, "commands.chunkloader.needWorld", [$overload->getBaseCommand()->getName(), $overload->getName()]));
            return true;
        }
        $page = $args["page"] ?? 1;
        if(!$world instanceof World || !is_int($page)){
            return false;
        }

        $chunkHashes = $this->plugin->getByWorld($world);
        if($chunkHashes === null){
            $sender->sendMessage($this->translate($sender, "commands.chunkloader.emptyWorld", [$world->getFolderName()]));
            return true;
        }

        $pages = array_chunk($chunkHashes, max(1, $sender->getScreenLineHeight()));
        if($page > count($pages)){
            $overload->getBaseCommand()->sendMessage($sender, "commands.generic.num.tooBig", [$page, count($pages)]);
            return true;
        }

        $sender->sendMessage($this->translate($sender, "commands.chunkloader.list.head", [$world->getFolderName(), $page, count($pages)]));
        foreach($pages[$page - 1] as $chunkHash){
            World::getXZ($chunkHash, $chunkX, $chunkZ);
            $sender->sendMessage($this->translate($sender, "commands.chunkloader.list.item", [$chunkX, $chunkZ]));
        }
        return true;
    }

    /** Plays the sound of the result to the player, if `feedback-sound` is on */
    private function playFeedback(CommandSender $sender, bool $success) : void{
        if($sender instanceof Player && $this->plugin->isFeedbackSound()){
            ($success ? FeedbackSounds::confirm() : FeedbackSounds::error())->send($sender);
        }
    }
}
