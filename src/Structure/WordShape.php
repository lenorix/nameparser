<?php

namespace Iliaal\NameParser\Structure;

/**
 * Orthographic cues only. A matching form is never a mandatory assignment.
 *
 * @internal
 */
final class WordShape
{
    // A conservative subset of toneless Pinyin syllable shapes. A shape
    // alone cannot establish either a language or the role of the word.
    private const string SYLLABLE = '(?:[zcs]h|[bpmfdtnlgkhjqxrzcswy])?(?:[iuü]?[aeiouü](?:[iuo]|ng?|r)?)';

    private const string CONSONANT = '[bcdfghjklmnñpqrstvwxyz]';

    public static function syllable(string $word): bool
    {
        return preg_match('/\A' . self::SYLLABLE . '\z/iu', $word) === 1;
    }

    public static function joinedSyllables(string $word): bool
    {
        return preg_match('/\A' . self::SYLLABLE . self::SYLLABLE . '\z/iu', $word) === 1
            && !self::syllable($word);
    }

    public static function familyAffix(string $word, bool $allowElision = true): bool
    {
        if (!$allowElision && preg_match('/^[Dd]/', $word)) {
            return false;
        }
        return preg_match("/\\A(?:Mc|Mac|Fitz|[Od]['’])\\p{L}{2,}\\z/iu", $word) === 1;
    }

    public static function markedFamily(string $word): bool
    {
        return self::familyAffix($word) || self::hyphenated($word);
    }

    public static function frenchDerivation(string $key): bool
    {
        return preg_match('/\A\p{Latin}{2,}(?:ar[dt]|aud|eau|ois|oux|aux)\z/u', $key) === 1;
    }

    public static function hyphenated(string $word): bool
    {
        return preg_match('/\A\p{L}{2,}(?:[-‐‑]\p{L}{2,})+\z/u', $word) === 1;
    }

    public static function arabicArticle(string $word): bool
    {
        return preg_match('/\Aa(?:l|[tdrzsn]|sh|th|dh)-\p{L}/iu', $word) === 1;
    }

    public static function postposedAdjective(string $noun, string $adjective): bool
    {
        return ($adjective === 'santo' && str_ends_with($noun, 'o'))
            || ($adjective === 'santa' && str_ends_with($noun, 'a'));
    }

    public static function descentSuffix(string $stem, string $suffix): bool
    {
        return ($suffix === 'زاده' && preg_match('/\A\p{Arabic}+\z/u', $stem))
            || ($suffix === 'zadeh' && preg_match('/\A\p{Latin}+\z/u', $stem));
    }

    public static function arabicConstruct(string $first, string $second): bool
    {
        return ($first === 'عبد' && str_starts_with($second, 'ال'))
            || (preg_match('/\A[ʿ’\x27]?abd\z/u', $first) && self::arabicArticle($second))
            || (preg_match('/\A[ʿ’\x27]?abd[uea]l\z/u', $first) && preg_match('/\A\p{Latin}{2,}\z/u', $second)
                && !self::familyAffix($second) && !self::patronymicEnding($second) && !self::hispanicSurnameShape($second));
    }

    public static function derivedModifierHead(string $word): bool
    {
        // An adjectival or participial suffix requires a syllabic stem.
        return preg_match('/[aeiouáéíóú]\p{Latin}*(?:[ai]d[oa]|os[oa]|eir[ao])\z/u', $word) === 1;
    }

    /**
     * A family name ending in -z, or one of the few -ía surnames. Other words
     * ending in -ía or -úa (María, Lucía) are mostly given names, so the
     * ending alone does not qualify. The -ía surnames match with or without
     * the accent.
     */
    public static function iberianFamilyHead(string $key): bool
    {
        return preg_match('/\A(?:\p{Latin}{2,}[aeiouáéíóú]z|(?:garc|mej)[ií]a)\z/u', $key) === 1;
    }

    /**
     * A family name that its spelling gives away: -az, -oz or -uz (Díaz,
     * Muñoz), or an -as plural with the stress on the third syllable from the
     * end (Cárdenas). The stress mark keeps out given names such as Lucas,
     * Tomás and Matías, and -iz keeps out Beatriz and Aziz.
     */
    public static function hispanicSurnameShape(string $word): bool
    {
        return preg_match('/\p{L}{2,}[aou]z\z|[áéíóú][^aeiouáéíóú]{1,2}[aeiou][^aeiouáéíóú]{1,2}as\z/u', $word) === 1;
    }

    /**
     * A possible stress mark is missing. Require a consonant cluster after
     * the potential stressed vowel instead of treating every -as alike.
     */
    public static function unaccentedPlural(string $word): bool
    {
        return preg_match('/\A[a-zñ]*[aeiou]' . self::CONSONANT . '{2}[aeiou]' . self::CONSONANT . '{1,2}as\z/u', $word) === 1;
    }

    /**
     * Two vowel nuclei with a dense medial cluster. A final -in needs
     * a closed stem followed by a stop, while -o alone is too common
     * to use with a simple two-consonant sequence.
     */
    public static function compactFamilyHead(string $word): bool
    {
        return preg_match('/\A' . self::CONSONANT . '*[aeiou](?:[lmnsr][bdpt][ií]n|' . self::CONSONANT . '{3}o)\z/u', $word) === 1;
    }

    public static function zEnding(string $word): bool
    {
        return preg_match('/\A\p{Latin}{2,}[aeounáéóú]z(?:[-‐‑]\p{Latin}{2,})*\z/u', $word) === 1;
    }

    /**
     * A family name ending in a patronymic suffix (-ez, -es).
     */
    public static function patronymicEnding(string $word): bool
    {
        return preg_match('/(?:ez|es)\z/u', $word) === 1;
    }

    /**
     * A first word that can open a given phrase before a complement, such
     * as María in "María de los Ángeles": a Latin word ending in -a, or a
     * stressed final vowel. José and Jose are equivalent.
     */
    public static function givenPhraseOpening(string $word): bool
    {
        return preg_match('/\A(?:\p{Latin}+(?:[aeiouáéíóú]a|[áéíóú])|jose)\z/iu', $word) === 1;
    }

    /**
     * A given name that ends in a stressed vowel, such as José. Unlike María,
     * it does not open a devotional phrase by itself: "José de la Cruz" is a
     * given name and a surname, where "María del Mar" is one given name.
     */
    public static function stressedGivenOpening(string $word): bool
    {
        return preg_match('/\A(?:jose|\p{Latin}+[áéíóú])\z/iu', $word) === 1;
    }

    /**
     * A hyphen or apostrophe word whose capitals were chosen by the writer,
     * such as O'Neill or Smith-Jones.
     */
    public static function deliberateCase(string $word): bool
    {
        return (strpbrk($word, "-'") !== false || str_contains($word, '’'))
            && preg_match('/\p{Lu}/u', $word) && preg_match('/\p{Ll}/u', $word);
    }

    /**
     * The script of a word's first letter, or null when it is none of those
     * the analysis distinguishes.
     */
    public static function script(string $word): ?string
    {
        foreach (['Latin', 'Han', 'Hangul', 'Cyrillic', 'Arabic', 'Devanagari', 'Hebrew', 'Greek', 'Bengali', 'Thai', 'Georgian', 'Armenian'] as $script) {
            if (preg_match('/\A\p{' . $script . '}/u', $word)) {
                return $script;
            }
        }

        return preg_match('/\A[\p{Katakana}\p{Hiragana}]/u', $word) ? 'Kana' : null;
    }
}
