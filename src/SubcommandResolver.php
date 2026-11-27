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

use function is_array;
use function is_string;
use function strtolower;

/**
 * Resolves the (configurable) name or alias typed by the user to the subcommand key.
 */
final class SubcommandResolver{
    public const REGISTER = "register";
    public const UNREGISTER = "unregister";
    public const CLEAR = "clear";
    public const LIST = "list";

    public const KEYS = [self::REGISTER, self::UNREGISTER, self::CLEAR, self::LIST];

    private const DEFAULT_ALIASES = [
        self::REGISTER => ["r", "add"],
        self::UNREGISTER => ["u", "remove"],
        self::CLEAR => ["c"],
        self::LIST => ["l"],
    ];

    /** @var array<string, string> lower-cased name or alias => subcommand key */
    private array $labels = [];

    /** @var array<string, string> subcommand key => display name */
    private array $names = [];

    /**
     * @param mixed $children the `command.children` section of the config
     */
    public function __construct(mixed $children){
        $children = is_array($children) ? $children : [];
        foreach(self::KEYS as $key){
            $entry = $children[$key] ?? [];
            $entry = is_array($entry) ? $entry : [];

            $name = $entry["name"] ?? null;
            $name = is_string($name) && $name !== "" ? $name : ucfirst($key);
            $aliases = $entry["aliases"] ?? self::DEFAULT_ALIASES[$key];
            $aliases = is_array($aliases) ? $aliases : [];

            $this->names[$key] = $name;
            foreach([$name, ...$aliases] as $label){
                if(is_string($label) && $label !== "" && !isset($this->labels[$lower = strtolower($label)])){
                    $this->labels[$lower] = $key;
                }
            }
        }
    }

    /** @return string|null the subcommand key, null if unknown */
    public function resolve(string $label) : ?string{
        return $this->labels[strtolower($label)] ?? null;
    }

    public function getName(string $key) : string{
        return $this->names[$key];
    }

    /** @return list<string> */
    public function getNames() : array{
        return array_values($this->names);
    }
}
