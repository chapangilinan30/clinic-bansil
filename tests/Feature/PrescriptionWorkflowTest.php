<?php

use App\Models\Appointment;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;

function createPrescriptionAppointment(User $doctor, array $attributes = []): Appointment
{
    return Appointment::create(array_merge([
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctor->name,
        'department' => 'General',
        'appointment_date' => now()->toDateString(),
        'appointment_time' => '10:00',
        'queue_number' => 1,
        'patient_name' => 'Mary Jane Watson',
        'status' => 'pending',
        'is_walk_in' => false,
    ], $attributes));
}

function createPrescriptionPatient(User $doctor, array $attributes = []): Patient
{
    return Patient::create(array_merge([
        'doctor_id' => $doctor->id,
        'first_name' => 'Mary Jane',
        'last_name' => 'Watson',
        'birth_date' => '2000-01-01',
        'gender' => 'F',
    ], $attributes));
}

it('uses the account-linked patient and full name when prescribing from an appointment', function () {
    $doctor = User::factory()->create(['role' => 'doctor']);
    $patientUser = User::factory()->create(['role' => 'patient']);
    $patient = createPrescriptionPatient($doctor, ['user_id' => $patientUser->id]);
    $appointment = createPrescriptionAppointment($doctor, [
        'user_id' => $patientUser->id,
        'patient_name' => 'Mary Jane Watson',
    ]);
    $medicine = Medicine::create(['name' => 'Test Medicine', 'category' => 'Fever']);

    $this->actingAs($doctor)
        ->post(route('doctor.prescriptions.store_dashboard'), [
            'appointment_id' => $appointment->id,
            'diagnosis' => 'Test diagnosis',
            'medicine_id' => [$medicine->id],
            'dosage' => ['1 tablet'],
            'frequency' => ['Once a day'],
            'duration' => ['5 days'],
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('prescriptions', [
        'patient_id' => $patient->id,
        'appointment_id' => $appointment->id,
    ]);
    $this->assertDatabaseHas('appointments', [
        'id' => $appointment->id,
        'patient_id' => $patient->id,
        'status' => 'completed',
    ]);
    expect(Patient::where('user_id', $patientUser->id)->count())->toBe(1);
});

it('creates an unlinked walk-in patient without truncating the name', function () {
    $doctor = User::factory()->create(['role' => 'doctor']);
    $appointment = createPrescriptionAppointment($doctor, [
        'patient_name' => 'Mary Jane Watson',
        'is_walk_in' => true,
    ]);
    $medicine = Medicine::create(['name' => 'Walk-in Medicine', 'category' => 'Other']);

    $this->actingAs($doctor)
        ->post(route('doctor.prescriptions.store_dashboard'), [
            'appointment_id' => $appointment->id,
            'diagnosis' => 'Walk-in diagnosis',
            'medicine_id' => [$medicine->id],
            'dosage' => ['1 tablet'],
            'frequency' => ['Once a day'],
            'duration' => ['5 days'],
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('patients', [
        'doctor_id' => $doctor->id,
        'first_name' => 'Mary',
        'last_name' => 'Jane Watson',
    ]);
});

it('rejects dashboard prescriptions for another doctor appointment', function () {
    $doctor = User::factory()->create(['role' => 'doctor']);
    $otherDoctor = User::factory()->create(['role' => 'doctor']);
    $appointment = createPrescriptionAppointment($otherDoctor);
    $medicine = Medicine::create(['name' => 'Unauthorized Medicine', 'category' => 'Other']);

    $this->actingAs($doctor)
        ->post(route('doctor.prescriptions.store_dashboard'), [
            'appointment_id' => $appointment->id,
            'diagnosis' => 'Test diagnosis',
            'medicine_id' => [$medicine->id],
            'dosage' => ['1 tablet'],
            'frequency' => ['Once a day'],
            'duration' => ['5 days'],
        ])
        ->assertNotFound();

    expect(Prescription::count())->toBe(0);
});

it('rejects attaching a patient prescription to a different patient appointment', function () {
    $doctor = User::factory()->create(['role' => 'doctor']);
    $patient = createPrescriptionPatient($doctor);
    $otherPatient = createPrescriptionPatient($doctor, [
        'first_name' => 'Other',
        'last_name' => 'Patient',
    ]);
    $appointment = createPrescriptionAppointment($doctor, ['patient_id' => $otherPatient->id]);
    $medicine = Medicine::create(['name' => 'Mismatch Medicine', 'category' => 'Other']);

    $this->actingAs($doctor)
        ->post(route('doctor.prescriptions.store'), [
            'patient_id' => $patient->id,
            'appointment_id' => $appointment->id,
            'diagnosis' => 'Test diagnosis',
            'medicine_id' => [$medicine->id],
            'dosage' => ['1 tablet'],
            'frequency' => ['Once a day'],
            'duration' => ['5 days'],
        ])
        ->assertSessionHasErrors('appointment_id');

    expect(Prescription::count())->toBe(0);
    expect($appointment->fresh()->status)->toBe('pending');
});

it('shows a clear error instead of deleting a medicine used by a prescription', function () {
    $doctor = User::factory()->create(['role' => 'doctor']);
    $patient = createPrescriptionPatient($doctor);
    $medicine = Medicine::create(['name' => 'Prescribed Medicine', 'category' => 'Fever']);
    $prescription = Prescription::create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'diagnosis' => 'Test diagnosis',
    ]);
    PrescriptionItem::create([
        'prescription_id' => $prescription->id,
        'medicine_id' => $medicine->id,
        'dosage' => '1 tablet',
        'frequency' => 'Daily',
        'duration' => '5 days',
    ]);

    $this->actingAs($doctor)
        ->delete(route('doctor.medicines.destroy', $medicine->id))
        ->assertSessionHas('error');

    $this->assertDatabaseHas('medicines', ['id' => $medicine->id]);
});
