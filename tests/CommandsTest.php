<?php

use Illuminate\Support\Facades\Http;
use Mchervenkov\Inout\Models\InoutCity;

it('syncs Greek cities without duplicates and scopes cleanup to the requested country', function (): void {
    InoutCity::create(['city_id' => 1]);
    InoutCity::create(['city_id' => 2, 'country_id' => 1]);
    InoutCity::create(['city_id' => 3, 'country_id' => 7]);
    $this->travel(10)->days();
    $rows = [['ID' => 1, 'GROUP_CITY_ID' => 12], ['ID' => 4, 'GROUP_CITY_ID' => '']];
    Http::fakeSequence()->push([])->push($rows)->push($rows);
    $this->artisan('inout:sync-cities 7 --clear=5')->assertExitCode(1);
    expect(InoutCity::count())->toBe(3);
    $this->artisan('inout:sync-cities 7 --clear=5')->assertExitCode(0);
    $this->artisan('inout:sync-cities 7')->assertExitCode(0);
    expect(InoutCity::count())->toBe(3)
        ->and(InoutCity::forCityPicker(7)->sole()->city_id)->toBe(1)
        ->and(InoutCity::forCityPicker(1)->sole()->city_id)->toBe(2);
});

it('Can Sync Cities', function (): void {
    Http::fake(['*' => Http::response([['ID' => 5]])]);
    $this->artisan('inout:sync-cities 1')->assertExitCode(0);
});

it('Can Sync Couriers', function () {
    $this->artisan('inout:sync-couriers')->assertExitCode(0);
});

it('Can Sync Counties', function () {
    $this->artisan('inout:sync-counties 1')->assertExitCode(0);
});

it('Can Sync Countries', function () {
    $this->artisan('inout:sync-countries')->assertExitCode(0);
});

it('Can Check API Status', function () {
    $this->artisan('inout:api-status')->assertExitCode(0);
});
