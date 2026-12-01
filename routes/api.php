<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\MoodEntryController;
use App\Http\Controllers\PatientAuthController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;

// Clinician authentication & verification
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])
    ->middleware('signed')
    ->name('verification.verify');
Route::post('/resend-clinician-verification', [VerificationController::class, 'resendClinicianVerification']);

// Patient authentication & verification (mobile)
Route::post('/patient/verify-otp', [PatientAuthController::class, 'verifyOtp']);
Route::post('/patient/resend-otp', [PatientAuthController::class, 'resendOtp']);
Route::post('/patient/login', [PatientAuthController::class, 'login']);

// Authenticated routes (Clinicians and Patients)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Patient self-service profile routes
    Route::get('/patient/profile', [PatientAuthController::class, 'profile']);
    Route::post('/patient/profile', [PatientAuthController::class, 'updateProfile']);

    // Patient management routes for clinicians
    Route::post('/patients', [PatientController::class, 'addPatient']);
    Route::get('/patients', [PatientController::class, 'viewPatients']);
    Route::get('/patients/{id}', [PatientController::class, 'viewPatient']);
    Route::post('/patients/{id}', [PatientController::class, 'updatePatient']);
    Route::post('/patients/{id}/deactivate', [PatientController::class, 'deactivatePatient']);
    Route::delete('/patients/{id}', [PatientController::class, 'deletePatient']);

    // Patient mood entries
    Route::post('/mood-entries', [MoodEntryController::class, 'store']);
    Route::get('/patient/mood-entries', [MoodEntryController::class, 'patientEntries']);
    Route::get('/patients/{id}/mood-entries', [MoodEntryController::class, 'clinicianPatientEntries']);
});
