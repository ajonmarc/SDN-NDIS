<?php

use App\Models\EvacuationCenter;
use App\Models\EvacuationRequest;
use App\Models\Municipality;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function seedEvacuationFixtures(): array
{
    $guestRole = Role::create(['name' => 'GUEST', 'description' => 'Guest']);
    $pdrrmoRole = Role::create(['name' => 'PDRRMO', 'description' => 'PDRRMO']);

    $guest = User::factory()->create([
        'role_id' => $guestRole->id,
        'contact_number' => '09171234567',
    ]);

    $pdrrmo = User::factory()->create([
        'role_id' => $pdrrmoRole->id,
    ]);

    $municipality = Municipality::create([
        'municipality_name' => 'Surigao City',
    ]);

    $center = EvacuationCenter::create([
        'municipality_id' => $municipality->id,
        'created_by' => $pdrrmo->id,
        'center_name' => 'Surigao City Provincial Gymnasium',
        'address' => 'Brgy. Washington, Surigao City',
        'capacity' => 10,
        'current_occupancy' => 4,
        'status' => 'Open',
        'paid_rate' => 300.00,
    ]);

    return [$guest, $pdrrmo, $center];
}

test('guest can submit a free evacuation shelter request', function () {
    [$guest, , $center] = seedEvacuationFixtures();

    $response = $this->actingAs($guest)->post(route('guest.evacuation-requests.store'), [
        'evacuation_center_id' => $center->id,
        'request_type' => 'Free',
        'evacuee_count' => 3,
        'contact_number' => '09171234567',
        'special_needs' => '1 senior citizen',
    ]);

    $response->assertRedirect(route('guest.evacuation-requests.index'));

    $request = EvacuationRequest::first();
    expect($request)->not->toBeNull();
    expect($request->request_type)->toBe('Free');
    expect((float) $request->total_amount)->toBe(0.0);
    expect($request->payment_status)->toBe('Not Required');
    expect($request->status)->toBe('Pending');
});

test('guest can submit a paid evacuation shelter request with manual payment details', function () {
    [$guest, , $center] = seedEvacuationFixtures();

    $response = $this->actingAs($guest)->post(route('guest.evacuation-requests.store'), [
        'evacuation_center_id' => $center->id,
        'request_type' => 'Paid',
        'evacuee_count' => 2,
        'contact_number' => '09171234567',
        'payment_method' => 'GCash',
        'payment_reference' => 'GCASH-88291033',
    ]);

    $response->assertRedirect(route('guest.evacuation-requests.index'));

    $request = EvacuationRequest::first();
    expect($request)->not->toBeNull();
    expect($request->request_type)->toBe('Paid');
    expect((float) $request->unit_fee)->toBe(300.0);
    expect((float) $request->total_amount)->toBe(600.0);
    expect($request->payment_method)->toBe('GCash');
    expect($request->payment_reference)->toBe('GCASH-88291033');
    expect($request->payment_status)->toBe('Pending Verification');
    expect($request->status)->toBe('Pending');
});

test('pdrrmo approval updates center occupancy and completion frees slots', function () {
    [$guest, $pdrrmo, $center] = seedEvacuationFixtures();

    $evacRequest = EvacuationRequest::create([
        'reference_code' => EvacuationRequest::generateReferenceCode(),
        'user_id' => $guest->id,
        'evacuation_center_id' => $center->id,
        'request_type' => 'Paid',
        'evacuee_count' => 6,
        'contact_number' => '09171234567',
        'unit_fee' => 300.00,
        'total_amount' => 1800.00,
        'payment_method' => 'GCash',
        'payment_reference' => 'GCASH-111222',
        'payment_status' => 'Pending Verification',
        'status' => 'Pending',
    ]);

    // Approve fills center (4 + 6 = 10 -> Full)
    $this->actingAs($pdrrmo)->put(route('pdrrmo.evacuation-requests.update', $evacRequest), [
        'status' => 'Approved',
        'payment_status' => 'Verified',
        'admin_remarks' => 'Room 2B assigned',
    ])->assertRedirect(route('pdrrmo.evacuation-requests.index'));

    $center->refresh();
    $evacRequest->refresh();

    expect($center->current_occupancy)->toBe(10);
    expect($center->status)->toBe('Full');
    expect($evacRequest->status)->toBe('Approved');
    expect($evacRequest->payment_status)->toBe('Verified');

    // Mark Completed -> frees 6 slots (10 - 6 = 4 -> Open)
    $this->actingAs($pdrrmo)->put(route('pdrrmo.evacuation-requests.update', $evacRequest), [
        'status' => 'Completed',
        'payment_status' => 'Verified',
        'admin_remarks' => 'Checked out safely',
    ])->assertRedirect(route('pdrrmo.evacuation-requests.index'));

    $center->refresh();
    expect($center->current_occupancy)->toBe(4);
    expect($center->status)->toBe('Open');
});

test('guest cancelling an approved request restores center occupancy', function () {
    [$guest, $pdrrmo, $center] = seedEvacuationFixtures();

    $evacRequest = EvacuationRequest::create([
        'reference_code' => EvacuationRequest::generateReferenceCode(),
        'user_id' => $guest->id,
        'evacuation_center_id' => $center->id,
        'request_type' => 'Free',
        'evacuee_count' => 3,
        'contact_number' => '09171234567',
        'unit_fee' => 0,
        'total_amount' => 0,
        'payment_status' => 'Not Required',
        'status' => 'Pending',
    ]);

    $this->actingAs($pdrrmo)->put(route('pdrrmo.evacuation-requests.update', $evacRequest), [
        'status' => 'Approved',
    ]);

    expect($center->fresh()->current_occupancy)->toBe(7);

    $this->actingAs($guest)
        ->patch(route('guest.evacuation-requests.cancel', $evacRequest))
        ->assertRedirect(route('guest.evacuation-requests.index'));

    expect($evacRequest->fresh()->status)->toBe('Cancelled');
    expect($center->fresh()->current_occupancy)->toBe(4);
});
