<?php

namespace App\Http\Controllers;

use App\Models\CoursePicAssignment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    public const NON_PIC_MESSAGE = 'Mohon maaf, Bapak/Ibu bukan PIC pengisi soal ujian. Silakan hubungi SCC untuk penugasan PIC.';

    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (!Auth::attempt($credentials)) {
            return back()->withErrors(['email' => 'The email or password is incorrect.'])->onlyInput('email');
        }

        $user = Auth::user();

        // A lecturer can only use the app after SCC has assigned them as PIC.
        if ($user->isLecturer() && !CoursePicAssignment::where('lecturer_id', $user->id)->exists()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->with('non_pic_popup', self::NON_PIC_MESSAGE)
                ->withInput($request->only('email'));
        }

        $request->session()->regenerate();

        // First login: force the change-password page (it shows the reminder popup).
        if ($user->must_change_password) {
            return redirect()->route('password.change.form');
        }

        // "/" sends each role to its default page.
        return redirect('/');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    /** Forgot password: reset directly on the web page, no email is sent. */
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

        $user->password = $validated['password']; // hashed by the model cast
        $user->must_change_password = false;
        $user->setRememberToken(Str::random(60));
        $user->save();

        return redirect()->route('login')->with('status', 'Password updated. You can now log in with your new password.');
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
