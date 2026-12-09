<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStudentPasswordChange
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->role === 'student'
            && $request->user()->must_change_password
            && ! $request->routeIs('student.password.change', 'student.password.update')) {
            return redirect()->route('student.password.change');
        }

        return $next($request);
    }
}
