<?php

namespace App\Support\Alerts\Colleagues;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * CONCRETE COLLEAGUE: la marca «requiere revisión» del expediente.
 *
 * Es el colega más simple, y eso es justamente lo que muestra el patrón: no
 * sabe nada de lecturas, de fármacos ni de alertas. Pone y quita una marca
 * cuando el mediador se lo indica.
 */
final class RecordFlagger extends AlertColleague
{
    public function flag(int $patientId, string $reason): void
    {
        User::whereKey($patientId)->update([
            'review_required_at' => Carbon::now(),
            'review_reason' => mb_substr($reason, 0, 250),
        ]);
    }

    public function clear(int $patientId): void
    {
        User::whereKey($patientId)->update([
            'review_required_at' => null,
            'review_reason' => null,
        ]);
    }
}
