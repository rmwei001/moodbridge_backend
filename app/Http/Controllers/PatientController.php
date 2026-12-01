<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PatientController extends Controller
{
    protected function getClinician(Request $request)
    {
        $user = $request->user();
        if ($user->role?->name !== 'clinician') {
            return null;
        }

        return $user->clinician;
    }

    public function addPatient(Request $request)
    {
        $clinician = $this->getClinician($request);
        if (!$clinician) {
            return response()->json([
                'message' => 'Clinician profile not found',
            ], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:patients,email|unique:users,email',
            'phone' => 'required|string|max:20',
            'medication_information' => 'nullable|string',
            'therapy_start_date' => 'nullable|date',
        ]);

        try {
            $patient = new Patient();
            $patient->clinician_id = $clinician->id;
            $patient->name = $request->name;
            $patient->email = $request->email;
            $patient->phone = $request->phone;
            $patient->medication_information = $request->medication_information;
            $patient->therapy_start_date = $request->therapy_start_date;
            $patient->status = 'pending';
            $patient->save();

            $patient->sendOtp();

            return response()->json([
                'message' => 'Patient registered successfully. Verification code sent to email.',
                'patient' => $patient->load('moodEntries'),
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to register patient',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function viewPatients(Request $request)
    {
        $clinician = $this->getClinician($request);
        if (!$clinician) {
            return response()->json([
                'message' => 'Clinician profile not found',
            ], 403);
        }

        try {
            $patients = Patient::with(['moodEntries' => function ($query) {
                $query->latest();
            }])
                ->where('clinician_id', $clinician->id)
                ->latest()
                ->get();

            return response()->json([
                'message' => 'Patients retrieved successfully',
                'patients' => $patients,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve patients',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function viewPatient(Request $request, $id)
    {
        $clinician = $this->getClinician($request);
        if (!$clinician) {
            return response()->json([
                'message' => 'Clinician profile not found',
            ], 403);
        }

        try {
            $patient = Patient::with(['moodEntries' => function ($query) {
                $query->latest();
            }])
                ->where('id', $id)
                ->where('clinician_id', $clinician->id)
                ->first();

            if (!$patient) {
                return response()->json([
                    'message' => 'Patient not found',
                ], 404);
            }

            return response()->json([
                'message' => 'Patient retrieved successfully',
                'patient' => $patient,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve patient',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updatePatient(Request $request, $id)
    {
        $clinician = $this->getClinician($request);
        if (!$clinician) {
            return response()->json([
                'message' => 'Clinician profile not found',
            ], 403);
        }

        $patient = Patient::where('id', $id)
            ->where('clinician_id', $clinician->id)
            ->first();

        if (!$patient) {
            return response()->json([
                'message' => 'Patient not found',
            ], 404);
        }

        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => [
                'sometimes',
                'required',
                'email',
                Rule::unique('patients', 'email')->ignore($patient->id),
                Rule::unique('users', 'email')->ignore($patient->user_id),
            ],
            'phone' => 'sometimes|required|string|max:20',
            'medication_information' => 'sometimes|nullable|string',
            'therapy_start_date' => 'sometimes|nullable|date',
        ]);

        try {
            DB::transaction(function () use ($request, $patient) {
                if ($request->has('name')) {
                    $patient->name = $request->name;
                }

                if ($request->has('email')) {
                    $patient->email = $request->email;
                }

                if ($request->has('phone')) {
                    $patient->phone = $request->phone;
                }

                if ($request->has('medication_information')) {
                    $patient->medication_information = $request->medication_information;
                }

                if ($request->has('therapy_start_date')) {
                    $patient->therapy_start_date = $request->therapy_start_date;
                }

                $patient->save();

                if ($patient->user) {
                    if ($request->has('name')) {
                        $patient->user->name = $patient->name;
                    }
                    if ($request->has('email')) {
                        $patient->user->email = $patient->email;
                    }
                    $patient->user->save();
                }
            });

            return response()->json([
                'message' => 'Patient information updated successfully',
                'patient' => $patient->fresh('moodEntries'),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update patient information',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deactivatePatient(Request $request, $id)
    {
        $clinician = $this->getClinician($request);
        if (!$clinician) {
            return response()->json([
                'message' => 'Clinician profile not found',
            ], 403);
        }

        try {
            $patient = Patient::where('id', $id)
                ->where('clinician_id', $clinician->id)
                ->first();

            if (!$patient) {
                return response()->json([
                    'message' => 'Patient not found',
                ], 404);
            }

            $patient->status = 'inactive';
            $patient->save();

            return response()->json([
                'message' => 'Patient deactivated successfully',
                'patient' => $patient->fresh('moodEntries'),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to deactivate patient',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deletePatient(Request $request, $id)
    {
        $clinician = $this->getClinician($request);
        if (!$clinician) {
            return response()->json([
                'message' => 'Clinician profile not found',
            ], 403);
        }

        $patient = Patient::where('id', $id)
            ->where('clinician_id', $clinician->id)
            ->first();

        if (!$patient) {
            return response()->json([
                'message' => 'Patient not found',
            ], 404);
        }

        try {
            DB::transaction(function () use ($patient) {
                $user = $patient->user;

                $patient->moodEntries()->delete();
                $patient->otps()->delete();
                $patient->delete();

                if ($user && $user->role?->name === 'patient') {
                    $user->tokens()->delete();
                    $user->delete();
                }
            });

            return response()->json([
                'message' => 'Patient removed successfully',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to remove patient',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
