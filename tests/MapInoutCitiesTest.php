<?php

use Mchervenkov\Inout\Inout;
use Mchervenkov\Inout\Models\CarrierCityMap;
use Mchervenkov\Inout\Models\InoutCity;
use Mchervenkov\Inout\Models\InoutCompanyCourier;
use Mchervenkov\Inout\Models\InoutCountry;
use Mchervenkov\Inout\Models\InoutCourierOffice;

beforeEach(function (): void {
    InoutCompanyCourier::create([
        'courier_id' => 19, 'name' => 'Greece ACS', 'signature' => 'acs',
        'to_office' => 1, 'to_address' => 1, 'country' => 'GR', 'currency' => 'EUR',
    ]);
    InoutCountry::create([
        'country_id' => 1, 'name' => 'Greece', 'cyrillic_name' => 'Greece', 'iso_code' => 'GR',
    ]);
    CarrierCityMap::create([
        'carrier_signature' => Inout::SIGNATURE, 'carrier_city_id' => 1,
        'country_code' => 'GR', 'name' => 'Old', 'name_slug' => 'old',
        'post_code' => '100', 'slug' => 'old-100', 'uuid' => 'old-uuid',
    ]);
    InoutCourierOffice::create([
        'office_id' => 504967, 'city_id' => 21961326, 'courier_id' => 19,
        'courier_office_id' => null, 'group_city_id' => 1, 'office_name' => 'Test',
        'city_uuid' => 'old-uuid',
    ]);
});

it('reports missing city identifiers and preserves existing mappings', function (): void {
    $this->artisan('inout:map-cities', ['courier_id' => 19, 'country_code' => 'gr'])
        ->expectsOutput('Missing city: office_id=504967, city_id=21961326. Sync cities before mapping.')
        ->assertExitCode(1);

    expect(CarrierCityMap::first()->name)->toBe('Old');
    expect(InoutCourierOffice::first()->city_uuid)->toBe('old-uuid');
});

it('maps cities with a lowercase country code', function (): void {
    InoutCity::create(['city_id' => 21961326, 'name_en' => 'Athens', 'postal_code' => '100']);

    $this->artisan('inout:map-cities', ['courier_id' => 19, 'country_code' => 'gr'])
        ->assertExitCode(0);

    $mapping = CarrierCityMap::where('carrier_city_id', 1)->where('post_code', '')->firstOrFail();
    expect($mapping->name)->toBe('Athens');
    expect(InoutCourierOffice::first()->city_uuid)->toBe($mapping->uuid);
});

it('uses the group city without changing original identifiers or the office postcode', function (): void {
    InoutCity::create(['city_id' => 1, 'name_en' => 'Athens', 'postal_code' => '100']);
    InoutCourierOffice::first()->update(['post_code' => '101']);

    $this->artisan('inout:map-cities', ['courier_id' => 19, 'country_code' => 'GR'])
        ->assertExitCode(0);
    $this->artisan('inout:map-cities', ['courier_id' => 19, 'country_code' => 'GR'])
        ->assertExitCode(0);

    $office = InoutCourierOffice::first();
    $mapping = CarrierCityMap::where('post_code', '')->firstOrFail();
    expect($office->city_id)->toBe(21961326);
    expect($office->group_city_id)->toBe(1);
    expect($office->post_code)->toBe('101');
    expect($office->city)->toBeNull();
    expect($office->groupCity->name_en)->toBe('Athens');
    expect($office->city_uuid)->toBe($mapping->uuid);
    expect(CarrierCityMap::count())->toBe(2);
});

it('rolls back mappings when saving an office fails', function (): void {
    InoutCity::create(['city_id' => 21961326, 'name_en' => 'Athens', 'postal_code' => '100']);
    InoutCourierOffice::updating(function (): void {
        throw new RuntimeException('Office update failed');
    });

    try {
        $this->artisan('inout:map-cities', ['courier_id' => 19, 'country_code' => 'GR'])
            ->expectsOutput('Office update failed')
            ->assertExitCode(1);
    } finally {
        InoutCourierOffice::flushEventListeners();
    }

    expect(CarrierCityMap::first()->name)->toBe('Old');
    expect(InoutCourierOffice::first()->city_uuid)->toBe('old-uuid');
});

it('groups ACS points across postcodes and keeps distinct groups with identical names', function (): void {
    InoutCity::create(['city_id' => 21961326, 'name_en' => 'Wrong']);
    $office = InoutCourierOffice::first();
    $office->update([
        'post_code' => '100', 'geocoded_city_name_local' => 'ΑΘΗΝΑ',
        'geocoded_city_name_latin' => 'Athens', 'geocoded_county_local' => 'ΑΤΤΙΚΗΣ',
    ]);
    foreach ([2 => 1, 3 => 2] as $id => $group) {
        $office->replicate()->fill([
            'office_id' => $id, 'city_id' => $id, 'group_city_id' => $group, 'post_code' => '200',
        ])->save();
    }

    $this->artisan('inout:map-cities 19 GR')->assertExitCode(0);
    $this->artisan('inout:map-cities 19 GR')->assertExitCode(0);

    $mapping = CarrierCityMap::where('uuid', $office->acsCityUuid())->sole();
    expect($mapping->name)->toBe('ΑΘΗΝΑ')
        ->and($mapping->region)->toBe('ΑΤΤΙΚΗΣ')
        ->and($mapping->name_slug)->toBe('athens')
        ->and(InoutCourierOffice::where('city_uuid', $mapping->uuid)->count())->toBe(2)
        ->and(InoutCourierOffice::where('office_id', 3)->first()->city_uuid)->not->toBe($mapping->uuid);
});

it('preserves postcode mapping for other couriers', function (): void {
    InoutCompanyCourier::query()->update(['courier_id' => 653]);
    InoutCourierOffice::query()->update(['courier_id' => 653, 'post_code' => '101']);
    InoutCity::create(['city_id' => 21961326, 'name_en' => 'Athens']);

    $this->artisan('inout:map-cities 653 GR')->assertExitCode(0);

    expect(CarrierCityMap::where('carrier_city_id', 21961326)->sole()->post_code)->toBe('101');
});
