<?php

namespace Tests\Feature\Site;

use App\Enums\UserRole;
use App\Mail\AppointmentRequested;
use App\Mail\AppointmentUpdate;
use App\Models\Appointment;
use App\Models\AvailabilityRule;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Agenda: fasce orarie e chiusure decidono gli orari proposti dal sito; una richiesta occupa
 * l'orario finché il rivenditore non conferma (email al cliente) o rifiuta (orario di nuovo libero).
 */
class AgendaTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        // Lunedì 4 gennaio 2027, ore 8:00 a Roma.
        Carbon::setTestNow(Carbon::parse('2027-01-04 08:00', 'Europe/Rome'));
        $this->alfa = $this->makeTenant('alfa');
        $this->admin = $this->makeUser($this->alfa, UserRole::Admin, 'admin@alfa.test');
        $this->loginTenantUser($this->admin);
        $this->inAlfa(fn () => TenantSetting::current()->fill(['email' => 'info@alfa.test', 'display_name' => 'Garage Alfa', 'phone' => '011 1234567'])->save());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function site(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, $path);
    }

    private function gest(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, '/gestionale'.$path);
    }

    private function inAlfa(\Closure $fn): mixed
    {
        return app(TenantContext::class)->run($this->alfa, $fn);
    }

    private function vehicle(): int
    {
        $this->post($this->gest('/veicoli'), [
            'type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'title' => 'Fiat Panda di prova', 'registration_year' => 2019, 'mileage_km' => 48000,
            'fuel' => 'petrol', 'base_price' => '8.000', 'public_description' => 'Descrizione pubblica.',
        ])->assertSessionHasNoErrors();
        $id = (int) DB::table('stock_entries')->max('id');
        $this->post($this->gest("/veicoli/{$id}/foto"), ['photo' => UploadedFile::fake()->image('foto.jpg', 800, 600)])->assertSessionHasNoErrors();
        $this->post($this->gest("/veicoli/{$id}/pronta"))->assertSessionHas('status');
        $this->post($this->gest("/veicoli/{$id}/canali"), ['channel' => 'site', 'price_mode' => 'base'])->assertSessionHas('status');

        return $id;
    }

    /** Dal lunedì al venerdì 9:00–12:00, appuntamenti da 30 minuti, preavviso 12 ore. */
    private function openWeekdays(): void
    {
        $rules = [];
        foreach (range(1, 5) as $d) {
            $rules[] = ['weekday' => $d, 'start_time' => '09:00', 'end_time' => '12:00'];
        }
        $this->put($this->gest('/agenda/disponibilita'), [
            'appointments_enabled' => true, 'appointment_slot_minutes' => 30, 'appointment_min_notice_hours' => 12, 'appointment_days_ahead' => 14, 'rules' => $rules,
        ])->assertSessionHasNoErrors();
    }

    private function booking(int $vehicle, array $over = []): array
    {
        return array_replace([
            'slot' => '2027-01-05 09:00', 'name' => 'Luca D\'Angelo', 'email' => 'luca@esempio.test', 'phone' => '333 1234567', 'notes' => 'Vorrei provarla.',
            'privacy' => '1', 'vehicle_id' => $vehicle, 'submission_key' => (string) Str::uuid(), 'started_at' => encrypt(now()->timestamp - 10), 'website' => '',
        ], $over);
    }

    public function test_vehicle_page_offers_free_slots_only_when_availability_is_set(): void
    {
        $id = $this->vehicle();
        $url = $this->site("/veicoli/{$id}-fiat-panda-di-prova");
        $this->get($url)->assertOk()->assertSee('Contattaci')->assertDontSee('Fissa un appuntamento');

        $this->openWeekdays();
        $this->get($url)->assertOk()
            ->assertSee('Fissa un appuntamento')
            ->assertDontSee('value="2027-01-04 09:00"', false) // oggi: preavviso di 12 ore non rispettato
            ->assertSee('value="2027-01-05 09:00"', false)
            ->assertSee('value="2027-01-05 11:30"', false)
            ->assertDontSee('value="2027-01-05 12:00"', false) // la fascia finisce alle 12
            ->assertDontSee('value="2027-01-09 09:00"', false); // sabato chiuso

        // Prenotazioni sospese: la scheda non propone più gli appuntamenti.
        $this->inAlfa(fn () => TenantSetting::current()->forceFill(['appointments_enabled' => false])->save());
        $this->get($url)->assertOk()->assertDontSee('Fissa un appuntamento');
    }

    public function test_customer_requests_a_slot_and_the_dealer_is_notified(): void
    {
        Mail::fake();
        $id = $this->vehicle();
        $this->openWeekdays();

        $data = $this->booking($id);
        $this->post($this->site('/appuntamenti'), $data)->assertRedirect()->assertSessionHas('appointment_sent', 'martedì 5 gennaio 2027 alle 09:00');
        $this->post($this->site('/appuntamenti'), $data)->assertRedirect(); // doppio invio: nessun doppione

        $rows = $this->inAlfa(fn () => Appointment::query()->get());
        $this->assertCount(1, $rows);
        $a = $rows[0];
        $this->assertSame('requested', $a->status);
        $this->assertSame($id, $a->stock_entry_id);
        $this->assertSame('Fiat Panda di prova', $a->vehicle_title);
        $this->assertSame('09:30', $a->endHm());
        $this->assertSame('sent', $a->notification_status);
        Mail::assertSent(AppointmentRequested::class, fn ($m) => $m->hasTo('info@alfa.test') && $m->hasReplyTo('luca@esempio.test'));
        Mail::assertNotSent(AppointmentUpdate::class); // al cliente si scrive solo dopo la decisione

        // L'orario non è più proposto e non si può prendere due volte.
        $this->get($this->site('/')); // consuma il messaggio di conferma mostrato dopo l'invio
        $this->get($this->site("/veicoli/{$id}-fiat-panda-di-prova"))->assertDontSee('value="2027-01-05 09:00"', false)->assertSee('value="2027-01-05 09:30"', false);
        $this->post($this->site('/appuntamenti'), $this->booking($id, ['email' => 'altro@esempio.test']))->assertSessionHasErrors('slot', null, 'appointment');
        // Orario mai offerto (fuori fascia).
        $this->post($this->site('/appuntamenti'), $this->booking($id, ['slot' => '2027-01-05 15:00']))->assertSessionHasErrors('slot', null, 'appointment');
        $this->assertSame(1, $this->inAlfa(fn () => Appointment::query()->count()));
    }

    public function test_booking_validation_and_antispam(): void
    {
        $id = $this->vehicle();
        $this->openWeekdays();
        $this->post($this->site('/appuntamenti'), $this->booking($id, ['email' => null, 'privacy' => null, 'slot' => null]))
            ->assertSessionHasErrors(['email', 'privacy', 'slot'], null, 'appointment');
        $this->post($this->site('/appuntamenti'), $this->booking($id, ['website' => 'http://spam.test']))->assertSessionHas('appointment_sent');
        $this->post($this->site('/appuntamenti'), $this->booking($id, ['started_at' => encrypt(now()->timestamp)]))->assertSessionHas('appointment_sent');
        $this->assertSame(0, $this->inAlfa(fn () => Appointment::query()->count()));
    }

    public function test_dealer_confirms_and_the_customer_gets_the_email_with_calendar_invite(): void
    {
        Mail::fake();
        $id = $this->vehicle();
        $this->openWeekdays();
        $this->post($this->site('/appuntamenti'), $this->booking($id))->assertSessionHas('appointment_sent');
        $a = $this->inAlfa(fn () => Appointment::query()->firstOrFail());

        $this->get($this->gest('/agenda?vista=da-confermare'))->assertOk()->assertInertia(fn ($page) => $page->component('Gestionale/Agenda/Index')
            ->where('view', 'da-confermare')->where('counts.toConfirm', 1)
            ->where('appointments.data.0.name', 'Luca D\'Angelo')->where('appointments.data.0.vehicle_id', $id)->where('appointments.data.0.start', '09:00'));

        $this->post($this->gest("/agenda/{$a->id}/conferma"))->assertSessionHas('status');
        $a->refresh();
        $this->assertSame('confirmed', $a->status);
        $this->assertSame($this->admin->id, $a->decided_by);
        $this->assertSame('sent', $a->customer_mail_status);
        Mail::assertSent(AppointmentUpdate::class, function (AppointmentUpdate $m) {
            // Testo semplice: niente &#039;. HTML: dati con escape, bottoni Maps e Google Calendar.
            $m->assertSeeInText('martedì 5 gennaio 2027 alle 09:00')->assertSeeInText('Fiat Panda di prova')->assertSeeInText('Luca D\'Angelo', false);
            $m->assertSeeInHtml('Martedì 5 gennaio 2027')->assertSeeInHtml('Luca D&#039;Angelo', false)
                ->assertSeeInHtml('dates=20270105T080000Z%2F20270105T083000Z', false);

            return $m->hasTo('luca@esempio.test') && $m->kind === 'confirmed' && $m->hasReplyTo('info@alfa.test')
                && str_contains($m->ics(), 'DTSTART:20270105T080000Z') && count($m->attachments()) === 1;
        });
        $this->assertDatabaseHas('audit_logs', ['action' => 'appointment.confirmed']);

        // Già confermato: una seconda conferma non manda altre email.
        $this->post($this->gest("/agenda/{$a->id}/conferma"))->assertSessionHasErrors('status');
        Mail::assertSent(AppointmentUpdate::class, 1);
    }

    public function test_declining_frees_the_slot_and_tells_the_customer(): void
    {
        Mail::fake();
        $id = $this->vehicle();
        $this->openWeekdays();
        $this->post($this->site('/appuntamenti'), $this->booking($id))->assertSessionHas('appointment_sent');
        $a = $this->inAlfa(fn () => Appointment::query()->firstOrFail());

        $this->post($this->gest("/agenda/{$a->id}/rifiuta"), ['message' => 'Possiamo vederci mercoledì alle 10?'])->assertSessionHas('status');
        $this->assertSame('declined', $a->refresh()->status);
        $this->get($this->site('/'));
        Mail::assertSent(AppointmentUpdate::class, fn (AppointmentUpdate $m) => $m->kind === 'declined' && str_contains($m->render(), 'mercoledì alle 10') && $m->attachments() === []);
        $this->get($this->site("/veicoli/{$id}-fiat-panda-di-prova"))->assertSee('value="2027-01-05 09:00"', false);
    }

    public function test_customer_mail_failure_is_recorded_and_can_be_resent(): void
    {
        $id = $this->vehicle();
        $this->openWeekdays();
        Mail::fake();
        $this->post($this->site('/appuntamenti'), $this->booking($id))->assertSessionHas('appointment_sent');
        $a = $this->inAlfa(fn () => Appointment::query()->firstOrFail());

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP non raggiungibile'));
        $this->post($this->gest("/agenda/{$a->id}/conferma"))->assertSessionHas('status');
        $this->assertSame('confirmed', $a->refresh()->status); // la conferma resta salvata
        $this->assertSame('failed', $a->customer_mail_status);
        $this->get($this->gest('/agenda?vista=in-programma'))->assertInertia(fn ($page) => $page->where('appointments.data.0.customer_mail_failed', true));
    }

    public function test_closures_and_manual_appointments_take_slots_off_the_site(): void
    {
        Mail::fake();
        $id = $this->vehicle();
        $this->openWeekdays();
        $this->post($this->gest('/agenda/chiusure'), ['starts_on' => '2027-01-05', 'ends_on' => '2027-01-06', 'note' => 'Fiera'])->assertSessionHas('status');
        $this->post($this->gest('/agenda'), ['date' => '2027-01-07', 'start_time' => '09:00', 'end_time' => '10:00', 'name' => 'Cliente al telefono', 'vehicle_id' => $id, 'send_mail' => false])
            ->assertSessionHasNoErrors();

        $this->get($this->site('/'));
        $page = $this->get($this->site("/veicoli/{$id}-fiat-panda-di-prova"))->assertOk();
        $page->assertDontSee('value="2027-01-05 09:00"', false)->assertDontSee('value="2027-01-06 10:00"', false)
            ->assertDontSee('value="2027-01-07 09:00"', false)->assertDontSee('value="2027-01-07 09:30"', false)
            ->assertSee('value="2027-01-07 10:00"', false);

        // Sovrapposto a quello già inserito.
        $this->post($this->gest('/agenda'), ['date' => '2027-01-07', 'start_time' => '09:30', 'end_time' => '10:30', 'name' => 'Altro'])->assertSessionHasErrors('start_time');
        Mail::assertNothingSent();
    }

    public function test_availability_rules_are_validated_and_reserved_to_admins(): void
    {
        $this->put($this->gest('/agenda/disponibilita'), [
            'appointments_enabled' => true, 'appointment_slot_minutes' => 30, 'appointment_min_notice_hours' => 2, 'appointment_days_ahead' => 30,
            'rules' => [
                ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00'],
                ['weekday' => 1, 'start_time' => '11:00', 'end_time' => '13:00'],
                ['weekday' => 2, 'start_time' => '15:00', 'end_time' => '14:00'],
            ],
        ])->assertSessionHasErrors(['rules.1.start_time', 'rules.2.end_time']);
        $this->assertSame(0, $this->inAlfa(fn () => AvailabilityRule::query()->count()));

        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator);
        $this->get($this->gest('/agenda?vista=disponibilita'))->assertOk()->assertInertia(fn ($page) => $page->where('canEditAvailability', false));
        $this->put($this->gest('/agenda/disponibilita'), ['appointments_enabled' => true, 'appointment_slot_minutes' => 30, 'appointment_min_notice_hours' => 2, 'appointment_days_ahead' => 30, 'rules' => []])
            ->assertForbidden();
    }

    public function test_agenda_is_isolated_between_tenants(): void
    {
        Mail::fake();
        $id = $this->vehicle();
        $this->openWeekdays();
        $this->post($this->site('/appuntamenti'), $this->booking($id))->assertSessionHas('appointment_sent');
        $a = $this->inAlfa(fn () => Appointment::query()->firstOrFail());

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->get($this->tenantUrl($beta, '/gestionale/agenda?vista=da-confermare'))->assertOk()->assertInertia(fn ($page) => $page->where('counts.toConfirm', 0)->where('appointments.data', []));
        $this->get($this->tenantUrl($beta, '/gestionale/agenda?modo=settimana&data=2027-01-05'))->assertOk()->assertInertia(fn ($page) => $page->where('calendar.events', []));
        $this->post($this->tenantUrl($beta, "/gestionale/agenda/{$a->id}/conferma"))->assertNotFound();
        $this->assertSame('requested', $a->refresh()->status);
    }

    public function test_calendar_shows_day_week_and_month_with_free_hours(): void
    {
        Mail::fake();
        $id = $this->vehicle();
        $this->openWeekdays();
        $this->post($this->site('/appuntamenti'), $this->booking($id, ['slot' => '2027-01-06 10:00']))->assertSessionHas('appointment_sent');
        $this->post($this->gest('/agenda/chiusure'), ['starts_on' => '2027-01-07', 'note' => 'Fiera'])->assertSessionHas('status');

        $this->get($this->gest('/agenda'))->assertOk()->assertInertia(fn ($page) => $page->where('view', 'calendario')
            ->where('calendar.mode', 'settimana')->where('calendar.from', '2027-01-04')->where('calendar.to', '2027-01-10')
            ->where('calendar.title', '4–10 gennaio 2027')->where('calendar.prev', '2026-12-28')->where('calendar.next', '2027-01-11')
            ->has('calendar.events', 1)->where('calendar.events.0.start', '10:00')->where('calendar.events.0.vehicle_id', $id)->where('calendar.events.0.status', 'requested')
            ->has('calendar.rules', 5)->where('calendar.closures.0.note', 'Fiera')->where('calendar.min_hour', 8)->where('calendar.max_hour', 19));

        $this->get($this->gest('/agenda?vista=calendario&modo=giorno&data=2027-01-05'))->assertInertia(fn ($page) => $page
            ->where('calendar.from', '2027-01-05')->where('calendar.title', 'Martedì 5 gennaio 2027')->has('calendar.events', 0));
        $this->get($this->gest('/agenda?vista=calendario&modo=mese&data=2027-01-20'))->assertInertia(fn ($page) => $page
            ->where('calendar.from', '2026-12-28')->where('calendar.to', '2027-01-31')->where('calendar.title', 'Gennaio 2027')->has('calendar.events', 1));
        $this->get($this->gest('/agenda?vista=calendario&modo=mese&data=sbagliata'))->assertOk()->assertInertia(fn ($page) => $page->where('calendar.anchor', '2027-01-04'));

        // Clic su uno spazio del calendario: appuntamento a mano, si resta sul calendario.
        $this->from($this->gest('/agenda?vista=calendario&modo=giorno&data=2027-01-05'))
            ->post($this->gest('/agenda'), ['date' => '2027-01-05', 'start_time' => '16:00', 'end_time' => '16:30', 'name' => 'Visita fuori orario'])
            ->assertRedirect($this->gest('/agenda?vista=calendario&modo=giorno&data=2027-01-05'));
    }
}
