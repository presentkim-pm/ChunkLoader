<?php

declare(strict_types=1);

namespace blugin\chunkloader\tests;

use blugin\chunkloader\SubcommandResolver;
use PHPUnit\Framework\TestCase;

final class SubcommandResolverTest extends TestCase{
    public function testDefaults() : void{
        $resolver = new SubcommandResolver(null);
        self::assertSame(SubcommandResolver::REGISTER, $resolver->resolve("Register"));
        self::assertSame(SubcommandResolver::REGISTER, $resolver->resolve("ADD"));
        self::assertSame(SubcommandResolver::UNREGISTER, $resolver->resolve("u"));
        self::assertSame(SubcommandResolver::CLEAR, $resolver->resolve("clear"));
        self::assertSame(SubcommandResolver::LIST, $resolver->resolve("l"));
        self::assertNull($resolver->resolve("nope"));
        self::assertSame(["Register", "Unregister", "Clear", "List"], $resolver->getNames());
    }

    public function testConfigured() : void{
        $resolver = new SubcommandResolver([
            "register" => ["name" => "Claim", "aliases" => ["c"]],
            "clear" => ["name" => "Wipe", "aliases" => ["c", "w"]], //"c" is already taken by register
            "list" => "invalid",
        ]);
        self::assertSame(SubcommandResolver::REGISTER, $resolver->resolve("claim"));
        self::assertNull($resolver->resolve("add"), "the default aliases are replaced by the configured ones");
        self::assertSame(SubcommandResolver::REGISTER, $resolver->resolve("c"));
        self::assertSame(SubcommandResolver::CLEAR, $resolver->resolve("w"));
        self::assertSame(SubcommandResolver::LIST, $resolver->resolve("list"));
        self::assertSame("Wipe", $resolver->getName(SubcommandResolver::CLEAR));
    }
}
