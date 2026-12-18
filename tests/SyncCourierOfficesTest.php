<?php

use Illuminate\Support\Facades\Http;
use Mchervenkov\Inout\Models\InoutCompanyCourier;
use Mchervenkov\Inout\Models\InoutCourierOffice;

it('syncs offices without a subcontractor identifier and updates them without duplicates', function (): void {
    InoutCompanyCourier::create([
        'courier_id' => 653, 'name' => 'Test', 'signature' => 'test',
        'to_office' => 1, 'to_address' => 1, 'country' => 'GR', 'currency' => 'EUR',
    ]);

    $office = [
        'ID' => 504967, 'CITY_ID' => 21961326, 'COURIER_ID' => 653,
        'COURIER_OFFICE_ID' => null, 'GROUP_CITY_ID' => 21349030,
        'OFFICE_NAME' => 'Original',
    ];

    Http::fakeSequence()->push([$office])->push([array_replace($office, ['OFFICE_NAME' => 'Updated'])]);
    $this->artisan('inout:sync-courier-offices', ['courier_id' => 653])->assertExitCode(0);
    $this->artisan('inout:sync-courier-offices', ['courier_id' => 653])->assertExitCode(0);

    expect(InoutCourierOffice::count())->toBe(1);
    expect(InoutCourierOffice::first()->office_name)->toBe('Updated');
    expect(InoutCourierOffice::first()->courier_office_id)->toBeNull();
});

it('clears only stale offices of the selected courier and preserves couriers', function (): void {
    InoutCompanyCourier::create([
        'courier_id' => 653, 'name' => 'Test', 'signature' => 'test',
        'to_office' => 1, 'to_address' => 1, 'country' => 'GR', 'currency' => 'EUR',
    ]);

    foreach ([[1, 653, 10], [2, 654, 10], [3, 653, 0]] as [$officeId, $courierId, $days]) {
        InoutCourierOffice::create([
            'office_id' => $officeId, 'courier_id' => $courierId,
            'city_id' => 1, 'group_city_id' => 1, 'office_name' => 'Test',
            'courier_office_id' => null,
        ])->forceFill([
            'created_at' => now()->subDays(20),
            'updated_at' => now()->subDays($days),
        ])->save();
    }

    Http::fake(['*' => Http::response([[
        'ID' => 3, 'COURIER_ID' => 653, 'CITY_ID' => 1, 'GROUP_CITY_ID' => 1, 'OFFICE_NAME' => 'Test',
    ]])]);
    $this->artisan('inout:sync-courier-offices', ['courier_id' => 653, '--clear' => 5])
        ->assertExitCode(0);

    expect(InoutCourierOffice::orderBy('office_id')->pluck('office_id')->all())->toBe([2, 3]);
    expect(InoutCompanyCourier::count())->toBe(1);
});

it('imports geocoded ACS offices and rolls back invalid or empty snapshots', function (): void {
    InoutCompanyCourier::create([
        'courier_id' => 19, 'name' => 'ACS', 'signature' => 'acs',
        'to_office' => 1, 'to_address' => 1, 'country' => 'GR', 'currency' => 'EUR',
    ]);
    $row = [
        'ID' => 1, 'COURIER_ID' => 19, 'CITY_ID' => 12, 'GROUP_CITY_ID' => 10,
        'OFFICE_NAME' => 'ACS', 'GEOCODED_CITY_NAME_LOCAL' => 'ΑΘΗΝΑ',
        'GEOCODED_CITY_NAME_LATIN' => 'Athens', 'GEOCODED_COUNTY_LOCAL' => 'ΑΤΤΙΚΗΣ',
    ];
    Http::fakeSequence()->push([$row])->push([])->push([array_replace($row, ['ID' => 2]), ['ID' => 3]]);
    $this->artisan('inout:sync-courier-offices 19')->assertExitCode(0);
    $this->travel(10)->days();
    $this->artisan('inout:sync-courier-offices 19 --clear=5')->assertExitCode(1);
    $this->artisan('inout:sync-courier-offices 19 --clear=5')->assertExitCode(1);

    $office = InoutCourierOffice::sole();
    expect($office->office_id)->toBe(1)
        ->and($office->geocoded_city_name_local)->toBe('ΑΘΗΝΑ')
        ->and($office->geocoded_city_name_latin)->toBe('Athens')
        ->and($office->geocoded_county_local)->toBe('ΑΤΤΙΚΗΣ')
        ->and($office->city_uuid)->toBe($office->acsCityUuid());
});

it('deactivates missing ACS offices after the grace period and reactivates returning offices', function (): void {
    $courier = InoutCompanyCourier::create([
        'courier_id' => 19, 'name' => 'ACS', 'signature' => 'acs',
        'to_office' => 1, 'to_address' => 1, 'country' => 'GR', 'currency' => 'EUR',
    ]);
    $first = ['ID' => 1, 'COURIER_ID' => 19, 'CITY_ID' => 12, 'GROUP_CITY_ID' => 10, 'OFFICE_NAME' => 'ACS'];
    $second = array_replace($first, ['ID' => 2]);
    Http::fakeSequence()->push([$first, $second])->push([$second])->push([$first, $second]);
    $this->artisan('inout:sync-courier-offices 19 --clear=5')->assertExitCode(0);
    $this->travel(10)->days();
    $this->artisan('inout:sync-courier-offices 19 --clear=5')->assertExitCode(0);
    expect($courier->offices()->sole()->office_id)->toBe(2)
        ->and(InoutCourierOffice::count())->toBe(2);
    $this->artisan('inout:sync-courier-offices 19 --clear=5')->assertExitCode(0);
    expect($courier->offices()->count())->toBe(2);
});
