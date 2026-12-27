<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\English;
use Iliaal\NameParser\Parser;
use PHPUnit\Framework\TestCase;

class CredentialJoinerTest extends TestCase
{
    private static function parserWithEdD(): Parser
    {
        return new Parser([new class extends English {
            #[\Override]
            public function getSuffixes(): array
            {
                return ['edd' => 'EdD', 'phd' => 'PhD'];
            }
        }]);
    }

    public function testParsersWithDifferentDictionariesKeepTheirOwnTableWhenInterleaved(): void
    {
        $builtin = new Parser();
        $configured = self::parserWithEdD();

        for ($round = 0; $round < 3; ++$round) {
            // "Ed. D." joins only where EdD is a configured credential.
            $this->assertSame('John Smith, Ed.D.', $configured->parse('John Smith, Ed. D.')->getSource());
            $this->assertSame('John Smith, Ed. D.', $builtin->parse('John Smith, Ed. D.')->getSource());
            $this->assertSame('John Smith, Ph.D.', $builtin->parse('John Smith, Ph. D.')->getSource());
            $this->assertSame('John Smith, Ph.D.', $configured->parse('John Smith, Ph. D.')->getSource());
        }
    }

    public function testTableFollowsASuffixDictionaryReplacedAfterTheFirstParse(): void
    {
        $parser = new class extends Parser {
            /**
             * @param list<English> $languages
             */
            public function useLanguages(array $languages): void
            {
                $this->languages = $languages;
                $this->setMaxSalutationIndex($this->getMaxSalutationIndex());
            }
        };

        $this->assertSame('John Smith, Ed. D.', $parser->parse('John Smith, Ed. D.')->getSource());

        $parser->useLanguages([new class extends English {
            #[\Override]
            public function getSuffixes(): array
            {
                return ['edd' => 'EdD'];
            }
        }]);

        $this->assertSame('John Smith, Ed.D.', $parser->parse('John Smith, Ed. D.')->getSource());
    }
}
