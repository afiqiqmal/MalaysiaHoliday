<?php

namespace Tests;

require_once __DIR__.'/Support/Fixtures.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Fixtures;
use Holiday\MalaysiaHoliday;
use Holiday\MalaysiaSchoolHoliday;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class SchoolHolidayTest extends TestCase
{
    /**
     * To test getting school holidays for all groups
     */
    public function testGetAllGroupSchoolHoliday()
    {
        $response = MalaysiaSchoolHoliday::make(Fixtures::client())->ofYear(2026)->get();

        $this->assertTrue($response['status']);
        $this->assertSame(['Kumpulan A', 'Kumpulan B'], array_column($response['data'], 'group'));
        $this->assertContains('Kedah', $response['data'][0]['states']);
        $this->assertContains('Selangor', $response['data'][1]['states']);
        $this->assertNotEmpty($response['data'][0]['collection']);
    }

    /**
     * To test getting school holidays by state, including alias and invalid state
     */
    public function testGetSchoolHolidayByState()
    {
        $response = MalaysiaSchoolHoliday::make(Fixtures::client())->fromState(['Selangor', 'KL', 'Malaccaa'], 2026)->get();

        $this->assertTrue($response['status']);
        $this->assertSame('Selangor', $response['data'][0]['regional']);
        $this->assertSame('Kumpulan B', $response['data'][0]['group']);
        $this->assertSame('Kuala Lumpur', $response['data'][1]['regional']);
        $this->assertSame([], $response['data'][2]['collection']);
        $this->assertSame(['Malaccaa is not include in the regional state'], $response['error_messages']);

        foreach ($response['data'][0]['collection'] as $holiday) {
            $this->assertContains('Selangor', $holiday['states']);
        }
    }

    /**
     * To test every state belongs to a group and has school holidays
     */
    #[DataProvider('yearProvider')]
    public function testGetEachStateSchoolHoliday($year)
    {
        $response = MalaysiaSchoolHoliday::make(Fixtures::client())->fromState(MalaysiaHoliday::$region_array, $year)->get();

        $this->assertTrue($response['status']);
        $this->assertSame($year, $response['year']);
        $this->assertSame([], $response['error_messages']);
        foreach (MalaysiaHoliday::$region_array as $key => $state) {
            $data = $response['data'][$key];
            $this->assertSame($state, $data['regional']);
            $this->assertContains($data['group'], ['Kumpulan A', 'Kumpulan B'], $state);
            $this->assertNotEmpty($data['collection'], $state);
            foreach ($data['collection'] as $holiday) {
                $this->assertContains($state, $holiday['states']);
                $this->assertSame($year, (int)substr($holiday['start_date'], 0, 4));
            }
        }
    }

    public static function yearProvider(): array
    {
        return [[2025], [2026], [2027]];
    }

    /**
     * To test Malay exclusion note, e.g. "Kecuali Negeri Sarawak"
     */
    public function testFallbackExcludedState()
    {
        $response = MalaysiaSchoolHoliday::make(Fixtures::client())->fromState(['Sarawak', 'Selangor'], 2027)->get();

        $this->assertTrue($response['status']);
        $this->assertStringContainsString('calendarmalaysia.com', $response['source']);

        $sarawak = array_column($response['data'][0]['collection'], 'start_date');
        $selangor = array_column($response['data'][1]['collection'], 'start_date');
        $this->assertContains('2027-10-28', $sarawak);
        $this->assertNotContains('2027-10-29', $sarawak);
        $this->assertContains('2027-10-29', $selangor);
        $this->assertNotContains('2027-10-28', $selangor);
    }

    /**
     * To test state excluded from a festive holiday (e.g. Deepavali not for Sarawak)
     */
    public function testFestiveHolidayExcludedState()
    {
        $response = MalaysiaSchoolHoliday::make(Fixtures::client())->fromState('Sarawak', 2026)->get();

        $this->assertTrue($response['status']);
        foreach ($response['data'][0]['collection'] as $holiday) {
            $this->assertContains('Sarawak', $holiday['states']);
        }
    }

    /**
     * To test unpublished year returns error
     */
    public function testUnpublishedYear()
    {
        $response = MalaysiaSchoolHoliday::make(Fixtures::client())->ofYear(2099)->get();

        $this->assertFalse($response['status']);
        $this->assertArrayHasKey('message', $response);
    }

    /**
     * To test a festive holiday that names some states of a group, e.g. "Kumpulan A (Kedah only)"
     */
    public function testFestiveHolidayForSomeStatesOnly()
    {
        $page = file_get_contents(__DIR__.'/fixtures/festive-holiday-for-some-states.html');
        $response = MalaysiaSchoolHoliday::make(new MockHttpClient(new MockResponse($page)))
            ->fromState(['Kedah', 'Kelantan', 'Terengganu', 'Selangor'], 2027)
            ->get();
        $starts = array_map(fn ($state) => array_column($state['collection'], 'start_date'), $response['data']);

        $this->assertSame([['2027-02-09'], ['2027-02-06'], ['2027-02-06'], ['2027-02-05']], $starts);
    }

    public function testYearIsKeptWhenStateIsChosenAfterIt()
    {
        $response = MalaysiaSchoolHoliday::make(Fixtures::client())->ofYear(2025)->fromState('Selangor')->get();

        $this->assertSame(2025, $response['year']);
    }
}
