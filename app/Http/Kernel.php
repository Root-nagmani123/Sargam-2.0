<?php

namespace App\Http;

use App\Http\Middleware\AppRememberedLogin;
use App\Http\Middleware\ApplyFileLink;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\BindSessionToUserAgent;
use App\Http\Middleware\LogoutAfterPasswordChange;
use App\Http\Middleware\LogoutClosedAccount;
use App\Http\Middleware\BlockFcFormBuilderAction;
use App\Http\Middleware\BlockFcFormBuilderDelete;
use App\Http\Middleware\CompressResponse;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\EnforceIdleLimit;
use App\Http\Middleware\EnsureDirectoryExportAccess;
use App\Http\Middleware\EnsureFcActivityCoordinator;
use App\Http\Middleware\EnsureFcActivityMatrixAccess;
use App\Http\Middleware\EnsureFcRegAdmin;
use App\Http\Middleware\EnsureIssueReportsAdmin;
use App\Http\Middleware\EnsureMemberPiiAccess;
use App\Http\Middleware\EnsureMemberRecordAccess;
use App\Http\Middleware\EnsureMenuPermission;
use App\Http\Middleware\EnsureMemoNoticeManager;
use App\Http\Middleware\EnsureRoleAssigned;
use App\Http\Middleware\FcAuth;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrimStrings;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\VerifyCsrfToken;
use Fruitcake\Cors\HandleCors;
use Illuminate\Auth\Middleware\AuthenticateWithBasicAuth;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        // \App\Http\Middleware\TrustHosts::class,
        TrustProxies::class,
        HandleCors::class,
        PreventRequestsDuringMaintenance::class,
        ValidatePostSize::class,
        TrimStrings::class,
        ConvertEmptyStringsToNull::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            // Outermost: gzips the finished response (no-op when the web server
            // already compressed it). FC form pages compress ~13x.
            CompressResponse::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            // Serve an app file link (?_fl=) on a throwaway copy of the user's session.
            // Must run before BindSessionToUserAgent: it never reads the incoming cookie.
            ApplyFileLink::class,
            // \Illuminate\Session\Middleware\AuthenticateSession::class,
            // Reject a session cookie replayed from a different browser (copied-cookie
            // hijacking). Runs right after the session is available.
            BindSessionToUserAgent::class,
            // End sessions still open for an account whose deletion was approved.
            LogoutClosedAccount::class,
            // Android app: finish a remembered sign-in (roles, inactive check) and keep it alive.
            AppRememberedLogin::class,
            // End the account's other sessions once its password changes.
            LogoutAfterPasswordChange::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            SecurityHeaders::class,
            // Per-request inactivity limit: SESSION_LIFETIME everywhere, longer only on the
            // screens listed in config/idle_timeout.php (innermost, so SecurityHeaders wraps it).
            EnforceIdleLimit::class,
        ],

        'api' => [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            SubstituteBindings::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array<string, class-string|string>
     */
    protected $routeMiddleware = [
        'auth' => Authenticate::class,
        'auth.basic' => AuthenticateWithBasicAuth::class,
        'cache.headers' => SetCacheHeaders::class,
        'can' => Authorize::class,
        'ensure.role' => EnsureRoleAssigned::class,
        'fc.auth' => FcAuth::class,
        'guest' => RedirectIfAuthenticated::class,
        'password.confirm' => RequirePassword::class,
        'signed' => ValidateSignature::class,
        'throttle' => ThrottleRequests::class,
        'verified' => EnsureEmailIsVerified::class,
        'fc.activity.coordinator' => EnsureFcActivityCoordinator::class,
        'fc.activity.matrix' => EnsureFcActivityMatrixAccess::class,
        'fc.activity.staff' => \App\Http\Middleware\EnsureFcActivityStaff::class,
        'fc.reg.admin' => EnsureFcRegAdmin::class,
        'fc.builder.delete' => BlockFcFormBuilderDelete::class,
        'issue.reports.admin' => EnsureIssueReportsAdmin::class,
        // Convenience alias only. routes/web.php references EnsureDirectoryExportAccess
        // by class (PR #317 F-028: a merge dropped this line and every export 500'd).
        'directory.export' => EnsureDirectoryExportAccess::class,
        'member.pii' => EnsureMemberPiiAccess::class,
        'member.record' => EnsureMemberRecordAccess::class,
        'memo.notice.manager' => EnsureMemoNoticeManager::class,
        'fc.builder.action' => BlockFcFormBuilderAction::class,
        // Convenience alias only. routes/web.php references EnsureMenuPermission by
        // class, so losing this line in a conflict cannot ungate a route.
        'menu.permission' => EnsureMenuPermission::class,
    ];
}
