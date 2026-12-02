<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\User;
use Carbon\Carbon;

class BookingCooldownService
{
    public function until(User $user): ?Carbon
    {
        $now = Carbon::now('Asia/Manila');
        $today = $now->copy()->startOfDay();
        $fifthCancellation = $this->fifthPatientCancellationOn($user, $today)
            ?? $this->fifthPatientCancellationOn($user, $today->copy()->subDay());

        if (! $fifthCancellation) {
            return null;
        }

        $cooldownUntil = $fifthCancellation->addMinutes(15);

        return $now->lessThan($cooldownUntil) ? $cooldownUntil : null;
    }

    private function fifthPatientCancellationOn(User $user, Carbon $day): ?Carbon
    {
        $startUtc = $day->copy()->startOfDay()->utc();
        $endUtc = $day->copy()->addDay()->startOfDay()->utc();
        $fifthCancellation = Appointment::where('user_id', $user->id)
            ->whereNotNull('patient_cancelled_at')
            ->where('patient_cancelled_at', '>=', $startUtc)
            ->where('patient_cancelled_at', '<', $endUtc)
            ->orderBy('patient_cancelled_at')
            ->skip(4)
            ->value('patient_cancelled_at');

        return $fifthCancellation
            ? Carbon::parse($fifthCancellation, 'UTC')->timezone('Asia/Manila')
            : null;
    }
}
