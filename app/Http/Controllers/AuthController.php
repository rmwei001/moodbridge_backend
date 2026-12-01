<?php

namespace App\Http\Controllers;

use App\Models\Clinician;
use App\Models\Role;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'required|string|max:20',
            'license_number' => 'required|string|max:255',
            'password' => 'required|min:8|confirmed',
        ]);

        try {
            $user = DB::transaction(function () use ($request) {
                $role = Role::firstOrCreate(['name' => 'clinician']);

                $user = new User();
                $user->role_id = $role->id;
                $user->name = $request->name;
                $user->email = $request->email;
                $user->password = Hash::make($request->password);
                $user->save();

                $clinician = new Clinician();
                $clinician->user_id = $user->id;
                $clinician->phone = $request->phone;
                $clinician->license_number = $request->license_number;
                $clinician->save();

                return $user;
            });

            $signedUrl = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes(60),
                [
                    'id' => $user->id,
                    'hash' => sha1($user->email),
                ]
            );

            $user->notify(new VerifyEmailNotification($signedUrl));

            return response()->json([
                'message' => 'A verification link has been sent to your email address.',
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to register user.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|min:8',
        ]);

        $user = User::with(['role', 'clinician'])
            ->where('email', $request->email)
            ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials.',
            ], 401);
        }

        if ($user->role?->name !== 'clinician') {
            return response()->json([
                'message' => 'This account is not registered as a clinician.',
            ], 403);
        }

        if (!$user->email_verified_at) {
            return response()->json([
                'message' => 'Please verify your email address before logging in.',
                'email_verified' => false,
            ], 403);
        }

        $abilities = $user->abilities();
        $token = $user->createToken('auth-token', $abilities)->plainTextToken;

        return response()->json([
            'message' => 'Login Successful',
            'user' => $user,
            'clinician' => $user->clinician,
            'role' => $user->role,
            'abilities' => $abilities,
            'token' => $token,
        ], 200);
    }

    public function me(Request $request)
    {
        $user = $request->user()->load(['role', 'clinician', 'patient.clinician.user']);

        return response()->json([
            'user' => $user,
            'role' => $user->role,
            'clinician' => $user->clinician,
            'patient' => $user->patient,
            'abilities' => $user->abilities(),
        ], 200);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout Successful',
        ], 200);
    }
}
