<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function showRegistrationForm(): View
    {
        $googleRegistration = session('google_registration');
        $departments = Department::query()
            ->whereHas('academicTerms', fn ($query) => $query
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->whereHas('activeCourses'))
            ->orderBy('name')
            ->get(['id', 'name']);
        $hasActiveTermOfferings = $departments->isNotEmpty();

        return view('auth.register', compact('departments', 'googleRegistration', 'hasActiveTermOfferings'));
    }

    public function register(Request $request): RedirectResponse
    {
        $googleRegistration = session('google_registration');
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);
        $rejectedStudent = User::query()
            ->where('email', $request->input('email'))
            ->where('role', 'student')
            ->where('status', 'rejected')
            ->first();
        $emailRule = Rule::unique('users', 'email');
        $studentIdNumberRule = Rule::unique('users', 'student_id_number');

        if ($rejectedStudent !== null) {
            $emailRule->ignore($rejectedStudent);
            $studentIdNumberRule->ignore($rejectedStudent);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', $emailRule],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->symbols(), 'regex:/[A-Z]/'],
            'department_id' => ['required', Rule::exists('departments', 'id')],
            'course_id' => [
                'required',
                Rule::exists('courses', 'id')->where('department_id', $request->input('department_id')),
            ],
            'major_id' => [
                Rule::requiredIf(fn (): bool => Course::query()
                    ->whereKey($request->input('course_id'))
                    ->whereHas('majors')
                    ->exists()),
                'nullable',
                'integer',
                Rule::exists('majors', 'id')->where('course_id', $request->input('course_id')),
            ],
            'student_id_number' => ['nullable', 'string', 'max:255', $studentIdNumberRule],
        ]);

        $hasVerifiedGoogleRegistration = is_array($googleRegistration)
            && isset($googleRegistration['google_id'], $googleRegistration['email'])
            && Str::lower($googleRegistration['email']) === $validated['email'];

        $student = DB::transaction(function () use ($googleRegistration, $hasVerifiedGoogleRegistration, $validated): User {
            $department = Department::query()
                ->whereKey($validated['department_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $course = Course::query()
                ->whereKey($validated['course_id'])
                ->where('department_id', $department->id)
                ->lockForUpdate()
                ->firstOrFail();

            $activeTerm = AcademicTerm::query()
                ->where('department_id', $department->id)
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->lockForUpdate()
                ->first();

            if ($activeTerm === null) {
                throw ValidationException::withMessages([
                    'department_id' => 'Registration is unavailable because this college has no active academic term.',
                ]);
            }

            if (! $activeTerm->activeCourses()->where('courses.id', $course->id)->exists()) {
                throw ValidationException::withMessages([
                    'course_id' => 'This program is not offered in the active academic term.',
                ]);
            }

            $majorIds = $course->majors()->lockForUpdate()->pluck('id');
            $majorId = $validated['major_id'] ?? null;

            if (($majorIds->isNotEmpty() && $majorId === null)
                || ($majorId !== null && ! $majorIds->contains((int) $majorId))) {
                throw ValidationException::withMessages([
                    'major_id' => 'Choose a major offered by the selected program.',
                ]);
            }

            if (! $activeTerm->offersMajorForCourse(
                (int) $course->id,
                $majorId === null ? null : (int) $majorId,
            )) {
                throw ValidationException::withMessages([
                    'major_id' => 'Choose a major offered in the active academic term.',
                ]);
            }

            $existingAccount = User::query()
                ->where('email', $validated['email'])
                ->lockForUpdate()
                ->first();

            if ($existingAccount !== null
                && ($existingAccount->role !== 'student' || $existingAccount->status !== 'rejected')) {
                throw ValidationException::withMessages([
                    'email' => 'The email has already been taken.',
                ]);
            }

            $attributes = [
                'name' => trim($validated['name']),
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => 'student',
                'status' => 'pending',
                'department_id' => $validated['department_id'],
                'course_id' => $validated['course_id'],
                'major_id' => $majorId,
                'student_id_number' => $validated['student_id_number'] ?? null,
                'email_verified_at' => now(),
                'email_verification_required' => false,
                'google_id' => $hasVerifiedGoogleRegistration ? $googleRegistration['google_id'] : null,
                'must_change_password' => false,
            ];

            $student = $existingAccount ?? new User;
            $student->forceFill($attributes)->save();

            if ($existingAccount !== null) {
                $student->studentEnrollments()
                    ->where('status', StudentEnrollment::STATUS_ACTIVE)
                    ->where('academic_term_id', '!=', $activeTerm->id)
                    ->update([
                        'status' => StudentEnrollment::STATUS_WITHDRAWN,
                        'ended_at' => now(),
                    ]);
            }

            StudentEnrollment::query()->updateOrCreate(
                [
                    'user_id' => $student->id,
                    'academic_term_id' => $activeTerm->id,
                ],
                [
                    'department_id' => $activeTerm->department_id,
                    'course_id' => $course->id,
                    'major_id' => $majorId,
                    'status' => StudentEnrollment::STATUS_ACTIVE,
                    'enrolled_at' => now(),
                    'ended_at' => null,
                ],
            );

            return $student;
        });

        $request->session()->forget('google_registration');

        return redirect()->route('login')->with(
            'success',
            'Registration submitted. Please wait for admin approval before signing in.',
        );
    }
}
