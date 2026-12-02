<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Patient;
use App\Models\Medicine;
use App\Models\Appointment;
use Illuminate\Validation\ValidationException;

class PrescriptionController extends Controller
{
    // Step 1: Select Patient (with search)
    public function create(Request $request)
    {
        $search = $request->search;

        $patients = Patient::where('doctor_id', auth()->id())
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                      ->orWhere('last_name', 'like', "%{$search}%")
                      ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$search}%"]);
                });
            })
            ->orderBy('first_name')
            ->get();

        return view('doctor.prescriptions.create', compact('patients', 'search'));
    }

    // Step 2: Create Prescription for Specific Patient
    public function createForPatient(Request $request, $id)
    {
        $patient = Patient::where('doctor_id', auth()->id())
            ->findOrFail($id);

        $medicines = Medicine::orderBy('category')
            ->orderBy('name')
            ->get();

        $appointment = null;
        if ($request->filled('appointment')) {
            $appointment = Appointment::where('doctor_id', auth()->id())
                ->where(function ($query) use ($patient) {
                    $query->where('patient_id', $patient->id);
                    if ($patient->user_id) {
                        $query->orWhere('user_id', $patient->user_id);
                    }
                })
                ->findOrFail($request->appointment);
        }

        return view('doctor.prescriptions.create_patient', compact(
            'patient',
            'medicines',
            'appointment'
        ));
    }

    // Store Prescription (Sidebar)
    public function store(Request $request)
    {
        $request->validate([
            'patient_id'            => 'required|exists:patients,id',
            'appointment_id'        => 'nullable|exists:appointments,id',
            'diagnosis'             => 'required|string|max:1000',
            'next_appointment_date' => 'nullable|date',
            'medicine_id'           => 'required|array|min:1',
            'medicine_id.*'         => 'required|exists:medicines,id',
            'dosage.*'              => 'required|string|max:255',
            'frequency.*'           => 'required|string|max:255',
            'duration.*'            => 'required|string|max:255',
            'instructions.*'        => 'nullable|string|max:500',
        ]);

        $patient = Patient::where('doctor_id', auth()->id())
            ->findOrFail($request->patient_id);

        $appointment = null;
        if ($request->filled('appointment_id')) {
            $appointment = Appointment::where('doctor_id', auth()->id())
                ->findOrFail($request->appointment_id);

            if ($appointment->patient_id && (int) $appointment->patient_id !== (int) $patient->id) {
                throw ValidationException::withMessages([
                    'appointment_id' => 'The selected appointment is not linked to this patient.',
                ]);
            }

            if ($appointment->user_id && $patient->user_id
                && (int) $appointment->user_id !== (int) $patient->user_id) {
                throw ValidationException::withMessages([
                    'appointment_id' => 'The selected appointment is not linked to this patient.',
                ]);
            }

            if ($appointment->user_id && !$patient->user_id) {
                $patient->user_id = $appointment->user_id;
                $patient->save();
            }

            $appointment->patient_id = $patient->id;
            $appointment->save();
        }

        return $this->savePrescription($request, $patient, $appointment);
    }

    // Store Prescription from Dashboard
    public function storeDashboard(Request $request)
    {
        $request->validate([
            'appointment_id'        => 'required|exists:appointments,id',
            'diagnosis'             => 'required|string|max:1000',
            'next_appointment_date' => 'nullable|date',
            'medicine_id'           => 'required|array|min:1',
            'medicine_id.*'         => 'required|exists:medicines,id',
            'dosage.*'              => 'required|string|max:255',
            'frequency.*'           => 'required|string|max:255',
            'duration.*'            => 'required|string|max:255',
            'instructions.*'        => 'nullable|string|max:500',
        ]);

        $appointment = Appointment::where('doctor_id', auth()->id())
            ->findOrFail($request->appointment_id);

        $patient = null;
        if ($appointment->user_id) {
            $patient = Patient::where('doctor_id', auth()->id())
                ->where('user_id', $appointment->user_id)
                ->first();

            if (!$patient) {
                $patient = Patient::whereNull('doctor_id')
                    ->where('user_id', $appointment->user_id)
                    ->first();

                if ($patient) {
                    $patient->doctor_id = auth()->id();
                    $patient->save();
                }
            }
        }

        if (!$patient && $appointment->patient_id) {
            $patient = Patient::findOrFail($appointment->patient_id);

            if ($patient->doctor_id && (int) $patient->doctor_id !== (int) auth()->id()) {
                abort(404);
            }

            if ($appointment->user_id && $patient->user_id
                && (int) $appointment->user_id !== (int) $patient->user_id) {
                abort(404);
            }

            if (!$patient->doctor_id) {
                $patient->doctor_id = auth()->id();
                $patient->save();
            }

            if ($appointment->user_id && !$patient->user_id) {
                $patient->user_id = $appointment->user_id;
                $patient->save();
            }
        }

        if (!$patient) {
            [$firstName, $lastName] = array_pad(
                explode(' ', trim($appointment->patient_name ?? ''), 2),
                2,
                ''
            );
            $patient = Patient::create([
                'doctor_id'      => auth()->id(),
                'user_id'        => $appointment->user_id,
                'first_name'     => $firstName ?: 'Unknown',
                'last_name'      => $lastName,
                'birth_date'     => now()->subYears(5),
                'gender'         => 'N',
                'contact_number' => $appointment->patient_phone ?? '',
                'address'        => '',
            ]);
        }

        $appointment->patient_id = $patient->id;
        $appointment->save();

        return $this->savePrescription($request, $patient, $appointment);
    }

    // Shared method to save prescription + items
    protected function savePrescription(Request $request, Patient $patient, ?Appointment $appointment = null)
    {
        DB::beginTransaction();

        try {
            $prescription = Prescription::create([
                'patient_id'            => $patient->id,
                'doctor_id'             => auth()->id(),
                'diagnosis'             => $request->diagnosis,
                'next_appointment_date' => $request->next_appointment_date,
                'appointment_id'        => $appointment?->id,
            ]);

            foreach ($request->medicine_id as $index => $medicineId) {
                PrescriptionItem::create([
                    'prescription_id' => $prescription->id,
                    'medicine_id'     => $medicineId,
                    'dosage'          => $request->dosage[$index] ?? null,
                    'frequency'       => $request->frequency[$index] ?? null,
                    'duration'        => $request->duration[$index] ?? null,
                    'instructions'    => $request->instructions[$index] ?? null,
                ]);
            }

            // Auto mark appointment completed
            if ($appointment) {
                $appointment->status = 'completed';
                $appointment->save();
            }

            DB::commit();

            return redirect()
                ->route('doctor.prescriptions.print', $prescription->id)
                ->with('success', 'Prescription saved successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()
                ->with('error', 'Failed to save prescription. ' . $e->getMessage())
                ->withInput();
        }
    }

    // Show prescription
    public function show(Prescription $prescription)
    {
        return $this->print($prescription);
    }

    // Printable view
    public function print(Prescription $prescription)
    {
        if ($prescription->doctor_id !== auth()->id()) {
            abort(403);
        }

        $prescription->load([
            'patient',
            'items.medicine'
        ]);

        return view('doctor.prescriptions.print', compact('prescription'));
    }
}