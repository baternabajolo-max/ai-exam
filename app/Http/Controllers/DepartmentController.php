<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Department;
use App\Services\DepartmentRecordDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
                        'modules',
                        'questionBankItems',
                        'studentEnrollments',
                        'tests',
                        'topics',
                        'users',
                    ])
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

        return back()->with('success', 'Course added to '.$department->name);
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
