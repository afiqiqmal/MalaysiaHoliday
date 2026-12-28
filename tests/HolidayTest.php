<?php

namespace Tests;

require_once __DIR__.'/Support/Fixtures.php';

use PHPUnit\Framework\TestCase;
use Tests\Support\Fixtures;
use Holiday\MalaysiaHoliday;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * RequestTest.php
 * to test function in Request class
 */
class HolidayTest extends TestCase
{
    /**
     * To test getting all region holiday in Malaysia
     */
    public function testGetAllRegionHoliday()
    {
        $holiday = MalaysiaHoliday::make(Fixtures::client());
        $response = $holiday->fromAllState(2026)->get();

        $this->assertTrue($response['status']);
        $this->assertTrue($response['data']['regional'] == 'Malaysia');
    }

    /**
     * To test getting specific region holiday
     */
    public function testGetSpecificRegionHoliday()
    {
        $holiday = MalaysiaHoliday::make(Fixtures::client());
        $response = $holiday->fromState('Selangor', 2026)->get();

        $this->assertTrue($response['status']);
        $this->assertTrue($response['data'][0]['regional'] == 'Selangor');
    }

    /**
     * To test getting multiple regions holiday
     */
    public function testGetMultipleRegionsHoliday()
    {
        $holiday = MalaysiaHoliday::make(Fixtures::client());
        $response = $holiday->fromState(['Selangor', 'Malacca'], 2026)->get();

        $this->assertTrue($response['status']);
        $this->assertTrue($response['data'][0]['regional'] == 'Selangor');
        $this->assertTrue($response['data'][1]['regional'] == 'Malacca');
    }

    public function testGetAllRegionsHoliday()
    {
        $holiday = MalaysiaHoliday::make(Fixtures::client());
        $response = $holiday->fromState(MalaysiaHoliday::$region_array, 2026)->get();

        $this->assertTrue($response['status']);
        foreach (MalaysiaHoliday::$region_array as $key => $regional) {
            $this->assertTrue($response['data'][$key]['regional'] == $regional);
        }
    }

    /**
     * To test getting multiple regions holiday
     */
    public function testErrorMessage()
    {
        $holiday = MalaysiaHoliday::make(Fixtures::client());
        $response = $holiday->fromState(['Selangor', 'Malaccaa'], 2026)->get();

        $this->assertTrue($response['status']);
        $this->assertTrue($response['data'][0]['regional'] == 'Selangor');


        $this->assertFalse($response['data'][1]['regional'] == 'Malacca');
        $this->assertTrue($response['data'][1]['collection'] == []);

        $this->assertCount(1, $response['error_messages']);
        $this->assertTrue($response['error_messages'][0] == 'Malaccaa is not include in the regional state');
    }

    public function testFilterByMonthName()
    {
        $response = MalaysiaHoliday::make(Fixtures::client())->fromState('Selangor', 2026)->filterByMonth('August')->get();

        $this->assertTrue($response['status']);
        foreach ($response['data'][0]['collection'][0]['data'] as $holiday) {
            $this->assertSame('August', $holiday['month']);
        }
    }

    public function testAllStateGroupByMonth()
    {
        $response = MalaysiaHoliday::make(Fixtures::client())->fromAllState(2026)->groupByMonth()->get();

        $this->assertTrue($response['status']);
        $this->assertSame('Malaysia', $response['data']['regional']);
        $this->assertSame('January', $response['data']['collection'][0]['data'][0]['month']);
    }

    public function testCrawledDataIsValid()
    {
        $response = MalaysiaHoliday::make(Fixtures::client())->fromState(['Selangor', 'Melaka'], 2026)->get();

        foreach ($response['data'] as $region) {
            $holidays = $region['collection'][0]['data'];
            $this->assertGreaterThan(15, count($holidays), $region['regional']);

            foreach ($holidays as $holiday) {
                $this->assertNotSame('', $holiday['name']);
                $this->assertStringStartsWith('2026-', $holiday['date']);
                $this->assertSame(date('l', strtotime($holiday['date'])), $holiday['day']);
                $this->assertNotSame(5, $holiday['type_id'], "Unknown type: {$holiday['name']}");
            }

            $national = array_column($holidays, 'name', 'date');
            $this->assertSame('National Day', $national['2026-08-31']);
            $this->assertSame('Malaysia Day', $national['2026-09-16']);
        }
    }

    private static function pages(array &$urls, int $status = 200): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url) use (&$urls, $status) {
            $urls[] = basename($url);

            return new MockResponse('<table class="country-table"></table>', ['http_code' => $status]);
        });
    }

    public function testSeveralYears()
    {
        $urls = [];
        $response = MalaysiaHoliday::make(self::pages($urls))->fromAllState([2017, 2019])->get();
        MalaysiaHoliday::make(self::pages($urls))->fromState('Selangor')->ofYear([2017, 2019])->get();

        $this->assertSame([2017, 2019], array_column($response['data']['collection'], 'year'));
        $this->assertSame(['2017', '2019', '2017', '2019'], $urls);
    }

    public function testYearIsKeptWhenStateIsChosenAfterIt()
    {
        $urls = [];
        MalaysiaHoliday::make(self::pages($urls))->ofYear(2017)->fromAllState()->get();
        MalaysiaHoliday::make(self::pages($urls))->ofYear(2017)->fromState('Selangor')->get();

        $this->assertSame(['2017', '2017'], $urls);
    }

    public function testMissingPageReturnsError()
    {
        $urls = [];
        $response = MalaysiaHoliday::make(self::pages($urls, 404))->fromAllState(2099)->get();

        $this->assertFalse($response['status']);
        $this->assertArrayHasKey('message', $response);
    }

    public function testUnknownMonthIsRefused()
    {
        $this->expectException(\InvalidArgumentException::class);

        MalaysiaHoliday::make(Fixtures::client())->filterByMonth(13);
    }
}
