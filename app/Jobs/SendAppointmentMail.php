<?php

namespace App\Jobs;

use App\Mail\AppointmentUpdate;
use App\Models\Appointment;
use App\Models\TenantSetting;
use App\Services\Agenda\AppointmentMailImages;
use App\Services\Site\SiteProfile;
use App\Support\Tenancy\TenantAware;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Email al cliente con l'esito dell'appuntamento (confermato, rifiutato, annullato).
 * Lo stato dell'invio resta sull'appuntamento; un esito cambiato nel frattempo non viene inviato.
 */
class SendAppointmentMail implements ShouldQueue
{
    use Queueable, TenantAware;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public int $appointmentId, public string $kind)
    {
        $this->captureTenant();
    }

    public function handle(SiteProfile $profile, AppointmentMailImages $images): void
    {
        $a = Appointment::query()->find($this->appointmentId);
        if ($a === null || $a->status !== $this->kind || ! $a->email) {
            return;
        }
        $settings = TenantSetting::current();

        try {
            Mail::to($a->email)->send(new AppointmentUpdate($a, $this->kind, $profile->toArray(), $settings->email, $images->cover($a), $images->logo()));
            $a->forceFill(['customer_mail_status' => 'sent', 'customer_notified_at' => now(), 'customer_mail_error' => null])->save();
        } catch (Throwable $e) {
            report($e);
            $a->forceFill(['customer_mail_status' => 'failed', 'customer_mail_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            throw $e;
        }
    }
}
