<?php

declare(strict_types=1);

namespace blugin\chunkloader\tests;

use PHPUnit\Framework\TestCase;

final class LocaleFilesTest extends TestCase{
    /** @return array<string, string> */
    private static function load(string $locale) : array{
        $parsed = parse_ini_file(dirname(__DIR__) . "/resources/locale/$locale.ini", false, INI_SCANNER_RAW);
        self::assertIsArray($parsed);
        return array_map(strval(...), $parsed);
    }

    public function testKoreanHasEveryKeyOfEnglish() : void{
        $eng = self::load("eng");
        $kor = self::load("kor");
        self::assertSame([], array_values(array_diff(array_keys($eng), array_keys($kor))), "missing in kor.ini");
        self::assertSame([], array_values(array_diff(array_keys($kor), array_keys($eng))), "unknown in kor.ini");
    }

    public function testParametersMatchBetweenLanguages() : void{
        $kor = self::load("kor");
        foreach(self::load("eng") as $key => $message){
            $placeholders = static function(string $message) : array{
                preg_match_all('/\{%(\w+)(?::[^{}]*)?\}/u', $message, $matches);
                $names = array_unique($matches[1]);
                sort($names);
                return $names;
            };
            self::assertSame($placeholders($message), $placeholders($kor[$key]), $key);
        }
    }
}
