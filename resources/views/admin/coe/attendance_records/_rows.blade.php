{{-- Attendance Records rows, one per OT × paper: the page and its filter reloads (JSON) both render this.
     Kept small and on few lines (tester 2026-12-21: slow page; a row was ~2.8 KB). The label wraps its
     radio, so no ids; the radio name is the paper + OT, unique across reloads. --}}
@foreach ($rows as $r)
@php
    $who = trim($r['name'].($r['ot_code'] !== '' ? ' - '.$r['ot_code'] : ''));
    $dis = $r['locked'] ? ' disabled' : '';
@endphp
<tr data-attendance="{{ $r['status'] ?? 'none' }}" data-key="{{ $r['key'] }}" data-student="{{ $r['student'] }}" data-initial="{{ $r['status'] ?? '' }}"@if ($r['locked']) data-locked="1"@endif><td>{{ $r['roll'] !== '' ? $r['roll'] : '—' }}</td><td>{{ $who !== '' ? $who : '—' }}</td><td>{{ $r['course'] }}</td><td>{{ $r['subject'] }} — {{ $r['component'] }}<div class="arc-sub">{{ $r['drive'] }}</div></td><td>{{ $r['topic'] !== '' ? $r['topic'] : '—' }}</td><td data-order="{{ $r['sort'] ?? '' }}" class="text-nowrap">{{ $r['day'] ? \Carbon\Carbon::parse($r['day'])->format('d/m/Y') : '—' }}@if ($r['time'] ?? null)<div class="arc-sub">{{ $r['time'] }}</div>@endif</td><td data-export-empty="Not marked"@if ($r['locked']) class="arc-locked"@endif><div class="arc-att"><label><input type="radio" class="form-check-input arc-radio" name="a{{ $r['key'] }}-{{ $r['student'] }}" value="present" data-label="Present"{{ $r['status'] === 'present' ? ' checked' : '' }}{{ $dis }}>Present</label><label><input type="radio" class="form-check-input arc-radio" name="a{{ $r['key'] }}-{{ $r['student'] }}" value="absent" data-label="Absent"{{ $r['status'] === 'absent' ? ' checked' : '' }}{{ $dis }}>Absent</label>@if ($r['locked'])<i class="bi bi-lock-fill coe-no-export"></i>@endif</div></td><td><input type="text" class="form-control arc-remark" value="{{ $r['remarks'] }}" maxlength="{{ $remarksMax }}" data-initial="{{ $r['remarks'] }}" placeholder="Optional Notes" autocomplete="off"{{ $dis }}></td></tr>
@endforeach
