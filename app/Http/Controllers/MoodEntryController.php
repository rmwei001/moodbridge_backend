<?php

namespace App\Http\Controllers;

use App\Models\MoodEntry;
use App\Models\Patient;
use Illuminate\Http\Request;

class MoodEntryController extends Controller
{
    /**
     * Store patient mood entry.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $patient = $user->patient;

        if ($user->role?->name !== 'patient' || !$patient) {
            return response()->json([
                'message' => 'Only authenticated patients can log mood entries.',
            ], 403);
        }

        if ($patient->status !== 'active') {
            return response()->json([
                'message' => 'Patient account is not active.',
            ], 403);
        }

        $request->validate([
            'mood_rating' => 'required|string|max:255',
            'reflection' => 'nullable|string',
        ]);

        $moodEntry = new MoodEntry();
        $moodEntry->patient_id = $patient->id;
        $moodEntry->mood_rating = $request->mood_rating;
        $moodEntry->reflection = $request->reflection;

        try {
            $moodEntry->save();
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to save mood entry.',
            ], 500);
        }

        return response()->json([
            'message' => 'Mood entry saved successfully.',
            'mood_entry' => $moodEntry,
        ], 201);
    }

    /**
     * View patient's own mood entries.
     */
    public function patientEntries(Request $request)
    {
        $user = $request->user();
        $patient = $user->patient;

        if ($user->role?->name !== 'patient' || !$patient) {
            return response()->json([
                'message' => 'Patient profile not found.',
            ], 404);
        }

        $moodEntries = MoodEntry::where('patient_id', $patient->id)
            ->latest()
            ->get();

        return response()->json([
            'mood_entries' => $moodEntries,
        ], 200);
    }

    /**
     * View mood entries of an assigned patient.
     */
    public function clinicianPatientEntries(Request $request, $patientId)
    {
        $user = $request->user();
        $clinician = $user->clinician;

        if ($user->role?->name !== 'clinician' || !$clinician) {
            return response()->json([
                'message' => 'Clinician profile not found.',
            ], 404);
        }

        $patient = Patient::where('id', $patientId)
            ->where('clinician_id', $clinician->id)
            ->first();

        if (!$patient) {
            return response()->json([
                'message' => 'Patient not found.',
            ], 404);
        }

        $moodEntries = MoodEntry::where('patient_id', $patient->id)
            ->latest()
            ->get();

        return response()->json([
            'mood_entries' => $moodEntries,
        ], 200);
    }
}
