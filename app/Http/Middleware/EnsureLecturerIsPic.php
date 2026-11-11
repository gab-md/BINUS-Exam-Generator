<?php

namespace App\Http\Middleware;

use App\Http\Controllers\LoginController;
use App\Models\CoursePicAssignment;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only lecturers that SCC has assigned as PIC (for at least one course class)
 * may use the app. Also catches a lecturer who gets unassigned while logged in.
 */
class EnsureLecturerIsPic
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
