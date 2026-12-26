<?php

namespace Osec\Tests\Unit\App\Controller;

use Osec\App\Controller\MapsController;
use Osec\Tests\Utilities\TestBase;

/**
 * Geocoder options for the event editor's address search (#50 side findings).
 *
 * @group osec
 */
class MapsControllerGeocoderTest extends TestBase
{
    public static function locale_provider(): array
    {
        return [
            'en_US'        => ['en_US', 'us'],
            'de_DE'        => ['de_DE', 'de'],
            'de_DE_formal' => ['de_DE_formal', 'de'],
            'pt_PT_ao90'   => ['pt_PT_ao90', 'pt'],
            'he_IL'        => ['he_IL', 'il'],
            'ca: Catalan, not Canada' => ['ca', null],
            'ja: no country'          => ['ja', null],
            'es_419: numeric region'  => ['es_419', null],
        ];
    }

    /**
     * @dataProvider locale_provider
     */
    public function test_locale_country(string $locale, ?string $expected)
    {
        $this->assertSame($expected, MapsController::locale_country($locale));
    }
}
