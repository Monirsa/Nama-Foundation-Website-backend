<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ApplicationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        DB::enableQueryLog();

        $query = Application::query();

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('application_type')) {
            $query->where('application_type', $request->application_type);
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        $applications = $query->paginate($request->get('per_page', 15));

        $applications->getCollection()->each(function ($application) {
            $this->addResumeUrl($application);
        });

        Log::info("ApplicationController@index - Database Queries", [
            'count' => count(DB::getQueryLog()),
            'queries' => DB::getQueryLog(),
            'url' => $request->fullUrl(),
        ]);

        return response()->json([
            'success' => true,
            'data' => $applications,
        ]);
    }

    public function show(Application $application): JsonResponse
    {
        $this->addResumeUrl($application);

        return response()->json([
            'success' => true,
            'data' => $application,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:20',
            'application_type' => 'required|in:volunteer,intern',

            'nationality' => 'nullable|string|max:255',
            'date_of_birth' => 'required|date|before:today',

            'address_line_1' => 'nullable|string|max:255',
            'address_line_2' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
            'zip_code' => 'nullable|string|max:20',
            'country' => 'required|string|max:255',

            'education_level' => 'nullable|string|max:255',
            'program_major' => 'nullable|string|max:255',
            'languages' => 'nullable|string|max:1000',

            'available_days' => 'required|array|min:1',
            'available_days.*' => 'string|in:mon,tue,wed,thu,fri,sat,sun',

            'available_times' => 'required|array|min:1',
            'available_times.*' => 'string|in:morning,afternoon,evening',

            'interests' => 'required|array|min:1',
            'interests.*' => 'string|in:education,community,healthcare,environment,technology,research,advocacy,fundraising',

            'skills_experience' => 'nullable|string|max:2000',
            'motivation' => 'nullable|string|max:2000',

            'emergency_name' => 'nullable|string|max:255',
            'emergency_relationship' => 'nullable|string|max:255',
            'emergency_phone' => 'nullable|string|max:20',

            'reference_name' => 'nullable|string|max:255',
            'reference_contact' => 'nullable|string|max:255',

            'has_medical_condition' => 'nullable|boolean',
            'condition_details' => 'nullable|string|max:2000',
            'agrees_to_terms' => 'required|in:1,true',

            'resume' => 'required|file|mimes:pdf|max:10240',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $hasMedicalCondition = filter_var(
            $request->input('has_medical_condition'),
            FILTER_VALIDATE_BOOLEAN
        );

        if ($hasMedicalCondition && !filled($request->input('condition_details'))) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => [
                    'condition_details' => [
                        'Condition details are required when a medical condition is declared.',
                    ],
                ],
            ], 422);
        }

        $data = $request->except(['resume']);

        $data['has_medical_condition'] = $hasMedicalCondition;
        $data['agrees_to_terms'] = filter_var(
            $request->input('agrees_to_terms'),
            FILTER_VALIDATE_BOOLEAN
        );

        if ($request->hasFile('resume')) {
            $data['resume_path'] = $request->file('resume')->store('applications/resumes', 'public');
        }

        $application = Application::create($data);

        $this->addResumeUrl($application);

        try {
            Mail::raw(
                "New Volunteer / Intern Application received:\n\n" .
                "Name: {$application->first_name} {$application->last_name}\n" .
                "Email: {$application->email}\n" .
                "Phone: {$application->phone}\n" .
                "Application Type: {$application->application_type}\n" .
                "Nationality: {$application->nationality}\n" .
                "Country: {$application->country}\n" .
                "Education Level: {$application->education_level}\n" .
                "Program / Major: {$application->program_major}\n\n" .
                "Available Days: " . implode(', ', (array) $application->available_days) . "\n" .
                "Available Times: " . implode(', ', (array) $application->available_times) . "\n" .
                "Interests: " . implode(', ', (array) $application->interests) . "\n\n" .
                "Skills / Experience:\n{$application->skills_experience}\n\n" .
                "Motivation:\n{$application->motivation}\n\n" .
                "Resume URL: {$application->resume_url}\n\n" .
                "Submitted at: {$application->created_at}",
                function ($message) use ($application) {
                    $message->to('info@namafoundation.org')
                        ->replyTo($application->email, $application->first_name . ' ' . $application->last_name)
                        ->subject('New ' . ucfirst($application->application_type) . ' Application - NAMA Foundation');
                }
            );
        } catch (\Exception $e) {
            Log::error('Application email failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Application submitted successfully',
            'data' => $application,
        ], 201);
    }

    public function update(Request $request, Application $application): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending,approved,rejected',
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $application->update($request->only(['status', 'admin_notes']));

        $this->addResumeUrl($application);

        return response()->json([
            'success' => true,
            'message' => 'Application updated successfully',
            'data' => $application,
        ]);
    }

    public function destroy(Application $application): JsonResponse
    {
        if ($application->resume_path) {
            Storage::disk('public')->delete($application->resume_path);
        }

        $application->delete();

        return response()->json([
            'success' => true,
            'message' => 'Application deleted successfully',
        ]);
    }

    public function approve(Application $application): JsonResponse
    {
        $application->update([
            'status' => 'approved',
            'admin_notes' => trim(
                ($application->admin_notes ? $application->admin_notes . "\n\n" : '') .
                'Approved on ' . now()->format('Y-m-d H:i:s')
            ),
        ]);

        $this->addResumeUrl($application);

        return response()->json([
            'success' => true,
            'message' => 'Application approved successfully',
            'data' => $application,
        ]);
    }

    public function reject(Application $application): JsonResponse
    {
        $application->update([
            'status' => 'rejected',
            'admin_notes' => trim(
                ($application->admin_notes ? $application->admin_notes . "\n\n" : '') .
                'Rejected on ' . now()->format('Y-m-d H:i:s')
            ),
        ]);

        $this->addResumeUrl($application);

        return response()->json([
            'success' => true,
            'message' => 'Application rejected successfully',
            'data' => $application,
        ]);
    }

    private function addResumeUrl($application): void
    {
        if (!$application->resume_path) {
            return;
        }

        $application->resume_url = asset('storage/' . $application->resume_path);
    }
}