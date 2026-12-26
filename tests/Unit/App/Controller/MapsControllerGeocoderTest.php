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

    public static function service_url_provider(): array
    {
        return [
            'empty'            => ['', ''],
            'spaces'           => ['  ', ''],
            'https'            => ['https://geo.example.org/nominatim', 'https://geo.example.org/nominatim/'],
            'trailing slash'   => ['https://geo.example.org/', 'https://geo.example.org/'],
            'http refused'     => ['http://geo.example.org/', ''],
            'javascript'       => ['javascript:alert(1)', ''],
            'no host'          => ['https://', ''],
        ];
    }

    /**
     * @dataProvider service_url_provider
     */
    public function test_sanitize_service_url(string $url, string $expected)
    {
        $this->assertSame($expected, MapsController::sanitize_service_url($url));
    }

    public function test_is_public_nominatim()
    {
        $this->assertTrue(MapsController::is_public_nominatim(''));
        $this->assertTrue(MapsController::is_public_nominatim('https://nominatim.openstreetmap.org/'));
        $this->assertTrue(MapsController::is_public_nominatim('https://NOMINATIM.openstreetmap.org'));
        $this->assertTrue(MapsController::is_public_nominatim('http://own.example.org/'), 'invalid = default');
        $this->assertFalse(MapsController::is_public_nominatim('https://own.example.org/'));
    }
}
