<?php

use App\Models\Medicine;
use App\Models\Patient;
use App\Models\User;

it('saves a custom medicine category and offers it for future entries', function () {
    $doctor = User::factory()->create(['role' => 'doctor']);

    $this->actingAs($doctor)
        ->post(route('doctor.medicines.store'), [
            'name' => 'Custom Category Medicine',
            'category' => 'Other',
            'custom_category' => 'Respiratory Care',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('medicines', [
        'name' => 'Custom Category Medicine',
        'category' => 'Respiratory Care',
    ]);

    $this->actingAs($doctor)
        ->get(route('doctor.medicines.index'))
        ->assertOk()
        ->assertSee('value="Respiratory Care"', false)
        ->assertSee('Respiratory Care');
});

it('requires a category name when other is selected', function () {
    $doctor = User::factory()->create(['role' => 'doctor']);

    $this->actingAs($doctor)
        ->post(route('doctor.medicines.store'), [
            'name' => 'Missing Category Medicine',
            'category' => 'Other',
        ])
        ->assertSessionHasErrors('custom_category');

    $this->assertDatabaseMissing('medicines', [
        'name' => 'Missing Category Medicine',
    ]);
});

it('renders the patient prescription form with category-filtered medicines', function () {
    $doctor = User::factory()->create(['role' => 'doctor']);
    $patient = Patient::create([
        'doctor_id' => $doctor->id,
        'first_name' => 'Test',
        'last_name' => 'Patient',
        'birth_date' => '2020-01-01',
        'gender' => 'N',
    ]);

    Medicine::create([
        'name' => 'Category Test Medicine',
        'category' => 'Fever',
    ]);

    $this->actingAs($doctor)
        ->get(route('doctor.prescriptions.create.patient', $patient->id))
        ->assertOk()
        ->assertSee('Medicine Category')
        ->assertSee('const medicineCatalog = [{"id":', false)
        ->assertSee('Category Test Medicine');
});
