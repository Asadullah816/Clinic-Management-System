<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    // ---- Role constants ----
    const ROLE_ADMIN = 'admin';

    const ROLE_DOCTOR = 'doctor';

    const ROLE_ACCOUNTANT = 'accountant';

    const ROLE_RECEPTIONIST = 'receptionist';

    const ROLE_STAFF = 'staff';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'permissions',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed', // auto-hashes any plain password assigned
            'permissions' => 'array',
        ];
    }

    /**
     * All available roles — used for form dropdowns and validation.
     */
    public static function roles(): array
    {
        return [
            self::ROLE_ADMIN => 'Administrator (Super Admin)',
            self::ROLE_DOCTOR => 'Doctor / Dentist',
            self::ROLE_ACCOUNTANT => 'Accountant',
            self::ROLE_RECEPTIONIST => 'Receptionist',
            self::ROLE_STAFF => 'Staff',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isDoctor(): bool
    {
        return $this->role === self::ROLE_DOCTOR;
    }

    public function scopeDoctors($query)
    {
        return $query->whereIn('role', [self::ROLE_DOCTOR, self::ROLE_ADMIN]);
    }

    /**
     * Usage: $user->hasRole('admin', 'accountant')
     */
    public function hasRole(...$roles): bool
    {
        return in_array($this->role, $roles);
    }

    /**
     * Check whether the user holds a given permission key (custom overrides or role matrix).
     */
    public function hasPermission(string $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if (is_array($this->permissions)) {
            return in_array($permission, $this->permissions, true);
        }

        return in_array($permission, RolePermission::getForRole($this->role), true);
    }

    /**
     * Check whether the user holds any of the supplied permissions.
     */
    public function hasAnyPermission(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether this user is allowed to access a specific patient's records.
     */
    public function canAccessPatient(?Patient $patient): bool
    {
        if (! $this->isDoctor()) {
            return true;
        }

        if (! $patient) {
            return false;
        }

        $doctorId = $this->id;

        return $patient->assigned_doctor_id === $doctorId
            || $patient->appointments()->where('doctor_id', $doctorId)->exists()
            || $patient->patientTreatments()->where('doctor_id', $doctorId)->exists();
    }

    /**
     * Effective list of permission keys assigned to this user.
     *
     * @return array<int, string>
     */
    public function effectivePermissions(): array
    {
        if ($this->isAdmin()) {
            return array_keys(RolePermission::allPermissions());
        }

        if (is_array($this->permissions)) {
            return $this->permissions;
        }

        return RolePermission::getForRole($this->role);
    }

    public function medicalHistories()
    {
        return $this->hasMany(MedicalHistory::class, 'created_by');
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class, 'created_by');
    }

    public function assignedAppointments()
    {
        return $this->hasMany(Appointment::class, 'doctor_id');
    }

    public function assignedTreatments()
    {
        return $this->hasMany(PatientTreatment::class, 'doctor_id');
    }

    public function assignedPatients()
    {
        return $this->hasMany(Patient::class, 'assigned_doctor_id');
    }

    public function patientHistories()
    {
        return $this->hasMany(PatientHistory::class, 'doctor_id');
    }

    public function patientTreatments()
    {
        return $this->hasMany(PatientTreatment::class, 'created_by');
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class, 'created_by');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class, 'received_by');
    }

    public function stockTransactions()
    {
        return $this->hasMany(StockTransaction::class, 'created_by');
    }

    public function medicineUsages()
    {
        return $this->hasMany(MedicineUsage::class, 'used_by');
    }
}
