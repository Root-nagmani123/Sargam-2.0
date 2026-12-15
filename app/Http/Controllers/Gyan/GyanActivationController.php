<?php

namespace App\Http\Controllers\Gyan;

use App\Http\Controllers\Controller;
use App\Services\Gyan\GyanActivationService;
use Illuminate\Http\Request;

/**
 * Public "Activate your Gyan account" page. 404 unless GYAN_ACTIVATION_ENABLED.
 */
class GyanActivationController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(config('gyan.enabled'), 404);

            return $next($request);
        });
    }

    public function show()
    {
        return view('gyan.activate', ['outcome' => session('gyan_outcome')]);
    }

    public function activate(Request $request, GyanActivationService $service)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'max:128'],
            'captcha' => ['required', 'captcha'],
        ], [
            'captcha.captcha' => 'The verification code is incorrect.',
        ]);

        $outcome = $service->activate($data['username'], $data['password'], (string) $request->ip());

        // Password is never flashed back (Laravel excludes "password" from old input).
        return redirect()->route('gyan.activate')
            ->withInput($request->only('username'))
            ->with('gyan_outcome', $outcome);
    }
}
