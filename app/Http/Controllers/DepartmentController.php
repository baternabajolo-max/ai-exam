<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Department;
use App\Models\Major;
use App\Services\DepartmentRecordDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        $departments = Department::query()
            ->with([
                'courses' => fn ($query) => $query
                    ->withCount([
                        'academicTerms',
                        'facultyMembers',
                        'majors',
                        'modules',
                        'questionBankItems',
                        'studentEnrollments',
                        'tests',
                        'topics',
                        'users',
                    ])
                    ->with(['majors' => fn ($majorQuery) => $majorQuery
                        ->withCount(['modules', 'reviewers', 'studentEnrollments', 'tests', 'users'])])
                    ->orderBy('name'),
            ])
            ->withCount([
                'academicTerms',
                'courses',
                'leaderboardPositions',
                'modules',
                'questionBankItems',
                'reviewers',
                'studentEnrollments',
                'tests',
                'users',
            ])
            ->orderBy('name')
            ->get();
        $departments->each(function (Department $department): void {
            $department->setAttribute('has_records', collect([
                $department->academic_terms_count,
                $department->courses_count,
                $department->leaderboard_positions_count,
                $department->modules_count,
                $department->question_bank_items_count,
                $department->reviewers_count,
                $department->student_enrollments_count,
                $department->tests_count,
                $department->users_count,
            ])->contains(fn (int $count): bool => $count > 0));
            $department->courses->each(function (Course $course): void {
                $course->setAttribute('has_records', collect([
                    $course->academic_terms_count,
                    $course->faculty_members_count,
                    $course->majors_count,
                    $course->modules_count,
                    $course->question_bank_items_count,
                    $course->student_enrollments_count,
                    $course->tests_count,
                    $course->topics_count,
                    $course->users_count,
                ])->contains(fn (int $count): bool => $count > 0));
            });
        });

        return view('super-admin.departments.index', compact('departments'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'code' => Str::upper(trim((string) $request->input('code'))) ?: null,
        ]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('departments', 'code')],
        ]);

        Department::create([
            'name' => $validated['name'],
            'code' => $validated['code'] ?? $this->generateCollegeCode($validated['name']),
        ]);

        return redirect()->back()->with('success', 'College created successfully.');
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
        ]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($department->id)],
        ]);

        $department->update([
            'name' => $validated['name'],
        ]);

        return redirect()->back()->with('success', 'College name updated successfully.');
    }

    public function storeCourse(Request $request, Department $department): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
        ]);

        DB::transaction(function () use ($department, $validated): void {
            $course = $department->courses()->create([
                'name' => $validated['name'],
                'code' => $validated['code'] ?? null,
            ]);

            $firstCourseId = $department->courses()
                ->orderBy('id')
                ->value('id');

            $department->modules()
                ->whereNull('course_id')
                ->update(['course_id' => $firstCourseId]);
        });

        return redirect()
            ->route('super-admin.departments.index')
            ->with('success', 'Course added to '.$department->name)
            ->with('open_college_modal', $department->id);
    }

    public function updateCourse(Request $request, Course $course): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $course->update([
            'name' => $validated['name'],
        ]);

        return back()->with('success', 'Course updated successfully.');
    }

    public function deleteCourse(Course $course, DepartmentRecordDeletionService $deletionService): RedirectResponse
    {
        $deletionService->deleteProgram($course);

        return back()->with('success', 'Program and its related student records were permanently deleted.');
    }

    public function storeMajor(Request $request, Course $course): JsonResponse|RedirectResponse
    {
        $request->merge([
            'major_names' => array_map(
                static fn (mixed $name): string => trim((string) $name),
                (array) $request->input('major_names', []),
            ),
        ]);
        $validated = $request->validate([
            'major_names' => ['required', 'array', 'min:1', 'max:30'],
            'major_names.*' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
        ]);

        $createdMajors = DB::transaction(function () use ($course, $validated): array {
            $lockedCourse = Course::query()->lockForUpdate()->findOrFail($course->id);
            $majorNames = $validated['major_names'];
            $existingMajorName = $lockedCourse->majors()
                ->whereIn('name', $majorNames)
                ->value('name');

            if ($existingMajorName !== null) {
                throw ValidationException::withMessages([
                    'major_names' => 'The major "'.$existingMajorName.'" already exists for this program.',
                ]);
            }

            return collect($majorNames)
                ->map(function (string $majorName) use ($lockedCourse): array {
                    $major = $lockedCourse->majors()->create(['name' => $majorName]);

                    return [
                        'id' => $major->id,
                        'name' => $major->name,
                        'remove_url' => route('super-admin.majors.destroy', $major),
                    ];
                })
                ->all();
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Majors saved to '.$course->name.'.',
                'majors' => $createdMajors,
            ], 201);
        }

        return back()->with('success', 'Majors saved to '.$course->name.'.');
    }

    public function destroyMajor(Request $request, Major $major): JsonResponse|RedirectResponse
    {
        $removed = DB::transaction(function () use ($major): bool {
            $lockedMajor = Major::query()->lockForUpdate()->findOrFail($major->id);
            $hasDependents = $lockedMajor->users()->exists()
                || $lockedMajor->studentEnrollments()->exists()
                || $lockedMajor->modules()->exists()
                || $lockedMajor->tests()->exists()
                || $lockedMajor->reviewers()->exists()
                || $lockedMajor->questionBankItems()->exists();

            if ($hasDependents) {
                return false;
            }

            $lockedMajor->delete();

            return true;
        });

        if (! $removed) {
            $message = 'This major cannot be removed because student or academic records depend on it.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 409);
            }

            return back()->withErrors([
                'major' => $message,
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $major->id,
                'message' => 'Major removed successfully.',
            ]);
        }

        return back()->with('success', 'Major removed successfully.');
    }

    public function destroy(Department $department, DepartmentRecordDeletionService $deletionService): RedirectResponse
    {
        $deletionService->deleteCollege($department);

        return redirect()->route('super-admin.departments.index')
            ->with('success', 'College and its related student records were permanently deleted.');
    }

    private function generateCollegeCode(string $collegeName): string
    {
        $prefix = Str::upper(Str::substr(preg_replace('/[^a-zA-Z0-9]/', '', $collegeName) ?: 'COL', 0, 3));
        $code = $prefix;
        $suffix = 1;

        while (Department::query()->where('code', $code)->exists()) {
            $code = $prefix.$suffix;
            $suffix++;
        }

        return $code;
    }
}
