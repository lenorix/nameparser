<?php

namespace Tests\Iliaal\NameParser;

use Iliaal\NameParser\Language\Spanish;
use Iliaal\NameParser\LanguageInterface;

class SpanishParserTest extends LanguageParserTestCase
{
    #[\Override]
    protected function language(): LanguageInterface
    {
        return new Spanish();
    }

    #[\Override]
    public static function names(): array
    {
        return [
            'Ana Martín' => ['Ana Martín', '', 'Ana', '', 'Martín', ''],
            'D. José Pérez' => ['D. José Pérez', 'D.', 'José', '', 'Pérez', ''],
            'Dña. Inés del Río' => ['Dña. Inés del Río', 'Dña.', 'Inés', '', 'del Río', ''],
            'Doña Pilar de los Santos' => ['Doña Pilar de los Santos', 'Doña', 'Pilar', '', 'de los Santos', ''],
            'SEÑORA ÁNGELA DE LAS HERAS' => ['SEÑORA ÁNGELA DE LAS HERAS', 'Señora', 'Ángela', '', 'de las Heras', ''],
            'Srta. Lucía Díaz' => ['Srta. Lucía Díaz', 'Srta.', 'Lucía', '', 'Díaz', ''],
            'Lcda. Isabel Muñoz' => ['Lcda. Isabel Muñoz', 'Lcda.', 'Isabel', '', 'Muñoz', ''],
            'Lcdo. Andrés Ruiz' => ['Lcdo. Andrés Ruiz', 'Lcdo.', 'Andrés', '', 'Ruiz', ''],
            'Lda. Alba Soler' => ['Lda. Alba Soler', 'Lda.', 'Alba', '', 'Soler', ''],
            'María del Mar' => ['María del Mar', '', 'María del Mar', '', '', ''],
            ...self::compoundNames(),
            'Jesús García López' => ['Jesús García López', '', 'Jesús', '', 'García López', ''],
            'Juan Carlos García López' => ['Juan Carlos García López', '', 'Juan Carlos', '', 'García López', ''],
            'María del Carmen Ruiz Pérez' => ['María del Carmen Ruiz Pérez', '', 'María del Carmen', '', 'Ruiz Pérez', ''],
            'José Luis de la Torre García' => ['José Luis de la Torre García', '', 'José Luis', '', 'de la Torre García', ''],
            'Pedro García de la Fuente' => ['Pedro García de la Fuente', '', 'Pedro', '', 'García de la Fuente', ''],
            'Ana de la Cruz del Río' => ['Ana de la Cruz del Río', '', 'Ana', '', 'de la Cruz del Río', ''],
            'Francisco Javier García-López Martín' => ['Francisco Javier García-López Martín', '', 'Francisco Javier', '', 'García-López Martín', ''],
            'María José García' => ['María José García', '', 'María José', '', 'García', ''],
            'Juan García' => ['Juan García', '', 'Juan', '', 'García', ''],
            'García López, Juan Carlos' => ['García López, Juan Carlos', '', 'Juan Carlos', '', 'García López', ''],
            'de la Torre García, José Luis' => ['de la Torre García, José Luis', '', 'José Luis', '', 'de la Torre García', ''],
            'María José Gómez' => ['María José Gómez', '', 'María José', '', 'Gómez', ''],
            'Ing. Luis García Hijo' => ['Ing. Luis García Hijo', 'Ing.', 'Luis', '', 'García', 'Hijo'],
            'Felipe Martín III' => ['Felipe Martín III', '', 'Felipe', '', 'Martín', 'III'],
            'Dra. Ana de la Cruz' => ['Dra. Ana de la Cruz', 'Dra.', 'Ana', '', 'de la Cruz', ''],
        ];
    }

    /**
     * A conjunction between surnames belongs to the family name, even
     * when the parser also recognizes it between joint titles.
     *
     * @return array<string, array{string, string, string, string, string, string}>
     */
    private static function compoundNames(): array
    {
        $cases = [];
        foreach ([
            ['María del Mar', 'García'],
            ['María del Mar', 'García López'],
            ['María de los Ángeles', 'García López'],
            ['María de la Concepción', 'Ruiz Pérez'],
            ['Juan de Dios', 'García de la Vega'],
            ['Santiago', 'Ramón y Cajal'],
            ['José', 'Ortega y Gasset'],
            ['José María', 'de la Torre y del Río'],
            ['Félix María', 'de Unamuno Larraza'],
            ['Miguel', 'de Unamuno y Jugo'],
            ['Pedro', 'Sánchez Pérez-Castejón'],
            ['Iván', 'Espinosa de los Monteros'],
            ['Iván', 'Espinosa de los Monteros y de Simón'],
            ['Iván', 'Espinosa de los Monteros de Simón'],
            ['María del Mar', 'Espinosa de los Monteros y de Simón'],
        ] as [$first, $last]) {
            foreach (["$first $last", "$last, $first"] as $input) {
                $cases[$input] = [$input, '', $first, '', $last, ''];
            }
        }

        return $cases;
    }
}
