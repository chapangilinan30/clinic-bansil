<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Appointment;
use Carbon\Carbon;

class DoctorDashboardController extends Controller
{
    public function index()
    {
        $doctorId = auth()->id();
        $today = Carbon::today('Asia/Manila')->toDateString();

        // Total appointments scheduled for today
        $totalAppointmentsToday = Appointment::where('doctor_id', $doctorId)
            ->whereDate('appointment_date', $today)
            ->count();

        // Confirmed appointments waiting in the queue
        $patientsInQueue = Appointment::where('doctor_id', $doctorId)
            ->whereIn('status', ['pending', 'booked', 'confirmed', 'checked-in'])
            ->count();

        // Completed today (by status updated today)
        $completedToday = Appointment::where('doctor_id', $doctorId)
            ->where('status', 'completed')
            ->whereDate('updated_at', $today)
            ->count();

        // Ongoing consultations (in_progress)
        $ongoingConsultations = Appointment::where('doctor_id', $doctorId)
            ->where('status', 'in_progress')
            ->count();

        // Appointments table for today
       $today = Carbon::today('Asia/Manila')->toDateString();

       $todaysAppointments = Appointment::where('doctor_id', $doctorId)
            ->whereDate('appointment_date', $today)
            ->orderBy('appointment_time')
            ->get();

        return view('doctor.dashboard', compact(
            'totalAppointmentsToday',
            'patientsInQueue',
            'completedToday',
            'ongoingConsultations',
            'todaysAppointments'
        ));
    }
}