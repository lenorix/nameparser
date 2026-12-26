<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\LanguageInterface;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

abstract class LanguageParserTestCase extends TestCase
{
    abstract protected function language(): LanguageInterface;

    /**
     * @return array<string, array{string, string, string, string, string, string}>
     */
    abstract public static function names(): array;

    #[DataProvider('names')]
    public function testName(string $input, string $title, string $first, string $middle, string $last, string $suffix): void
    {
        $name = (new Parser([$this->language()]))->parse($input);
        $this->assertSame($title, $name->getSalutation());
        $this->assertSame($first, $name->getFirstname());
        $this->assertSame($middle, $name->getMiddlename());
        $this->assertSame($last, $name->getLastname());
        $this->assertSame($suffix, $name->getSuffix());
        $this->assertFalse($name->isJoint());
    }

    public function testEnglishCredentialsAreOptIn(): void
    {
        $local = $this->language();
        $this->assertArrayNotHasKey('md', (new Parser([$local]))->getSuffixes());
        $name = (new Parser([$local, new English()]))->parse('Alex Martin MD');
        $this->assertSame('Martin', $name->getLastname());
        $this->assertSame('MD', $name->getSuffix());
    }
}
