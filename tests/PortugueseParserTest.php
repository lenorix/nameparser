<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\Portuguese;
use Iliaal\NameParser\LanguageInterface;

class PortugueseParserTest extends LanguageParserTestCase
{
    #[\Override]
    protected function language(): LanguageInterface
    {
        return new Portuguese();
    }

    #[\Override]
    public static function names(): array
    {
        return [
            'João da Silva' => ['João da Silva', '', 'João', '', 'da Silva', ''],
            'Dra. Inês dos Santos' => ['Dra. Inês dos Santos', 'Dra.', 'Inês', '', 'dos Santos', ''],
            'Senhor José do Carmo' => ['Senhor José do Carmo', 'Senhor', 'José', '', 'do Carmo', ''],
            'Senhora Luísa das Neves' => ['Senhora Luísa das Neves', 'Senhora', 'Luísa', '', 'das Neves', ''],
            'Dona Conceição de Sousa' => ['Dona Conceição de Sousa', 'Dona', 'Conceição', '', 'de Sousa', ''],
            'Eng.ª Sofia Costa' => ['Eng.ª Sofia Costa', 'Eng.ª', 'Sofia', '', 'Costa', ''],
            'Arq. André Matos' => ['Arq. André Matos', 'Arq.', 'André', '', 'Matos', ''],
            'DOUTORA MÁRCIA DA COSTA' => ['DOUTORA MÁRCIA DA COSTA', 'Doutora', 'Márcia', '', 'da Costa', ''],
            'da Silva Santos, João Pedro' => ['da Silva Santos, João Pedro', '', 'João', 'Pedro', 'da Silva Santos', ''],
            'Maria Clara Almeida' => ['Maria Clara Almeida', '', 'Maria', 'Clara', 'Almeida', ''],
            'José Silva Filho' => ['José Silva Filho', '', 'José', '', 'Silva', 'Filho'],
            'António Pereira Neto' => ['António Pereira Neto', '', 'António', '', 'Pereira', 'Neto'],
            'Luís Costa Júnior' => ['Luís Costa Júnior', '', 'Luís', '', 'Costa', 'Júnior'],
            'Paulo Almeida Jr.' => ['Paulo Almeida Jr.', '', 'Paulo', '', 'Almeida', 'Jr.'],
            'Prof. Tomás Freitas' => ['Prof. Tomás Freitas', 'Prof.', 'Tomás', '', 'Freitas', ''],
        ];
    }
}
