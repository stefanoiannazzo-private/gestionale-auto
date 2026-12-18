<?php

namespace App\Jobs;

use App\Mail\AppointmentRequested;
use App\Models\Appointment;
use App\Models\TenantSetting;
use App\Services\Agenda\AppointmentMailImages;
use App\Services\Site\SiteProfile;
use App\Support\Tenancy\TenantAware;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Avviso email al rivenditore per una nuova richiesta di appuntamento (come NotifyInquiry). */
class NotifyAppointment implements ShouldQueue
{
    use Queueable, TenantAware;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public int $appointmentId)
    {
        $this->captureTenant();
    }

    public function handle(SiteProfile $profile, AppointmentMailImages $images): void
    {
        $a = Appointment::query()->find($this->appointmentId);
        if ($a === null || $a->notification_status === 'sent') {
            return;
        }
        $settings = TenantSetting::current();
        if (! $settings->email) {
            $a->forceFill(['notification_status' => 'skipped', 'notification_error' => 'Nessuna email del rivenditore nelle impostazioni.'])->save();

            return;
        }

        try {
            Mail::to($settings->email)->send(new AppointmentRequested(
                $a, $settings->display_name ?: 'rivenditore', route('gestionale.agenda.index'), $profile->toArray(), $images->cover($a), $images->logo(),
            ));
            $a->forceFill(['notification_status' => 'sent', 'notified_at' => now(), 'notification_error' => null])->save();
        } catch (Throwable $e) {
            report($e);
            $a->forceFill(['notification_status' => 'failed', 'notification_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            throw $e;
        }
    }
}
