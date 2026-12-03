<?php

use App\Models\Appointment;
use App\Models\DoctorSchedule;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;

it('allows booking when an account has a legacy strike lock', function () {
    $patient = User::factory()->create(['role' => 'patient']);
    $patient->forceFill(['is_locked_from_booking' => true])->save();
    $doctor = User::factory()->create([
        'role' => 'doctor',
        'specialization' => 'General',
    ]);
    $patientProfile = Patient::create([
        'user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'first_name' => $patient->name,
        'last_name' => $patient->surname,
        'birth_date' => $patient->birthdate->toDateString(),
        'gender' => $patient->sex,
        'contact_number' => $patient->contact,
        'address' => $patient->address,
    ]);

    $this->actingAs($patient)
        ->get(route('patient.booking.step1'))
        ->assertOk();

    $this->withSession(['booking' => [
        'doctor_id' => $doctor->id,
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00',
        'patient_name' => $patient->name,
        'patient_email' => $patient->email,
        'patient_phone' => $patient->contact,
        'notes' => '',
    ]])
        ->post(route('patient.booking.store'))
        ->assertRedirect(route('patient.dashboard'))
        ->assertSessionHas('success', 'Appointment confirmed successfully!');

    $appointment = Appointment::where('user_id', $patient->id)->first();
    expect($appointment)->not->toBeNull()
        ->and($appointment->patient_id)->toBe($patientProfile->id)
        ->and($appointment->status)->toBe('confirmed')
        ->and($appointment->status_label)->toBe('Confirmed');
});

it('blocks only the doctor and date with an active appointment', function () {
    $patient = User::factory()->create(['role' => 'patient']);
    $doctor = User::factory()->create([
        'role' => 'doctor',
        'specialization' => 'General',
    ]);
    $otherDoctor = User::factory()->create([
        'role' => 'doctor',
        'specialization' => 'General',
    ]);
    Patient::create([
        'user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'first_name' => $patient->name,
        'last_name' => $patient->surname,
        'birth_date' => $patient->birthdate->toDateString(),
        'gender' => $patient->sex,
        'contact_number' => $patient->contact,
        'address' => $patient->address,
    ]);
    $bookedDate = now()->addDays(3)->toDateString();

    Appointment::create([
        'user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctor->name,
        'department' => 'General',
        'appointment_date' => $bookedDate,
        'appointment_time' => '10:00',
        'queue_number' => 1,
        'patient_name' => $patient->name,
        'status' => 'pending',
    ]);
    expect(Appointment::where('user_id', $patient->id)
        ->where('doctor_id', $doctor->id)
        ->whereDate('appointment_date', $bookedDate)
        ->whereIn('status', ['pending', 'booked', 'confirmed', 'checked-in', 'called', 'in_progress', 'in-progress', 'in-session'])
        ->exists())->toBeTrue();

    $this->actingAs($patient)
        ->get(route('patient.booking.step1'))
        ->assertOk();

    $this->withSession(['booking' => [
        'doctor_id' => $doctor->id,
        'date' => $bookedDate,
        'time' => '11:00',
        'patient_name' => $patient->name,
        'patient_email' => $patient->email,
        'patient_phone' => $patient->contact,
        'notes' => '',
    ]])
        ->post(route('patient.booking.store'))
        ->assertRedirect(route('patient.booking.step3'))
        ->assertSessionHas('error', 'You already have an active appointment with this doctor on this date. Please choose another date or doctor.');

    $this->withSession(['booking' => [
        'doctor_id' => $otherDoctor->id,
        'date' => $bookedDate,
        'time' => '10:00',
        'patient_name' => $patient->name,
        'patient_email' => $patient->email,
        'patient_phone' => $patient->contact,
        'notes' => '',
    ]])
        ->post(route('patient.booking.store'))
        ->assertRedirect(route('patient.dashboard'))
        ->assertSessionHas('success', 'Appointment confirmed successfully!');

    $this->withSession(['booking' => [
        'doctor_id' => $doctor->id,
        'date' => now()->addDays(4)->toDateString(),
        'time' => '11:00',
        'patient_name' => $patient->name,
        'patient_email' => $patient->email,
        'patient_phone' => $patient->contact,
        'notes' => '',
    ]])
        ->post(route('patient.booking.store'))
        ->assertRedirect(route('patient.dashboard'))
        ->assertSessionHas('success', 'Appointment confirmed successfully!');

    expect(Appointment::where('user_id', $patient->id)->count())->toBe(3);
});

