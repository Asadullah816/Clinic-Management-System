<?php

namespace Tests\Feature;

use App\Models\ImplantBuyer;
use App\Models\ImplantSale;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClinicSettingsContactPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_clinic_settings_saves_cell_no_and_whatsapp_number_and_shows_on_receipts_and_prints(): void
    {
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@clinic.test',
            'role' => User::ROLE_ADMIN,
            'password' => 'password',
        ]);

        // 1. Settings page displays Cell No & WhatsApp Number fields
        $this->actingAs($admin)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Cell No')
            ->assertSee('WhatsApp Number');

        // 2. Saving settings persists cell_no and whatsapp_number
        $this->actingAs($admin)->put(route('settings.update'), [
            'clinic_name' => 'Dr Badshah Afsar',
            'address' => 'Peshawar Dental Care',
            'phone' => '091-5551234',
            'cell_no' => '0300-7778899',
            'whatsapp_number' => '0345-9998877',
            'email' => 'info@clinic.test',
            'currency' => 'PKR',
        ])->assertRedirect(route('settings.index'));

        $this->assertEquals('0300-7778899', Setting::get('cell_no'));
        $this->assertEquals('0345-9998877', Setting::get('whatsapp_number'));

        // 3. Create patient, invoice, payment & implant sale
        $patient = Patient::create([
            'patient_number' => 'P-0001',
            'first_name' => 'Ali',
            'last_name' => 'Khan',
            'gender' => 'male',
            'phone' => '03001112223',
            'status' => 'active',
        ]);

        $invoice = Invoice::create([
            'patient_id' => $patient->id,
            'invoice_number' => 'INV-0001',
            'invoice_date' => today()->toDateString(),
            'subtotal' => 5000,
            'discount' => 0,
            'total_amount' => 5000,
            'paid_amount' => 5000,
            'due_amount' => 0,
            'status' => Invoice::STATUS_PAID,
            'created_by' => $admin->id,
        ]);

        $payment = Payment::create([
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => today()->toDateString(),
            'amount' => 5000,
            'payment_method' => 'cash',
            'received_by' => $admin->id,
        ]);

        $buyer = ImplantBuyer::create([
            'doctor_name' => 'Dr. Salman',
            'clinic_hospital_name' => 'City Dental',
            'phone' => '03112223344',
            'status' => 'active',
        ]);

        $sale = ImplantSale::create([
            'sale_number' => 'IMP-0001',
            'implant_buyer_id' => $buyer->id,
            'sale_date' => today()->toDateString(),
            'subtotal' => 10000,
            'discount' => 0,
            'total_amount' => 10000,
            'paid_amount' => 10000,
            'due_amount' => 0,
            'payment_status' => 'paid',
            'created_by' => $admin->id,
        ]);

        // 4. Verify Invoice Print (POS + A4), Payment Receipt Print (POS + A4), and Implant Sale Print show Cell & WhatsApp
        foreach ([
            route('invoices.print', $invoice),
            route('invoices.print', ['invoice' => $invoice, 'format' => 'a4']),
            route('payments.print', $payment),
            route('payments.print', ['payment' => $payment, 'format' => 'a4']),
            route('implant-sales.print', $sale),
        ] as $printUrl) {
            $this->actingAs($admin)->get($printUrl)
                ->assertOk()
                ->assertSee('Ph: 091-5551234')
                ->assertSee('Cell: 0300-7778899')
                ->assertSee('WhatsApp: 0345-9998877');
        }
    }
}
