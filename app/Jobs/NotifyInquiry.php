<?php

namespace App\Jobs;

use App\Mail\InquiryReceived;
use App\Models\Inquiry;
use App\Models\TenantSetting;
use App\Support\Tenancy\TenantAware;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifica email al rivenditore. La richiesta è già salvata: un errore di invio non la perde,
 * viene registrato sulla richiesta e ritentato; una notifica già inviata non viene ripetuta.
 */
class NotifyInquiry implements ShouldQueue
{
    use Queueable, TenantAware;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public int $inquiryId)
    {
        $this->captureTenant();
    }

    public function handle(): void
    {
        $inquiry = Inquiry::query()->find($this->inquiryId);
        if ($inquiry === null || $inquiry->notification_status === 'sent') {
            return;
        }
        $settings = TenantSetting::current();
        if (! $settings->email) {
            $inquiry->forceFill(['notification_status' => 'skipped', 'notification_error' => 'Nessuna email del rivenditore nelle impostazioni.'])->save();

            return;
        }

        try {
            Mail::to($settings->email)->send(new InquiryReceived($inquiry, $settings->display_name ?: 'rivenditore', route('gestionale.inquiries.index')));
            $inquiry->forceFill(['notification_status' => 'sent', 'notified_at' => now(), 'notification_error' => null])->save();
        } catch (Throwable $e) {
            report($e);
            $inquiry->forceFill(['notification_status' => 'failed', 'notification_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            throw $e; // nuovo tentativo dalla coda
        }
    }
}
