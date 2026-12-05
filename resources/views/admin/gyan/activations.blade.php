<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Gyan Activations - Sargam 2.0</title>
<style>
    body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; margin: 0; background: #f4f5f7; color: #1d2330; font-size: 14px; }
    main { max-width: 1200px; margin: 0 auto; padding: 16px; }
    h1 { font-size: 20px; margin: 8px 0 12px; }
    .card { background: #fff; border: 1px solid #dde1e7; border-radius: 8px; padding: 14px 16px; margin-bottom: 16px; overflow-x: auto; }
    table { border-collapse: collapse; width: 100%; }
    th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #eceff3; vertical-align: top; word-break: break-word; }
    th { color: #4a5263; font-weight: 600; }
    .pill { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 12px; font-weight: 600; background: #eceff3; }
    .activated { background: #e7f6ec; color: #106b3a; } .failed { background: #fdeceb; color: #9a1d14; } .exists { background: #fff4d6; color: #8a5a00; }
    .counts span { margin-right: 14px; }
    .fail { color: #b42318; }
    code { font-size: 12px; }
</style>
</head>
<body>
<main>
    <h1>Gyan account activations</h1>

    <div class="card">
        <p>Public page: <code>{{ url('gyan/activate') }}</code> —
            <strong>{{ $enabled ? 'ENABLED' : 'disabled (GYAN_ACTIVATION_ENABLED=false)' }}</strong></p>
        @if ($tableMissing)
            <p class="fail">Table ldap_user_sync does not exist yet — run the migration.</p>
        @endif
        @foreach ($problems as $p)
            <p class="fail">&#10007; {{ $p }}</p>
        @endforeach
        <p class="counts">
            @foreach (['activated', 'failed', 'exists', 'pending'] as $s)
                <span><span class="pill {{ $s }}">{{ $s }}</span> {{ $counts[$s] ?? 0 }}</span>
            @endforeach
        </p>
    </div>

    <div class="card">
        <table>
            <thead>
                <tr><th>Username</th><th>Status</th><th>AD DN</th><th>Password stored</th><th>Attempts</th><th>Last attempt</th><th>Activated</th><th>Error</th></tr>
            </thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td>{{ $r->user_name }}</td>
                    <td><span class="pill {{ $r->status }}">{{ $r->status }}</span></td>
                    <td><code>{{ $r->ldap_dn }}</code></td>
                    <td>{{ $r->password_stored ? 'Yes (encrypted)' : 'No' }}</td>
                    <td>{{ $r->attempts }}</td>
                    <td>{{ $r->last_attempt_at }}</td>
                    <td>{{ $r->activated_at }}</td>
                    <td>@if ($r->error_category)<strong>{{ $r->error_category }}</strong>@if ($r->error_code !== null) (LDAP {{ $r->error_code }})@endif<br>@endif{{ $r->error_message }}</td>
                </tr>
            @empty
                <tr><td colspan="8">No activation attempts yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
