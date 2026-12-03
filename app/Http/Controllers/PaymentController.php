<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    private function rules(): array
    {
        return [
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,bank,card,online,other',
            'reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
        ];
    }

    public function index(Request $request)
    {
        $user = auth()->user();

        $payments = Payment::with(['patient', 'invoice', 'receivedBy'])
            ->when($user->isDoctor(), fn ($q) => $q->whereHas('patient', fn ($p) => $p->forDoctor($user->id)))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('reference', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhere('payment_method', 'like', "%{$search}%")
                        ->orWhereHas('patient', function ($p) use ($search) {
                            Patient::applyIdentitySearch($p, $search);
                            $p->orWhereHas('patientTreatments', function ($pt) use ($search) {
                                $pt->where('procedure_name', 'like', "%{$search}%")
                                    ->orWhereHas('treatment', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                            });
                        })->orWhereHas('invoice', function ($i) use ($search) {
                            $i->where('invoice_number', 'like', "%{$search}%")
                                ->orWhere('notes', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request->filled('payment_method'), function ($query) use ($request) {
                $query->where('payment_method', $request->payment_method);
            })
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('payments.index', [
            'payments' => $payments,
        ]);
    }

    public function create(Request $request)
    {
        $user = auth()->user();
        $invoiceId = $request->query('invoice_id');
        $lockedInvoice = $invoiceId ? Invoice::with('patient')->find($invoiceId) : null;

        if ($lockedInvoice && ! $user->canAccessPatient($lockedInvoice->patient)) {
            abort(403, 'Unauthorized access to this invoice.');
        }

        // Coming from an invoice that is already settled → nowhere to pay
        if ($lockedInvoice && $lockedInvoice->due_amount <= 0) {
            return redirect()
                ->route('invoices.show', $lockedInvoice)
                ->with('error', 'This invoice is already fully paid.');
        }

        // Standalone mode: dropdown only shows invoices that still have a due amount
        $invoices = Invoice::with('patient')
            ->when($user->isDoctor(), fn ($q) => $q->whereHas('patient', fn ($p) => $p->forDoctor($user->id)))
            ->where('due_amount', '>', 0)
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->get();

        return view('payments.create', [
            'payment' => null,
            'invoices' => $invoices,
            'lockedInvoice' => $lockedInvoice,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate(
            $this->rules() + ['invoice_id' => 'required|exists:invoices,id']
        );

        $invoice = Invoice::with('patient')->findOrFail($validated['invoice_id']);
        if (! auth()->user()->canAccessPatient($invoice->patient)) {
            abort(403, 'Unauthorized access to this invoice.');
        }

        // Financial guard 1: the invoice must still have a due amount
        if ($invoice->due_amount <= 0) {
            return back()
                ->withErrors(['invoice_id' => 'This invoice is already fully paid.'])
                ->withInput();
        }

        // Financial guard 2: payment may not exceed the remaining due
        if ((float) $validated['amount'] > (float) $invoice->due_amount) {
            return back()
                ->withErrors(['amount' => 'The amount cannot exceed the remaining due of '.
                    number_format($invoice->due_amount, 2).'.'])
                ->withInput();
        }

        Payment::create([
            'patient_id' => $invoice->patient_id, // derived from the invoice — one less field to get wrong
            'invoice_id' => $invoice->id,
            'payment_date' => $validated['payment_date'],
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'],
            'reference' => $validated['reference'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'received_by' => auth()->id(),
        ]);

        // Update the invoice: same two lines + status method, everywhere
        $invoice->paid_amount = (float) $invoice->paid_amount + (float) $validated['amount'];
        $invoice->due_amount = (float) $invoice->total_amount - (float) $invoice->paid_amount;
        $invoice->status = $invoice->recalculatePaymentStatus();
        $invoice->save();

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', 'Payment of '.number_format($validated['amount'], 2).
                ' recorded. Invoice status: '.$invoice->statusLabel().'.');
    }

    public function edit(Payment $payment)
    {
        if (! auth()->user()->canAccessPatient($payment->patient)) {
            abort(403, 'Unauthorized access to this payment.');
        }

        return view('payments.edit', [
            'payment' => $payment,
            'lockedInvoice' => $payment->invoice()->with('patient')->first(),
            'invoices' => collect(), // the invoice is fixed after creation
        ]);
    }

    public function update(Request $request, Payment $payment)
    {
        if (! auth()->user()->canAccessPatient($payment->patient)) {
            abort(403, 'Unauthorized access to this payment.');
        }

        $validated = $request->validate($this->rules());

        $invoice = $payment->invoice;
        $paidWithoutThis = (float) $invoice->paid_amount - (float) $payment->amount;
        $newPaidTotal = $paidWithoutThis + (float) $validated['amount'];

        // Guard: this invoice's total can never be exceeded
        if ($newPaidTotal > (float) $invoice->total_amount) {
            return back()
                ->withErrors(['amount' => 'The maximum allowed for this payment is '.
                    number_format((float) $invoice->total_amount - $paidWithoutThis, 2).'.'])
                ->withInput();
        }

        $invoice->paid_amount = $newPaidTotal;
        $invoice->due_amount = (float) $invoice->total_amount - $newPaidTotal;
        $invoice->status = $invoice->recalculatePaymentStatus();
        $invoice->save();

        $payment->update($validated); // received_by stays — who received the money doesn't change

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', 'Payment updated successfully.');
    }

    public function destroy(Payment $payment)
    {
        if (! auth()->user()->canAccessPatient($payment->patient)) {
            abort(403, 'Unauthorized access to this payment.');
        }

        $invoice = $payment->invoice;

        // Reverse this payment's effect on the invoice, then delete
        $invoice->paid_amount = (float) $invoice->paid_amount - (float) $payment->amount;
        $invoice->due_amount = (float) $invoice->total_amount - (float) $invoice->paid_amount;
        $invoice->status = $invoice->recalculatePaymentStatus();
        $invoice->save();

        $payment->delete();

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', 'Payment deleted. The invoice amounts have been updated.');
    }

    /**
     * Outstanding Dues Ledger for all patients.
     */
    public function outstanding(Request $request)
    {
        $user = auth()->user();
        $search = $request->query('search');
        $doctorId = $request->query('doctor_id');

        $query = Invoice::with(['patient.assignedDoctor'])
            ->where('due_amount', '>', 0);

        if ($user->isDoctor()) {
            $query->whereHas('patient', function ($p) use ($user) {
                $p->forDoctor($user->id);
            });
        } elseif ($doctorId) {
            $query->whereHas('patient', function ($p) use ($doctorId) {
                $p->where('assigned_doctor_id', $doctorId);
            });
        }

        if ($search) {
            $search = trim($search);
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        Patient::applyIdentitySearch($p, $search);
                        $p->orWhereHas('assignedDoctor', fn ($d) => $d->where('name', 'like', "%{$search}%"))
                            ->orWhereHas('patientTreatments', function ($pt) use ($search) {
                                $pt->where('procedure_name', 'like', "%{$search}%")
                                    ->orWhereHas('treatment', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                            });
                    });
            });
        }

        $totalOutstanding = (float) (clone $query)->sum('due_amount');
        $totalInvoicesCount = (clone $query)->count();

        $invoices = $query->latest('invoice_date')->latest('id')->paginate(15)->withQueryString();
        $doctors = User::whereIn('role', [User::ROLE_DOCTOR, User::ROLE_ADMIN])->orderBy('name')->get();

        return view('payments.outstanding', compact(
            'invoices',
            'totalOutstanding',
            'totalInvoicesCount',
            'search',
            'doctorId',
            'doctors'
        ));
    }

    public function print(Payment $payment)
    {
        if (! auth()->user()->canAccessPatient($payment->patient)) {
            abort(403, 'Unauthorized access to this payment.');
        }

        $payment->load(['patient', 'invoice', 'receivedBy']);

        return view('payments.print', [
            'payment' => $payment,
        ]);
    }
}
