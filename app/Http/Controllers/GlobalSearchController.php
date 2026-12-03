<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Implant;
use App\Models\ImplantBuyer;
use App\Models\ImplantSale;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\PatientTreatment;
use App\Models\Treatment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalSearchController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json(['groups' => [], 'total' => 0]);
        }

        $user = auth()->user();
        $groups = [];
        $total = 0;

        // 1. Patients (including matching treatments, appointments, histories, phone, email, doctor)
        if ($user->hasAnyPermission('patients.view', 'patients.manage')) {
            $patients = Patient::with(['assignedDoctor', 'patientTreatments.treatment'])
                ->when($user->isDoctor(), fn ($query) => $query->forDoctor($user->id))
                ->where(function ($query) use ($q) {
                    Patient::applyIdentitySearch($query, $q);
                    $query->orWhere('address', 'like', "%{$q}%")
                        ->orWhere('allergies', 'like', "%{$q}%")
                        ->orWhereHas('assignedDoctor', fn ($d) => $d->where('name', 'like', "%{$q}%"))
                        ->orWhereHas('patientTreatments', function ($pt) use ($q) {
                            $pt->where('procedure_name', 'like', "%{$q}%")
                                ->orWhere('notes', 'like', "%{$q}%")
                                ->orWhereHas('treatment', fn ($t) => $t->where('name', 'like', "%{$q}%"));
                        })
                        ->orWhereHas('appointments', function ($a) use ($q) {
                            $a->where('notes', 'like', "%{$q}%")
                                ->orWhereHas('treatment', fn ($t) => $t->where('name', 'like', "%{$q}%"))
                                ->orWhereHas('treatments', fn ($t) => $t->where('name', 'like', "%{$q}%"));
                        })
                        ->orWhereHas('medicalHistories', function ($mh) use ($q) {
                            $mh->where('chief_complaint', 'like', "%{$q}%")
                                ->orWhere('diagnosis', 'like', "%{$q}%")
                                ->orWhere('previous_treatment', 'like', "%{$q}%");
                        });
                })
                ->latest()
                ->limit(8)
                ->get();

            if ($patients->isNotEmpty()) {
                $items = $patients->map(function (Patient $p) {
                    $treatmentNames = $p->patientTreatments
                        ->map(fn ($pt) => $pt->procedure_title)
                        ->filter()
                        ->unique()
                        ->take(3)
                        ->implode(', ');

                    $meta = array_filter([
                        $p->patient_number,
                        $p->phone,
                        $p->email,
                        $treatmentNames ? "Treatments: {$treatmentNames}" : null,
                    ]);

                    return [
                        'title' => $p->full_name,
                        'subtitle' => implode(' • ', $meta),
                        'badge' => $p->display_age !== null ? $p->display_age.' yrs' : ucfirst($p->status),
                        'url' => route('patients.show', $p),
                    ];
                })->values()->all();

                $total += count($items);
                $groups[] = [
                    'key' => 'patients',
                    'label' => 'Patients',
                    'icon' => 'bi-people-fill text-primary',
                    'view_all_url' => route('patients.index', ['search' => $q]),
                    'items' => $items,
                ];
            }
        }

        // 2. Patient Treatments (Procedures & Records)
        if ($user->hasPermission('patient_treatments.manage')) {
            $patientTreatments = PatientTreatment::with(['patient', 'treatment', 'doctor'])
                ->when($user->isDoctor(), fn ($query) => $query->where('doctor_id', $user->id))
                ->where(function ($query) use ($q) {
                    $query->where('procedure_name', 'like', "%{$q}%")
                        ->orWhere('notes', 'like', "%{$q}%")
                        ->orWhereHas('treatment', fn ($t) => $t->where('name', 'like', "%{$q}%"))
                        ->orWhereHas('doctor', fn ($d) => $d->where('name', 'like', "%{$q}%"))
                        ->orWhereHas('patient', function ($p) use ($q) {
                            $p->whereNull('patients.deleted_at')
                                ->where(function ($sub) use ($q) {
                                    Patient::applyIdentitySearch($sub, $q);
                                });
                        });
                })
                ->orderByDesc('treatment_date')
                ->limit(6)
                ->get();

            if ($patientTreatments->isNotEmpty()) {
                $items = $patientTreatments->map(fn (PatientTreatment $pt) => [
                    'title' => $pt->procedure_title,
                    'subtitle' => ($pt->patient?->full_name ?? 'Patient').' ('.($pt->patient?->patient_number ?? '').') • '.$pt->treatment_date?->format('d M Y'),
                    'badge' => 'PKR '.number_format((float) $pt->total_amount, 0),
                    'url' => $pt->patient ? route('patients.show', $pt->patient).'#treatments' : route('patient-treatments.index', ['search' => $q]),
                ])->values()->all();

                $total += count($items);
                $groups[] = [
                    'key' => 'patient_treatments',
                    'label' => 'Patient Treatments',
                    'icon' => 'bi-bandaid-fill text-info',
                    'view_all_url' => route('patient-treatments.index', ['search' => $q]),
                    'items' => $items,
                ];
            }
        }

        // 3. Appointments
        if ($user->hasPermission('appointments.manage')) {
            $appointments = Appointment::with(['patient', 'treatment', 'treatments', 'doctor'])
                ->when($user->isDoctor(), fn ($query) => $query->where('doctor_id', $user->id))
                ->where(function ($query) use ($q) {
                    $query->where('notes', 'like', "%{$q}%")
                        ->orWhereHas('treatment', fn ($t) => $t->where('name', 'like', "%{$q}%"))
                        ->orWhereHas('treatments', fn ($t) => $t->where('name', 'like', "%{$q}%"))
                        ->orWhereHas('doctor', fn ($d) => $d->where('name', 'like', "%{$q}%"))
                        ->orWhereHas('patient', function ($p) use ($q) {
                            $p->whereNull('patients.deleted_at')
                                ->where(function ($sub) use ($q) {
                                    Patient::applyIdentitySearch($sub, $q);
                                });
                        });
                })
                ->orderByDesc('appointment_date')
                ->limit(6)
                ->get();

            if ($appointments->isNotEmpty()) {
                $items = $appointments->map(fn (Appointment $a) => [
                    'title' => ($a->patient?->full_name ?? 'Patient').' — '.$a->treatment_names,
                    'subtitle' => $a->appointment_date?->format('d M Y').' at '.$a->formatted_time.($a->doctor ? ' • '.$a->doctor->name : ''),
                    'badge' => $a->statusLabel(),
                    'url' => route('appointments.show', $a),
                ])->values()->all();

                $total += count($items);
                $groups[] = [
                    'key' => 'appointments',
                    'label' => 'Appointments',
                    'icon' => 'bi-calendar-check-fill text-success',
                    'view_all_url' => route('appointments.index', ['search' => $q]),
                    'items' => $items,
                ];
            }
        }

        // 4. Treatments Catalog
        if ($user->hasPermission('treatments.manage')) {
            $treatments = Treatment::query()
                ->where(function ($query) use ($q) {
                    $query->where('name', 'like', "%{$q}%")
                        ->orWhere('description', 'like', "%{$q}%");
                })
                ->orderBy('name')
                ->limit(5)
                ->get();

            if ($treatments->isNotEmpty()) {
                $items = $treatments->map(fn (Treatment $t) => [
                    'title' => $t->name,
                    'subtitle' => $t->description ?: 'Catalog procedure',
                    'badge' => 'PKR '.number_format((float) $t->price, 0),
                    'url' => route('treatments.index', ['search' => $q]),
                ])->values()->all();

                $total += count($items);
                $groups[] = [
                    'key' => 'treatments',
                    'label' => 'Treatments Catalog',
                    'icon' => 'bi-card-checklist text-primary',
                    'view_all_url' => route('treatments.index', ['search' => $q]),
                    'items' => $items,
                ];
            }
        }

        // 5. Invoices & Dues
        if ($user->hasAnyPermission('billing.manage', 'billing.view_outstanding')) {
            $canFullBilling = $user->hasPermission('billing.manage');
            $invoices = Invoice::with('patient')
                ->when($user->isDoctor(), fn ($query) => $query->whereHas('patient', fn ($p) => $p->forDoctor($user->id)))
                ->when(! $canFullBilling, fn ($query) => $query->where('due_amount', '>', 0))
                ->where(function ($query) use ($q) {
                    $query->where('invoice_number', 'like', "%{$q}%")
                        ->orWhere('notes', 'like', "%{$q}%")
                        ->orWhereHas('patient', function ($p) use ($q) {
                            $p->whereNull('patients.deleted_at')
                                ->where(function ($sub) use ($q) {
                                    Patient::applyIdentitySearch($sub, $q);
                                });
                        });
                })
                ->orderByDesc('invoice_date')
                ->limit(5)
                ->get();

            if ($invoices->isNotEmpty()) {
                $items = $invoices->map(fn (Invoice $inv) => [
                    'title' => $inv->invoice_number.' — '.($inv->patient?->full_name ?? 'Patient'),
                    'subtitle' => 'Total: PKR '.number_format((float) $inv->total_amount, 0).' • Due: PKR '.number_format((float) $inv->due_amount, 0),
                    'badge' => $inv->statusLabel(),
                    'url' => $canFullBilling
                        ? route('invoices.show', $inv)
                        : route('payments.outstanding', ['search' => $inv->invoice_number]),
                ])->values()->all();

                $total += count($items);
                $groups[] = [
                    'key' => 'invoices',
                    'label' => $canFullBilling ? 'Invoices & Billing' : 'Outstanding Dues',
                    'icon' => 'bi-receipt text-warning',
                    'view_all_url' => $canFullBilling
                        ? route('invoices.index', ['search' => $q])
                        : route('payments.outstanding', ['search' => $q]),
                    'items' => $items,
                ];
            }
        }

        // 6. Dental Implants, External Buyers & Sales
        if ($user->hasPermission('implants.manage')) {
            $implantItems = [];

            $implants = Implant::where('name', 'like', "%{$q}%")
                ->orWhere('brand', 'like', "%{$q}%")
                ->orWhere('item_code', 'like', "%{$q}%")
                ->limit(4)
                ->get();

            foreach ($implants as $imp) {
                $implantItems[] = [
                    'title' => $imp->fullSpecification(),
                    'subtitle' => 'Implant Stock • Qty: '.$imp->stock_quantity,
                    'badge' => 'PKR '.number_format((float) $imp->selling_price, 0),
                    'url' => route('implants.show', $imp),
                ];
            }

            $buyers = ImplantBuyer::where('doctor_name', 'like', "%{$q}%")
                ->orWhere('clinic_hospital_name', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")
                ->limit(3)
                ->get();

            foreach ($buyers as $buyer) {
                $implantItems[] = [
                    'title' => $buyer->displayName(),
                    'subtitle' => implode(' • ', array_filter(['External Doctor/Clinic', $buyer->phone, $buyer->email])),
                    'badge' => 'Buyer',
                    'url' => route('implant-buyers.show', $buyer),
                ];
            }

            $sales = ImplantSale::with('buyer')
                ->where('sale_number', 'like', "%{$q}%")
                ->orWhere('patient_reference', 'like', "%{$q}%")
                ->orWhereHas('buyer', fn ($b) => $b->where('doctor_name', 'like', "%{$q}%")->orWhere('clinic_hospital_name', 'like', "%{$q}%"))
                ->limit(3)
                ->get();

            foreach ($sales as $sale) {
                $implantItems[] = [
                    'title' => $sale->sale_number.' — '.($sale->buyer?->displayName() ?? 'Implant Sale'),
                    'subtitle' => 'Due: PKR '.number_format((float) $sale->due_amount, 0),
                    'badge' => ucfirst($sale->payment_status),
                    'url' => route('implant-sales.show', $sale),
                ];
            }

            if (! empty($implantItems)) {
                $total += count($implantItems);
                $groups[] = [
                    'key' => 'implants',
                    'label' => 'Dental Implants',
                    'icon' => 'bi-pin-angle-fill text-danger',
                    'view_all_url' => route('implants.index', ['search' => $q]),
                    'items' => $implantItems,
                ];
            }
        }

        // 7. Users
        if ($user->hasPermission('users.manage')) {
            $users = User::where('name', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")
                ->orWhere('role', 'like', "%{$q}%")
                ->limit(4)
                ->get();

            if ($users->isNotEmpty()) {
                $items = $users->map(fn (User $u) => [
                    'title' => $u->name,
                    'subtitle' => $u->email,
                    'badge' => User::roles()[$u->role] ?? $u->role,
                    'url' => route('users.edit', $u),
                ])->values()->all();

                $total += count($items);
                $groups[] = [
                    'key' => 'users',
                    'label' => 'Users & Staff',
                    'icon' => 'bi-person-badge text-secondary',
                    'view_all_url' => route('users.index', ['search' => $q]),
                    'items' => $items,
                ];
            }
        }

        return response()->json([
            'query' => $q,
            'total' => $total,
            'groups' => $groups,
        ]);
    }
}
