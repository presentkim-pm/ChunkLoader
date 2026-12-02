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
use kim\present\lib\command\constraint\InGameConstraint;
use kim\present\lib\command\overload\NamedOverload;
use kim\present\lib\command\overload\Overload;
use kim\present\lib\command\parameter\additions\ConstParameter;
use kim\present\lib\command\parameter\additions\WorldParameter;
use kim\present\lib\command\parameter\defaults\IntegerParameter;
use kim\present\lib\command\translator\ClosureMessageTranslator;
use kim\present\utils\closureform\BaseConfirmForm;
use kim\present\utils\closureform\BaseSelectForm;
use kim\present\utils\playsound\FeedbackSounds;
use kim\present\utils\toast\Toast;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\world\Position;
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
    public const SHOW = "show";
    public const HELP = "help";

    /** Chunk coordinate limit, far beyond what a world can hold */
    private const MAX_COORDINATE = 16777216;

    private const CONFIRM = "confirm";

    private const ICON_REGISTER = "textures/items/ender_eye";
    private const ICON_UNREGISTER = "textures/items/ender_pearl";
    private const ICON_CLEAR = "textures/items/bucket_empty";

    /** Permission to teleport to a chunk from the form of `list` */
    public const PERMISSION_TELEPORT = "chunkloader.cmd.list.teleport";

    /** The largest radius of `show`, in chunks, as every chunk is drawn with a few dozen blocks */
    private const MAX_SHOW_RADIUS = 2;

    /** Number of chunk buttons on a page of the list form */
    private const LIST_PAGE_SIZE = 20;

    /** Translation key of the name that the usage shows for a world */
    private const WORLD_DISPLAY_NAME = "commands.chunkloader.parameter.world";

    private const DEFAULT_ALIASES = [
        self::REGISTER => ["r", "add"],
        self::UNREGISTER => ["u", "remove"],
        self::CLEAR => ["c"],
        self::LIST => ["l"],
        self::SHOW => ["s"],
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
        $command->addOverload(
            (new NamedOverload($command, self::SHOW))
                ->addConstraint(new InGameConstraint())
                ->addParameter((new IntegerParameter("radius", true))->setMin(0)->setMax(self::MAX_SHOW_RADIUS)->setDefault(1))
                ->setHandler($self->show(...))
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

        $this->sendSuccess($sender, $key, $params, $register ? self::ICON_REGISTER : self::ICON_UNREGISTER);
        $this->playFeedback($sender, true);
        if($sender instanceof Player){
            $this->borderViewer->show($sender, $world, [[$chunkX, $chunkZ]], $register);
            $this->plugin->showFirstUseHint($sender, "border", "commands.chunkloader.hint.border", $this->hintDelay());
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
        $this->sendSuccess($sender, "clear", [$count, $world->getFolderName()], self::ICON_CLEAR);
        if($sender instanceof Player && $this->plugin->isFeedbackSound()){
            FeedbackSounds::dispose()->send($sender);
        }
    }

    private function sendEmptyWorld(CommandSender $sender, World $world) : void{
        $sender->sendMessage($this->translate($sender, "commands.chunkloader.emptyWorld", [$world->getFolderName()]));
        $this->playFeedback($sender, false);
    }

    /** Opens the list of the registered chunks, the nearest first, as a form with a page of buttons */
    private function openListForm(Player $player, World $world, int $page) : void{
        $chunkHashes = $this->plugin->getByWorld($world);
        if($chunkHashes === null){
            $this->sendEmptyWorld($player, $world);
            return;
        }

        $chunks = [];
        foreach($chunkHashes as $chunkHash){
            World::getXZ($chunkHash, $chunkX, $chunkZ);
            $chunks[] = [$chunkX, $chunkZ];
        }
        $playerChunkX = $player->getPosition()->getFloorX() >> 4;
        $playerChunkZ = $player->getPosition()->getFloorZ() >> 4;
        $distance = static fn(array $chunk) : int => ($chunk[0] - $playerChunkX) ** 2 + ($chunk[1] - $playerChunkZ) ** 2;
        usort($chunks, static fn(array $a, array $b) : int => $distance($a) <=> $distance($b) ?: $a <=> $b);

        $pages = array_chunk($chunks, self::LIST_PAGE_SIZE);
        $page = max(1, min($page, count($pages)));

        $buttons = [];
        foreach($pages[$page - 1] as [$chunkX, $chunkZ]){
            $buttons[$this->translate($player, "commands.chunkloader.list.form.item", [$chunkX, $chunkZ])] =
                function(Player $player) use ($world, $chunkX, $chunkZ, $page) : void{
                    $this->openChunkForm($player, $world, $chunkX, $chunkZ, $page);
                };
        }
        if($page > 1){
            $buttons[$this->translate($player, "commands.chunkloader.list.form.previous")] =
                fn(Player $player) => $this->openListForm($player, $world, $page - 1);
        }
        if($page < count($pages)){
            $buttons[$this->translate($player, "commands.chunkloader.list.form.next")] =
                fn(Player $player) => $this->openListForm($player, $world, $page + 1);
        }

        $this->plugin->showFirstUseHint($player, "list", "commands.chunkloader.hint.list");
        $player->sendForm(new BaseSelectForm(
            $this->translate($player, "commands.chunkloader.list.form.title"),
            $this->translate($player, "commands.chunkloader.list.form.content", [
                $world->getFolderName(),
                count($chunks),
                $page,
                count($pages)
            ]),
            $buttons
        ));
        if($this->plugin->isFeedbackSound()){
            FeedbackSounds::open()->send($player);
        }
    }

    /** Opens the menu of one registered chunk: teleport, unregister (after a confirmation) and cancel */
    private function openChunkForm(Player $player, World $world, int $chunkX, int $chunkZ, int $page) : void{
        $params = [$chunkX, $chunkZ, $world->getFolderName()];
        $buttons = [];
        if($player->hasPermission(self::PERMISSION_TELEPORT)){
            $buttons[$this->translate($player, "commands.chunkloader.list.chunk.teleport")] =
                function(Player $player) use ($world, $chunkX, $chunkZ) : void{
                    $this->teleportToChunk($player, $world, $chunkX, $chunkZ);
                };
        }
        if($player->hasPermission(ChunkLoader::PERMISSION_MAIN . "." . self::UNREGISTER)){
            $buttons[$this->translate($player, "commands.chunkloader.list.chunk.unregister")] =
                function(Player $player) use ($world, $chunkX, $chunkZ) : void{
                    $this->openUnregisterForm($player, $world, $chunkX, $chunkZ);
                };
        }
        $buttons[$this->translate($player, "commands.chunkloader.list.chunk.cancel")] = static function(Player $player) : void{};

        $player->sendForm(new BaseSelectForm(
            $this->translate($player, "commands.chunkloader.list.chunk.title", $params),
            $this->translate($player, "commands.chunkloader.list.chunk.content", $params),
            $buttons
        ));
        if($this->plugin->isFeedbackSound()){
            FeedbackSounds::open()->send($player);
        }
    }

    private function openUnregisterForm(Player $player, World $world, int $chunkX, int $chunkZ) : void{
        $params = [$chunkX, $chunkZ, $world->getFolderName()];
        $player->sendForm(BaseConfirmForm::create(
            $this->translate($player, "commands.chunkloader.list.unregister.form.title"),
            $this->translate($player, "commands.chunkloader.list.unregister.form.content", $params),
            $this->translate($player, "commands.chunkloader.list.unregister.form.yes"),
            $this->translate($player, "commands.chunkloader.list.unregister.form.no"),
            onConfirm: function(Player $player) use ($world, $chunkX, $chunkZ, $params) : void{
                //The world may have been unloaded while the form was open
                if(!$world->isLoaded() || !$this->plugin->unregisterChunk($world, $chunkX, $chunkZ)){
                    $player->sendMessage($this->translate($player, "commands.chunkloader.unregister.failure.notRegistered", $params));
                    $this->playFeedback($player, false);
                    return;
                }

                $this->sendSuccess($player, self::UNREGISTER, $params, self::ICON_UNREGISTER);
                if($this->plugin->isFeedbackSound()){
                    FeedbackSounds::dispose()->send($player);
                }
                $this->borderViewer->show($player, $world, [[$chunkX, $chunkZ]], false);
            },
            dangerous: true
        ));
        if($this->plugin->isFeedbackSound()){
            FeedbackSounds::warn()->send($player);
        }
    }

    /** Teleports the player to a spot to stand on near the center of the chunk, the nearest one to the player's height */
    private function teleportToChunk(Player $player, World $world, int $chunkX, int $chunkZ) : void{
        $x = ($chunkX << 4) + 8;
        $z = ($chunkZ << 4) + 8;
        $params = [$chunkX, $chunkZ, $world->getFolderName()];

        $y = $world->isLoaded() && $world->isChunkLoaded($chunkX, $chunkZ)
            ? $this->findStandingY($world, $x, $z, $player->getWorld() === $world ? $player->getPosition()->getFloorY() : $world->getSafeSpawn()->getFloorY())
            : null;
        if($y === null){
            $player->sendMessage($this->translate($player, "commands.chunkloader.list.teleport.failure", $params));
            $this->playFeedback($player, false);
            return;
        }

        $player->teleport(new Position($x + 0.5, $y, $z + 0.5, $world));
        $player->sendMessage($this->translate($player, "commands.chunkloader.list.teleport.success", $params));
        $this->playFeedback($player, true);
    }

    /** The y of the free spot with a solid block under it that is nearest to $startY, null if the column has none */
    private function findStandingY(World $world, int $x, int $z, int $startY) : ?int{
        $minY = $world->getMinY() + 1;
        $maxY = $world->getMaxY() - 2;
        $startY = max($minY, min($maxY, $startY));
        for($offset = 0; $offset <= $maxY - $minY; ++$offset){
            foreach($offset === 0 ? [$startY] : [$startY - $offset, $startY + $offset] as $y){
                if($y < $minY || $y > $maxY){
                    continue;
                }
                if($world->getBlockAt($x, $y - 1, $z)->isSolid()
                    && !$world->getBlockAt($x, $y, $z)->isSolid()
                    && !$world->getBlockAt($x, $y + 1, $z)->isSolid()
                ){
                    return $y;
                }
            }
        }
        return null;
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

        if($sender instanceof Player){
            $this->openListForm($sender, $world, $page);
            return true;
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

    /**
     * `show [radius]`, shows the borders of the registered chunks around the player
     *
     * @param array<int|string, mixed> $args
     */
    private function show(CommandSender $sender, array $args) : bool{
        $radius = $args["radius"] ?? 1;
        if(!$sender instanceof Player || !is_int($radius)){
            return false;
        }

        $world = $sender->getWorld();
        $centerX = $sender->getPosition()->getFloorX() >> 4;
        $centerZ = $sender->getPosition()->getFloorZ() >> 4;
        $chunks = [];
        foreach($this->plugin->getByWorld($world) ?? [] as $chunkHash){
            World::getXZ($chunkHash, $chunkX, $chunkZ);
            if(abs($chunkX - $centerX) <= $radius && abs($chunkZ - $centerZ) <= $radius){
                $chunks[] = [$chunkX, $chunkZ];
            }
        }

        if($chunks === []){
            $sender->sendMessage($this->translate($sender, "commands.chunkloader.show.none", [$radius, $world->getFolderName()]));
            $this->playFeedback($sender, false);
            return true;
        }

        $this->borderViewer->show($sender, $world, $chunks, true);
        $sender->sendMessage($this->translate($sender, "commands.chunkloader.show.success", [count($chunks), $radius]));
        $this->playFeedback($sender, true);
        return true;
    }

    /**
     * Tells the success of register, unregister or clear: as a toast (the title of it and the message of the chat) to a
     * player when `toast` is on in the config, as the chat message otherwise and to the console
     *
     * @param array<int|string, string|int> $params
     */
    private function sendSuccess(CommandSender $sender, string $key, array $params, string $icon) : void{
        $message = $this->translate($sender, "commands.chunkloader.$key.success", $params);
        if($sender instanceof Player && $this->plugin->isToastEnabled()){
            Toast::send($sender, $this->translate($sender, "commands.chunkloader.toast.$key"), $message, $icon);
            return;
        }
        $sender->sendMessage($message);
    }

    /** Ticks for the first-use hint to wait when a toast is shown on the action bar, as the hint would replace it */
    private function hintDelay() : int{
        return $this->plugin->isToastEnabled() && !Toast::isToastEnabled() ? 70 : 0;
    }

    /** Plays the sound of the result to the player, if `feedback-sound` is on */
    private function playFeedback(CommandSender $sender, bool $success) : void{
        if($sender instanceof Player && $this->plugin->isFeedbackSound()){
            ($success ? FeedbackSounds::confirm() : FeedbackSounds::error())->send($sender);
        }
    }
}
