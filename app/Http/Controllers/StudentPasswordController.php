<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Models\User;
use App\Notifications\StudentTemporaryPasswordNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class StudentPasswordController extends Controller
{
    public function reset(Request $request, User $student): RedirectResponse
    {
        $staff = $request->user();
        abort_unless($staff instanceof User, 403);

        $temporaryPassword = $this->generateTemporaryPassword();
        $copyToken = Str::random(64);
        $copyExpiresAt = now()->addHours(24);
        $copyPasswordUrl = URL::temporarySignedRoute(
            'student.password.temporary-copy',
            $copyExpiresAt,
            ['token' => $copyToken],
        );
        $copyCacheKey = $this->temporaryPasswordCacheKey($copyToken);
        $profileRoute = $staff->role === 'super-admin'
            ? 'super-admin.students.show'
            : 'admin.students.show';
        $profileParameters = ['student' => $student];

        if ($staff->role === 'super-admin') {
            $profileParameters = array_merge($profileParameters, $request->only(['college_id', 'student_search']));
        }

        try {
            DB::transaction(function () use ($staff, $student, $temporaryPassword, $copyCacheKey, $copyExpiresAt, $copyPasswordUrl): void {
                $lockedStudent = User::query()
                    ->lockForUpdate()
                    ->findOrFail($student->getKey());

                $this->authorizeStudentReset($staff, $lockedStudent);

                $lockedStudent->forceFill([
                    'password' => Hash::make($temporaryPassword),
                    'must_change_password' => true,
                    'remember_token' => Str::random(60),
                ])->save();

                Cache::put($copyCacheKey, [
                    'user_id' => (int) $lockedStudent->getKey(),
                    'encrypted_password' => Crypt::encryptString($temporaryPassword),
                ], $copyExpiresAt);

                $lockedStudent->notify(new StudentTemporaryPasswordNotification($temporaryPassword, $copyPasswordUrl));
            });
        } catch (TransportExceptionInterface $exception) {
            report($exception);
            Cache::forget($copyCacheKey);

            return redirect()->route($profileRoute, $profileParameters)->withErrors([
                'email' => "The new password could not be emailed. The student's existing password has not been changed. Please try again.",
            ]);
        }

        return redirect()->route($profileRoute, $profileParameters)->with([
            'success' => 'A new temporary password was emailed to the student.',
            'temporary_password' => $temporaryPassword,
        ]);
    }

    public function showTemporaryPasswordCopy(Request $request, string $token): View|Response
    {
        if (! $request->hasValidSignature()) {
            return response()->view('auth.temporary-password-copy-expired', [], 403);
        }

        $copyData = Cache::get($this->temporaryPasswordCacheKey($token));

        if (
            ! is_array($copyData)
            || ! isset($copyData['user_id'], $copyData['encrypted_password'])
            || ! is_int($copyData['user_id'])
            || ! is_string($copyData['encrypted_password'])
        ) {
            abort(404);
        }

        $student = User::query()
            ->where('role', 'student')
            ->where('must_change_password', true)
            ->find($copyData['user_id']);

        if (! $student instanceof User) {
            abort(404);
        }

        $temporaryPassword = Crypt::decryptString($copyData['encrypted_password']);

        if (! Hash::check($temporaryPassword, $student->password)) {
            Cache::forget($this->temporaryPasswordCacheKey($token));

            abort(404);
        }

        return view('auth.temporary-password-copy', compact('temporaryPassword'));
    }

    public function showForcedPasswordChange(Request $request): View|RedirectResponse
    {
        $student = $request->user();
        abort_unless($student instanceof User, 403);

        if (! $student->must_change_password) {
            return redirect()->route('student.dashboard');
        }

        return view('student.password-change');
    }

    public function updateForcedPassword(ChangePasswordRequest $request): RedirectResponse
    {
        $student = $request->user();
        abort_unless($student instanceof User, 403);

        if (! $student->must_change_password) {
            return redirect()->route('student.dashboard');
        }

        $newPassword = $request->string('password')->toString();
        if (Hash::check($newPassword, $student->password)) {
            return back()->withErrors([
                'password' => 'Choose a new password instead of reusing the temporary password.',
            ]);
        }

        $student->forceFill([
            'password' => Hash::make($newPassword),
            'must_change_password' => false,
            'remember_token' => Str::random(60),
        ])->save();

        $request->session()->regenerate();

        return redirect()->route('student.dashboard')
            ->with('success', 'Your password has been updated.');
    }

    private function generateTemporaryPassword(): string
    {
        $onsets = [
            'b', 'bl', 'br', 'ch', 'cl', 'cr', 'd', 'dr', 'f', 'fl', 'fr', 'g', 'gl', 'gr',
            'h', 'j', 'k', 'l', 'm', 'n', 'p', 'pl', 'pr', 'r', 's', 'sh', 'sk', 'sl', 'sp',
            'st', 't', 'th', 'tr', 'tw', 'v', 'w', 'wh', 'wr', 'y', 'z',
        ];
        $vowels = ['a', 'e', 'i', 'o', 'u'];
        $word = '';

        for ($syllable = 0; $syllable < 5; $syllable++) {
            $word .= $onsets[random_int(0, count($onsets) - 1)];
            $word .= $vowels[random_int(0, count($vowels) - 1)];
        }

        return $word;
    }

    private function temporaryPasswordCacheKey(string $token): string
    {
        return 'student-temporary-password-copy:'.hash('sha256', $token);
    }

    private function authorizeStudentReset(User $staff, User $student): void
    {
        abort_unless($student->role === 'student', 404);

        if ($staff->role === 'super-admin') {
            return;
        }

        abort_unless(
            $staff->role === 'admin'
                && $student->course_id !== null
                && $staff->managesCourse((int) $student->course_id),
            404,
        );
    }
}
