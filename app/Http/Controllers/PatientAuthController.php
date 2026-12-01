<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\PatientOtp;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class PatientAuthController extends Controller
{
    /**
     * Verify patient OTP and set account password.
     */
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string|size:6',
            'password' => 'required|min:8|confirmed',
        ]);

        $patient = Patient::where('email', $request->email)->latest('id')->first();

        if (!$patient) {
            return response()->json([
                'message' => 'Patient not found.',
            ], 404);
        }

        $patientOtp = PatientOtp::where('patient_id', $patient->id)->latest('id')->first();

        if (!$patientOtp || $patientOtp->verified_at !== null) {
            return response()->json([
                'message' => 'Invalid or already used OTP.',
            ], 400);
        }

        if (now()->greaterThan($patientOtp->expires_at)) {
            return response()->json([
                'message' => 'OTP has expired.',
            ], 400);
        }

        if (!Hash::check((string) $request->otp, $patientOtp->otp)) {
            $patientOtp->increment('attempts');

            return response()->json([
                'message' => 'Invalid OTP.',
            ], 400);
        }

        try {
            DB::transaction(function () use ($request, $patient, $patientOtp) {
                $patientOtp->verified_at = now();
                $patientOtp->save();

                $role = Role::firstOrCreate(['name' => 'patient']);

                $user = User::where('email', $patient->email)->first();
                if (!$user) {
                    $user = new User();
                    $user->role_id = $role->id;
                    $user->name = $patient->name;
                    $user->email = $patient->email;
                }
                $user->password = Hash::make($request->password);
                $user->email_verified_at = now();
                $user->save();

                $patient->user_id = $user->id;
                $patient->email_verified_at = now();
                $patient->phone_verified_at = now();
                $patient->status = 'active';
                $patient->save();
            });
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error setting up patient account.',
                'error' => $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'message' => 'Account setup and OTP verified successfully. You can now log in.',
            'patient' => $patient->fresh('clinician.user'),
        ], 200);
    }

    /**
     * Patient login.
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::with('role')->where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Invalid email or password.',
            ], 401);
        }

        if (!$user->role || $user->role->name !== 'patient') {
            return response()->json([
                'message' => 'This account is not registered as a patient.',
            ], 403);
        }

        $patient = Patient::with('clinician.user')->where('user_id', $user->id)->first();

        if (!$patient) {
            return response()->json([
                'message' => 'Patient profile not found.',
            ], 404);
        }

        if ($patient->status !== 'active') {
            $message = $patient->status === 'inactive'
                ? 'Your account has been deactivated. Please contact your clinician.'
                : 'Please complete your account verification before logging in.';

            return response()->json([
                'message' => $message,
            ], 403);
        }

        $abilities = $user->abilities();
        $token = $user->createToken('patient-auth-token', $abilities)->plainTextToken;

        return response()->json([
            'message' => 'Login Successful',
            'user' => $user,
            'patient' => $patient,
            'role' => $user->role,
            'abilities' => $abilities,
            'token' => $token,
        ], 200);
    }

    /**
     * Resend patient OTP.
     */
    public function resendOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        try {
            $patient = Patient::where('email', $request->email)
                ->latest('id')
                ->first();

            if (!$patient) {
                return response()->json([
                    'message' => 'Patient not found',
                ], 404);
            }

            if ($patient->email_verified_at && $patient->phone_verified_at) {
                return response()->json([
                    'message' => 'Patient is already verified',
                ], 400);
            }

            $patient->sendOtp();

            return response()->json([
                'message' => 'Verification code successfully sent to your email.',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Unable to resend verification code',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get the authenticated patient's profile.
     */
    public function profile(Request $request)
    {
        $user = $request->user();
        if ($user->role?->name !== 'patient' || !$user->patient) {
            return response()->json([
                'message' => 'Patient profile not found.',
            ], 403);
        }

        $patient = $user->patient()->with('clinician.user')->first();

        return response()->json([
            'patient' => $patient,
            'clinician' => $patient->clinician,
        ], 200);
    }

    /**
     * Update the authenticated patient's own basic profile details (name, email, phone).
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $patient = $user->patient;

        if ($user->role?->name !== 'patient' || !$patient) {
            return response()->json([
                'message' => 'Patient profile not found.',
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email',
                Rule::unique('patients', 'email')->ignore($patient->id),
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone' => 'required|string|max:20',
        ]);

        try {
            DB::transaction(function () use ($validated, $patient, $user) {
                $patient->name = $validated['name'];
                $patient->email = $validated['email'];
                $patient->phone = $validated['phone'];
                $patient->save();

                $user->name = $validated['name'];
                $user->email = $validated['email'];
                $user->save();
            });

            return response()->json([
                'message' => 'Profile updated successfully.',
                'patient' => $patient->fresh('clinician.user'),
                'user' => $user->fresh('role'),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update profile.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
