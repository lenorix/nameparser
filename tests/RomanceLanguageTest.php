<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\French;
use Iliaal\NameParser\Language\Italian;
use Iliaal\NameParser\Language\Portuguese;
use Iliaal\NameParser\Language\Spanish;
use Iliaal\NameParser\LanguageInterface;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RomanceLanguageTest extends TestCase
{
    /**
     * @return iterable<string, array{LanguageInterface, string, string, string, string, string}>
     */
    public static function languages(): iterable
    {
        yield 'Spanish' => [new Spanish(), 'Dra.', 'Ana', 'de la Cruz', 'Hijo', 'Sr. y Sra.'];
        yield 'French' => [new French(), 'Mme', 'Anne', 'du Pont', 'Fils', 'M. et Mme'];
        yield 'Italian' => [new Italian(), 'Dott.ssa', 'Anna', 'De Luca', 'Jr.', 'Sig. e Sig.ra'];
        yield 'Portuguese' => [new Portuguese(), 'Eng.', 'João', 'da Silva', 'Filho', 'Sr. e Sra.'];
    }

    #[DataProvider('languages')]
    public function testLanguage(
        LanguageInterface $language,
        string $title,
        string $first,
        string $last,
        string $suffix,
        string $joint,
    ): void {
        $parser = new Parser([$language]);
        $name = $parser->parse("$title $first $last $suffix");
        $this->assertSame($title, $name->getSalutation());
        $this->assertSame($first, $name->getFirstname());
        $this->assertSame($last, $name->getLastname());
        $this->assertSame($suffix, $name->getSuffix());

        $couple = $parser->parse("$joint $last");
        $this->assertTrue($couple->isJoint());
        $this->assertSame($joint, $couple->getSalutation());
        $this->assertSame($last, $couple->getLastname());
    }

    public function testFirstLanguageDeterminesParticleCase(): void
    {
        $italian = new Parser([new Italian(), new Spanish()]);
        $spanish = new Parser([new Spanish(), new Italian()]);
        $this->assertSame('De Luca', $italian->parse('Ana de Luca')->getLastname());
        $this->assertSame('de Luca', $spanish->parse('Ana De Luca')->getLastname());
    }
}
