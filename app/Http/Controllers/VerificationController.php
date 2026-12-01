<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class VerificationController extends Controller
{
    /**
     * Clinician email link verification.
     */
    public function verify(Request $request, $id, $hash)
    {
        $loginUrl = rtrim((string) config('app.frontend_url', 'http://localhost:5173'), '/').'/login';

        try {
            $user = User::where('id', $id)->first();

            if (!$user) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'User not found'], 404);
                }

                return redirect()->away($loginUrl.'?verified=invalid');
            }

            if (!hash_equals((string) $hash, sha1($user->email))) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Invalid verification link'], 400);
                }

                return redirect()->away($loginUrl.'?verified=invalid');
            }

            if ($user->hasVerifiedEmail()) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Email is already verified'], 200);
                }

                return redirect()->away($loginUrl.'?verified=already');
            }

            $user->markEmailAsVerified();
            event(new Verified($user));

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Email Successfully Verified'], 200);
            }

            return redirect()->away($loginUrl.'?verified=1');
        } catch (\Exception $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Email verification failed',
                    'error' => $e->getMessage(),
                ], 500);
            }

            return redirect()->away($loginUrl.'?verified=error');
        }
    }

    /**
     * Resend clinician email verification link.
     */
    public function resendClinicianVerification(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        try {
            $user = User::where('email', $request->email)->first();

            if (!$user) {
                return response()->json([
                    'message' => 'User not found',
                ], 404);
            }

            if ($user->hasVerifiedEmail()) {
                return response()->json([
                    'message' => 'Email is already verified',
                ], 400);
            }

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
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Unable to resend verification email',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