it('hides an active doctor date but makes it selectable again when the appointment is completed', function () {
    $patient = User::factory()->create(['role' => 'patient']);
    $doctor = User::factory()->create([
        'role' => 'doctor',
        'specialization' => 'General',
    ]);
    $otherDoctor = User::factory()->create([
        'role' => 'doctor',
        'specialization' => 'General',
    ]);
    $bookedDate = Carbon::now('Asia/Manila')->addDays(3)->toDateString();

    foreach ([$doctor, $otherDoctor] as $scheduledDoctor) {
        DoctorSchedule::create([
            'doctor_id' => $scheduledDoctor->id,
            'day' => Carbon::parse($bookedDate)->format('l'),
            'date' => $bookedDate,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'slot_duration' => 30,
        ]);
    }

    $appointment = Appointment::create([
        'user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctor->name,
        'department' => 'General',
        'appointment_date' => $bookedDate,
        'appointment_time' => '10:00',
        'queue_number' => 1,
        'patient_name' => $patient->name,
        'status' => 'pending',
    ]);

    $this->actingAs($patient)
        ->get("/patient/get-dates/{$doctor->id}")
        ->assertOk()
        ->assertJsonMissing([$bookedDate]);

    $this->get("/patient/get-dates/{$otherDoctor->id}")
        ->assertOk()
        ->assertJsonFragment([$bookedDate]);

    $appointment->update(['status' => 'completed']);

    $this->get("/patient/get-dates/{$doctor->id}")
        ->assertOk()
        ->assertJsonFragment([$bookedDate]);
});

it('applies a 15 minute booking cooldown after five patient cancellations in one day', function () {
    $patient = User::factory()->create(['role' => 'patient']);
    $doctor = User::factory()->create([
        'role' => 'doctor',
        'specialization' => 'General',
    ]);
    Patient::create([
        'user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'first_name' => $patient->name,
        'last_name' => $patient->surname,
        'birth_date' => $patient->birthdate->toDateString(),
        'gender' => $patient->sex,
        'contact_number' => $patient->contact,
        'address' => $patient->address,
    ]);

    $this->actingAs($patient);

    for ($i = 1; $i <= 5; $i++) {
        $appointment = Appointment::create([
            'user_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'doctor_name' => $doctor->name,
            'department' => 'General',
            'appointment_date' => now()->addDays($i)->toDateString(),
            'appointment_time' => '10:00',
            'queue_number' => $i,
            'patient_name' => $patient->name,
            'status' => 'pending',
        ]);

        $this->patch(route('patient.appointments.cancel', $appointment->id), [
            'cancel_reason' => 'Test cancellation',
        ])->assertSessionHas('success', 'Appointment cancelled successfully.');
    }

    $this->get(route('patient.booking.step1'))
        ->assertRedirect(route('patient.dashboard'))
        ->assertSessionHas('error', fn ($message) => str_contains($message, 'booking cooldown is active'));

    $this->get(route('patient.dashboard'))
        ->assertOk()
        ->assertSee('Booking temporarily paused')
        ->assertSee('You reached 5 cancellations today.');

    $this->travel(16)->minutes();

    $this->get(route('patient.booking.step1'))->assertOk();
    $this->get(route('patient.dashboard'))
        ->assertOk()
        ->assertDontSee('Booking temporarily paused');
});

it('can create the appointment from confirmation fields if the booking session is missing', function () {
    $patient = User::factory()->create(['role' => 'patient']);
    $doctor = User::factory()->create([
        'role' => 'doctor',
        'specialization' => 'General',
    ]);

    Patient::create([
        'user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'first_name' => $patient->name,
        'last_name' => $patient->surname,
        'birth_date' => $patient->birthdate->toDateString(),
        'gender' => $patient->sex,
        'contact_number' => $patient->contact,
        'address' => $patient->address,
    ]);

    $this->actingAs($patient)
        ->post(route('patient.booking.store'), [
            'doctor_id' => $doctor->id,
            'department' => 'General',
            'selected_date' => now()->addDay()->toDateString(),
            'selected_time' => '10:00',
            'patient_name' => $patient->name,
            'patient_email' => $patient->email,
            'patient_phone' => $patient->contact,
            'notes' => 'Confirmation session fallback',
        ])
        ->assertRedirect(route('patient.dashboard'))
        ->assertSessionHas('success', 'Appointment confirmed successfully!');

    expect(Appointment::where('user_id', $patient->id)->first()->notes)
        ->toBe('Confirmation session fallback');
});
