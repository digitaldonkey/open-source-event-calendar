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
            'no scheme: https' => ['geo.example.org', 'https://geo.example.org/'],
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

    public static function service_answer_provider(): array
    {
        $ok = static fn(string $body, int $code = 200) => [
            'headers'  => [],
            'body'     => $body,
            'response' => ['code' => $code, 'message' => ''],
            'cookies'  => [],
        ];

        return [
            'places'         => [$ok('[{"lat":"52.5","lon":"13.4","display_name":"Berlin"}]'), null],
            'empty list'     => [$ok('[]'), null],
            'unreachable'    => [new \WP_Error('http_request_failed', 'timeout'), 'could not be reached (timeout)'],
            'not found'      => [$ok('<html>404</html>', 404), 'HTTP status 404'],
            'html page'      => [$ok('<html>Example Domain</html>'), 'list of places'],
            'json object'    => [$ok('{"status":0,"message":"OK"}'), 'list of places'],
            'list, no place' => [$ok('[{"name":"x"}]'), 'list of places'],
        ];
    }

    /**
     * @dataProvider service_answer_provider
     */
    public function test_nominatim_api_error($answer, ?string $expected)
    {
        $requested = [];
        add_filter(
            'pre_http_request',
            function ($pre, $args, $url) use ($answer, &$requested) {
                $requested[] = $url;

                return $answer;
            },
            10,
            3
        );

        $error = MapsController::nominatim_api_error('https://geo.example.org/');

        $this->assertSame(['https://geo.example.org/search?q=Berlin&format=json&limit=1'], $requested);
        if (null === $expected) {
            $this->assertNull($error);
        } else {
            $this->assertStringContainsString($expected, (string) $error);
        }
    }
}
