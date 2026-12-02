<?php

namespace App\Http\Controllers;

use App\Models\CoursePicAssignment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    public const NON_PIC_MESSAGE = 'Sorry, you are not assigned as a PIC for exam questions. Please contact SCC for PIC assignment.';

    public function showLogin(Request $request)
    {
        $role = $request->query('as', 'lecturer');
        if (!in_array($role, ['lecturer', 'scc', 'deputy'], true)) {
            $role = 'lecturer';
        }

        return view('auth.login', compact('role'));
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (!Auth::attempt($credentials)) {
            return back()->withErrors(['email' => 'The email or password is incorrect.'])->onlyInput('email', 'login_as');
        }

        $user = Auth::user();
        $loginAs = $request->input('login_as', 'lecturer');

        if ($loginAs === 'lecturer' && !$user->isLecturer()) {
            Auth::logout();
            return back()->withErrors(['email' => 'This login is for Lecturers only. Please use Login as SCC or Login as Deputy below.'])->onlyInput('email', 'login_as');
        }
        if ($loginAs === 'scc' && $user->role !== 'scc') {
            Auth::logout();
            return back()->withErrors(['email' => 'This login is for SCC only.'])->onlyInput('email', 'login_as');
        }
        if ($loginAs === 'deputy' && $user->role !== 'deputy') {
            Auth::logout();
            return back()->withErrors(['email' => 'This login is for Deputy only.'])->onlyInput('email', 'login_as');
        }

        if ($user->isLecturer() && !$user->isPic()){
            Auth::logout();
            return back()->withErrors(['email' => self::NON_PIC_MESSAGE])->onlyInput('email', 'login_as');
        }

        $request->session()->regenerate();

        $markerFile = storage_path('framework/server_started_at');
        if (file_exists($markerFile)) {
            $request->session()->put('server_started_at', (int) @file_get_contents($markerFile));
        }

        if ($user->must_change_password) {
            return redirect()->route('password.change.form');
        }

        return redirect('/');
    }

    public function logout(Request $request)
    {
        $role = $request->user()?->role;

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (in_array($role, ['scc', 'deputy'], true)) {
            return redirect()->route('login', ['as' => $role]);
        }

        return redirect()->route('login');
    }

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function resetPasswordInPage(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::where('email', $validated['email'])->first();
        if (!$user) {
            return back()->withErrors(['email' => 'No account was found with that email address.'])->onlyInput('email');
        }

        $user->password = $validated['password'];
        $user->must_change_password = false;
        $user->setRememberToken(Str::random(60));
        $user->save();

        $as = $request->input('as', 'lecturer');
        $loginParams = in_array($as, ['scc', 'deputy'], true) ? ['as' => $as] : [];

        return redirect()->route('login', $loginParams)
            ->with('status', 'Password updated. You can now log in with your new password.')
            ->withInput(['email' => $validated['email']]);
    }

    public function showChangePassword()
    {
        return view('auth.change-password');
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();
        $user->password = $validated['password'];
        $user->must_change_password = false;
        $user->save();

        return redirect('/')->with('success', 'Password changed.');
    }
}
