<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\PatientTreatment;
use App\Models\RolePermission;
use App\Models\Treatment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgePermissionsAndGlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $doctor;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        RolePermission::flushCache();

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@clinic.test',
            'role' => User::ROLE_ADMIN,
            'password' => 'password',
        ]);

        $this->doctor = User::create([
            'name' => 'Dr. Tariq Khan',
            'email' => 'doctor@clinic.test',
            'role' => User::ROLE_DOCTOR,
            'password' => 'password',
        ]);

        $this->staff = User::create([
            'name' => 'Clinic Staff',
            'email' => 'staff@clinic.test',
            'role' => User::ROLE_STAFF,
            'password' => 'password',
        ]);
    }

    public function test_patient_create_and_edit_uses_age_and_auto_calculates_date_of_birth(): void
    {
        $createPage = $this->actingAs($this->admin)->get(route('patients.create'));
        $createPage->assertOk();
        $createPage->assertSee('Age (Years)');
        $createPage->assertDontSee('name="date_of_birth"', false);

        // Create patient using age only
        $response = $this->actingAs($this->admin)->post(route('patients.store'), [
            'first_name' => 'Ayesha',
            'last_name' => 'Siddiqui',
            'gender' => 'female',
            'age' => 29,
            'phone' => '03001112233',
            'email' => 'ayesha@example.com',
            'status' => 'active',
        ]);

        $patient = Patient::where('phone', '03001112233')->firstOrFail();
        $response->assertRedirect(route('patients.show', $patient));

        $this->assertEquals(29, $patient->age);
        $this->assertNotNull($patient->date_of_birth);
        $this->assertEquals(29, $patient->date_of_birth->age);
        $this->assertEquals(29, $patient->display_age);

        // Update patient age to 34
        $updateResponse = $this->actingAs($this->admin)->put(route('patients.update', $patient), [
            'first_name' => 'Ayesha',
            'last_name' => 'Siddiqui',
            'gender' => 'female',
            'age' => 34,
            'phone' => '03001112233',
            'email' => 'ayesha@example.com',
            'status' => 'active',
        ]);

        $updateResponse->assertRedirect(route('patients.show', $patient));
        $patient->refresh();
        $this->assertEquals(34, $patient->age);
        $this->assertEquals(34, $patient->date_of_birth->age);

        // Infant age = 0 works cleanly
        $this->actingAs($this->admin)->put(route('patients.update', $patient), [
            'first_name' => 'Baby',
            'last_name' => 'Siddiqui',
            'gender' => 'female',
            'age' => 0,
            'phone' => '03001112233',
            'status' => 'active',
        ])->assertRedirect(route('patients.show', $patient));

        $patient->refresh();
        $this->assertSame(0, $patient->age);
        $this->assertSame(0, $patient->display_age);
    }

    public function test_role_permissions_checkbox_matrix_controls_route_and_ui_access(): void
    {
        // Initially staff cannot view reports, but can manage appointments
        $this->actingAs($this->staff)->get(route('reports.financial'))->assertStatus(403);
        $this->actingAs($this->staff)->get(route('appointments.index'))->assertOk();

        // Admin views checkbox permissions matrix
        $rolesPage = $this->actingAs($this->admin)->get(route('users.roles'));
        $rolesPage->assertOk();
        $rolesPage->assertSee('Save Permissions');
        $rolesPage->assertSee('type="checkbox"', false);

        // Admin grants reports.view and revokes appointments.manage for staff
        $updateResponse = $this->actingAs($this->admin)->put(route('users.roles.update'), [
            'permissions' => [
                User::ROLE_DOCTOR => RolePermission::defaultPermissionsForRole(User::ROLE_DOCTOR),
                User::ROLE_ACCOUNTANT => RolePermission::defaultPermissionsForRole(User::ROLE_ACCOUNTANT),
                User::ROLE_RECEPTIONIST => RolePermission::defaultPermissionsForRole(User::ROLE_RECEPTIONIST),
                User::ROLE_STAFF => [
                    'dashboard.view',
                    'patients.view',
                    'reports.view',
                ],
            ],
        ]);

        $updateResponse->assertRedirect(route('users.roles'));
        RolePermission::flushCache();

        // Staff now has reports.view and lost appointments.manage
        $this->actingAs($this->staff)->get(route('reports.financial'))->assertOk();
        $this->actingAs($this->staff)->get(route('appointments.index'))->assertStatus(403);

        // Reset to defaults restores original permissions
        $this->actingAs($this->admin)->put(route('users.roles.update'), [
            'reset_defaults' => 1,
        ])->assertRedirect(route('users.roles'));

        RolePermission::flushCache();
        $this->actingAs($this->staff)->get(route('reports.financial'))->assertStatus(403);
        $this->actingAs($this->staff)->get(route('appointments.index'))->assertOk();
    }

    public function test_individual_user_custom_permissions_override_role_defaults(): void
    {
        $customUser = User::create([
            'name' => 'Custom Receptionist',
            'email' => 'custom.rec@clinic.test',
            'role' => User::ROLE_RECEPTIONIST,
            'password' => 'password',
        ]);

        // Normally receptionist cannot view expenses
        $this->actingAs($customUser)->get(route('expenses.index'))->assertStatus(403);

        // Admin assigns custom checkbox permissions giving this user expenses.manage
        $this->actingAs($this->admin)->put(route('users.update', $customUser), [
            'name' => 'Custom Receptionist',
            'email' => 'custom.rec@clinic.test',
            'role' => User::ROLE_RECEPTIONIST,
            'permissions_form_present' => '1',
            'custom_permissions_enabled' => '1',
            'permissions' => ['dashboard.view', 'patients.view', 'expenses.manage'],
        ])->assertRedirect(route('users.index'));

        $customUser->refresh();
        $this->assertTrue($customUser->hasPermission('expenses.manage'));
        $this->assertFalse($customUser->hasPermission('appointments.manage'));

        $this->actingAs($customUser)->get(route('expenses.index'))->assertOk();
        $this->actingAs($customUser)->get(route('appointments.index'))->assertStatus(403);
    }

    public function test_search_everywhere_finds_patients_by_treatment_mobile_email_and_related_records(): void
    {
        $rootCanal = Treatment::create([
            'name' => 'Root Canal Therapy',
            'price' => 15000,
            'duration' => 60,
            'status' => 'active',
        ]);

        $scaling = Treatment::create([
            'name' => 'Teeth Scaling & Polishing',
            'price' => 4000,
            'duration' => 30,
            'status' => 'active',
        ]);

        $patientWithRootCanal = Patient::create([
            'patient_number' => 'P-0101',
            'assigned_doctor_id' => $this->doctor->id,
            'first_name' => 'Bilal',
            'last_name' => 'Hassan',
            'gender' => 'male',
            'age' => 31,
            'phone' => '03119876543',
            'email' => 'bilal.hassan@example.com',
            'status' => 'active',
        ]);

        $patientWithScaling = Patient::create([
            'patient_number' => 'P-0102',
            'assigned_doctor_id' => $this->admin->id,
            'first_name' => 'Zainab',
            'last_name' => 'Tariq',
            'gender' => 'female',
            'age' => 26,
            'phone' => '03215556677',
            'email' => 'zainab.tariq@example.com',
            'status' => 'active',
        ]);

        PatientTreatment::create([
            'patient_id' => $patientWithRootCanal->id,
            'doctor_id' => $this->doctor->id,
            'treatment_id' => $rootCanal->id,
            'procedure_name' => 'Root Canal Therapy',
            'treatment_date' => today()->toDateString(),
            'price' => 15000,
            'discount' => 0,
            'total_amount' => 15000,
            'created_by' => $this->admin->id,
        ]);

        PatientTreatment::create([
            'patient_id' => $patientWithScaling->id,
            'doctor_id' => $this->admin->id,
            'treatment_id' => $scaling->id,
            'procedure_name' => 'Teeth Scaling & Polishing',
            'treatment_date' => today()->toDateString(),
            'price' => 4000,
            'discount' => 0,
            'total_amount' => 4000,
            'created_by' => $this->admin->id,
        ]);

        Appointment::create([
            'patient_id' => $patientWithRootCanal->id,
            'doctor_id' => $this->doctor->id,
            'treatment_id' => $rootCanal->id,
            'appointment_date' => today()->addDay()->toDateString(),
            'appointment_time' => '11:00',
            'status' => Appointment::STATUS_SCHEDULED,
            'created_by' => $this->admin->id,
        ]);

        Invoice::create([
            'patient_id' => $patientWithRootCanal->id,
            'invoice_number' => 'INV-0101',
            'invoice_date' => today()->toDateString(),
            'subtotal' => 15000,
            'discount' => 0,
            'total_amount' => 15000,
            'paid_amount' => 5000,
            'due_amount' => 10000,
            'status' => Invoice::STATUS_PARTIAL,
            'notes' => 'Treatment: Root Canal Therapy',
            'created_by' => $this->admin->id,
        ]);

        // 1. Searching a treatment on Patients index finds the patient who had that treatment
        $patientsByTreatment = $this->actingAs($this->admin)->get(route('patients.index', ['search' => 'Root Canal']));
        $patientsByTreatment->assertOk();
        $patientsByTreatment->assertSee('Bilal Hassan');
        $patientsByTreatment->assertDontSee('Zainab Tariq');

        // 2. Searching by email on Patients index works
        $patientsByEmail = $this->actingAs($this->admin)->get(route('patients.index', ['search' => 'zainab.tariq@example.com']));
        $patientsByEmail->assertOk();
        $patientsByEmail->assertSee('Zainab Tariq');
        $patientsByEmail->assertDontSee('Bilal Hassan');

        // 3. Searching by treatment on Appointments & Outstanding Dues works
        $apptsByTreatment = $this->actingAs($this->admin)->get(route('appointments.index', ['search' => 'Root Canal']));
        $apptsByTreatment->assertOk();
        $apptsByTreatment->assertSee('Bilal Hassan');

        $duesByTreatment = $this->actingAs($this->admin)->get(route('payments.outstanding', ['search' => 'Root Canal']));
        $duesByTreatment->assertOk();
        $duesByTreatment->assertSee('INV-0101');

        // 4. Global Search endpoint returns patients, patient_treatments, appointments, treatments, and invoices
        $globalJson = $this->actingAs($this->admin)->getJson(route('global-search', ['q' => 'Root Canal']));
        $globalJson->assertOk();
        $groupKeys = collect($globalJson->json('groups'))->pluck('key')->all();
        $this->assertContains('patients', $groupKeys);
        $this->assertContains('patient_treatments', $groupKeys);
        $this->assertContains('appointments', $groupKeys);
        $this->assertContains('treatments', $groupKeys);
        $this->assertContains('invoices', $groupKeys);

        // 5. Doctor scoping applies inside Global Search (doctor does not see Zainab Tariq)
        $doctorSearch = $this->actingAs($this->doctor)->getJson(route('global-search', ['q' => '03215556677']));
        $doctorSearch->assertOk();
        $this->assertSame(0, $doctorSearch->json('total'));
    }
}
