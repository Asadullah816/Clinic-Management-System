<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\PatientTreatment;
use App\Models\Payment;
use App\Models\Treatment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeletedPatientSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_patient_with_related_records_does_not_crash_any_page(): void
    {
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@clinic.test',
            'role' => User::ROLE_ADMIN,
            'password' => 'password',
        ]);

        $treatment = Treatment::create([
            'name' => 'Dental Crown',
            'price' => 15000,
            'duration' => 45,
            'status' => 'active',
        ]);

        $patient = Patient::create([
            'patient_number' => 'P-0001',
            'first_name' => 'Tariq',
            'last_name' => 'Mehmood',
            'gender' => 'male',
            'age' => 40,
            'phone' => '03001234567',
            'status' => 'active',
        ]);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $admin->id,
            'treatment_id' => $treatment->id,
            'appointment_date' => today()->toDateString(),
            'appointment_time' => '10:00',
            'status' => Appointment::STATUS_SCHEDULED,
            'created_by' => $admin->id,
        ]);

        PatientTreatment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $admin->id,
            'treatment_id' => $treatment->id,
            'procedure_name' => 'Dental Crown',
            'treatment_date' => today()->toDateString(),
            'price' => 15000,
            'discount' => 0,
            'total_amount' => 15000,
            'created_by' => $admin->id,
        ]);

        $invoice = Invoice::create([
            'patient_id' => $patient->id,
            'invoice_number' => 'INV-0001',
            'invoice_date' => today()->toDateString(),
            'subtotal' => 15000,
            'discount' => 0,
            'total_amount' => 15000,
            'paid_amount' => 5000,
            'due_amount' => 10000,
            'status' => Invoice::STATUS_PARTIAL,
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

        // Delete (soft-delete) the patient
        $this->actingAs($admin)->delete(route('patients.destroy', $patient))
            ->assertRedirect(route('patients.index'));

        $this->assertSoftDeleted('patients', ['id' => $patient->id]);

        // Visit every page that renders patient relationships — none should throw UrlGenerationException or 500
        foreach ([
            route('dashboard'),
            route('patients.index'),
            route('appointments.index'),
            route('appointments.show', $appointment),
            route('patient-treatments.index'),
            route('invoices.index'),
            route('invoices.show', $invoice),
            route('invoices.print', $invoice),
            route('payments.index'),
            route('payments.outstanding'),
            route('payments.print', $payment),
            route('reports.payments'),
        ] as $url) {
            $response = $this->actingAs($admin)->get($url);
            $response->assertOk();
        }
    }
}
