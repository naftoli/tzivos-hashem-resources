<?php

namespace Tests\Unit;

use App\Support\LanguageDetector;
use PHPUnit\Framework\TestCase;

class LanguageDetectorTest extends TestCase
{
    public function test_one_hebrew_word_does_not_make_an_english_file_hebrew(): void
    {
        $text = 'The commander and the children have a mission for this week. They read the story together and bring it home. The one Hebrew word here is שלום.';

        $this->assertSame('English', LanguageDetector::detect($text));
    }

    public function test_it_names_the_language_most_of_the_text_is_in(): void
    {
        $this->assertSame('Spanish', LanguageDetector::detect(
            'Este es el libro para los niños de la escuela y para los maestros. Los niños están en la escuela con la maestra.'
        ));
        $this->assertSame('Portuguese', LanguageDetector::detect(
            'Este é o livro para os meninos da escola. Não esqueça de trazer o caderno para a aula de amanhã.'
        ));
        $this->assertSame('Italian', LanguageDetector::detect(
            'Questo è il libro per i bambini della scuola e per gli insegnanti. I bambini sono nella scuola.'
        ));
        $this->assertSame('Russian', LanguageDetector::detect(
            'Это письмо для командира и для всех детей в школе. Они читают рассказ вместе каждую неделю.'
        ));
        $this->assertSame('English', LanguageDetector::detect('Campaign notes for the base commanders this week.'));
    }

    public function test_yiddish_and_hebrew_are_told_apart_by_spelling(): void
    {
        $this->assertSame('Hebrew', LanguageDetector::detect(
            'זהו ספר על התורה ועל החגים של כל השנה לכל הילדים וגם על השבת.'
        ));
        $this->assertSame('Yiddish', LanguageDetector::detect(
            'דער קינד איז אין שול און די מאַמע לייענט אַ בוך פֿאַר אים.'
        ));
        // A Hebrew or Aramaic word inside a Yiddish file does not make the file Hebrew.
        $this->assertSame('Yiddish', LanguageDetector::detect(
            'דער קינד לערנט תורה און שבת איז אַ רואיקער טאָג אין שול און די מאַמע איז דארט.'
        ));
    }

    public function test_heimishe_yiddish_is_not_named_on_its_own(): void
    {
        $yiddish = LanguageDetector::detect('דער קינד איז אין שול און די מאמע לייענט א בוך.');

        $this->assertSame('Yiddish', $yiddish);
        $this->assertNotSame('Heimishe Yiddish', $yiddish);
    }

    public function test_no_readable_text_stays_unset(): void
    {
        $this->assertNull(LanguageDetector::detect(''));
        $this->assertNull(LanguageDetector::detect('   '));
        $this->assertNull(LanguageDetector::detect('x'));
        $this->assertNull(LanguageDetector::detect('12345'));
    }
}
