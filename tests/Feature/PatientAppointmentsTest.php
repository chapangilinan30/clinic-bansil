<?php

use App\Models\Appointment;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;

it('shows every active appointment status on the patient appointments page', function () {
    $patient = User::factory()->create(['role' => 'patient']);
    $doctor = User::factory()->create(['role' => 'doctor']);
    $statuses = [
        'pending',
        'booked',
        'confirmed',
        'checked-in',
        'called',
        'in_progress',
        'in-progress',
        'in-session',
    ];

    foreach ($statuses as $index => $status) {
        Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'doctor_name' => $doctor->name,
            'department' => 'General',
            'appointment_date' => now()->addDays($index + 1)->toDateString(),
            'appointment_time' => '10:00',
            'queue_number' => $index + 1,
            'patient_name' => "Patient for {$status}",
            'status' => $status,
        ]);
    }

    $response = $this->actingAs($patient)->get(route('patient.appointments'));

    $response->assertOk();
    foreach ([
        'Confirmed',
        'Waiting (checked in)',
        'Now serving',
        'In consultation',
    ] as $statusLabel) {
        $response->assertSee($statusLabel);
    }
});

it('renders the patient dashboard, appointments, and history pages', function () {
    $patient = User::factory()->create(['role' => 'patient']);
    $doctor = User::factory()->create(['role' => 'doctor']);

    Appointment::create([
        'user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctor->name,
        'department' => 'General',
        'appointment_date' => now()->addDay()->toDateString(),
        'appointment_time' => '10:00',
        'queue_number' => 1,
        'patient_name' => $patient->name,
        'status' => 'pending',
    ]);

    $this->actingAs($patient)
        ->get(route('patient.dashboard'))
        ->assertOk()
        ->assertSee('Book New Appointment')
        ->assertDontSee('Booking Locked');

    $this->get(route('patient.appointments'))
        ->assertOk()
        ->assertSee('Confirmed');

    $this->get(route('patient.history'))
        ->assertOk();
});

it('shows booking notes in the visit history when no separate reason is stored', function () {
    $patient = User::factory()->create(['role' => 'patient']);
    $doctor = User::factory()->create(['role' => 'doctor']);

    Appointment::create([
        'user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctor->name,
        'department' => 'General',
        'appointment_date' => now()->subDay()->toDateString(),
        'appointment_time' => '10:00',
        'queue_number' => 1,
        'patient_name' => $patient->name,
        'purpose' => 'Consultation',
        'notes' => 'Visit for seasonal allergies',
        'status' => 'completed',
    ]);

    $this->actingAs($patient)
        ->get(route('patient.history'))
        ->assertOk()
        ->assertSee('Visit for seasonal allergies');
});

it('shows prescriptions without appointments in the linked patient history', function () {
    $patientUser = User::factory()->create(['role' => 'patient']);
    $doctor = User::factory()->create(['role' => 'doctor']);
    $patient = Patient::create([
        'user_id' => $patientUser->id,
        'doctor_id' => $doctor->id,
        'first_name' => 'History',
        'last_name' => 'Patient',
        'birth_date' => '2018-01-01',
        'gender' => 'N',
    ]);
    $medicine = Medicine::create([
        'name' => 'History Test Medicine',
        'category' => 'Fever',
    ]);
    $prescription = Prescription::create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'diagnosis' => 'Seasonal fever',
    ]);
    PrescriptionItem::create([
        'prescription_id' => $prescription->id,
        'medicine_id' => $medicine->id,
        'dosage' => '1 tablet',
        'frequency' => 'Twice a day',
        'duration' => '5 days',
        'instructions' => 'After meals',
    ]);

    $this->actingAs($patientUser)
        ->get(route('patient.history'))
        ->assertOk()
        ->assertSee('Prescriptions')
        ->assertSee('Seasonal fever')
        ->assertSee('History Test Medicine')
        ->assertSee('1 tablet · Twice a day · 5 days · After meals');
});
