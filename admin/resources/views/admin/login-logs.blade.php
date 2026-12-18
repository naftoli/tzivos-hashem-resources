@extends('layouts.admin')

@section('title', 'Resources logins | Resources Admin')
@section('page-title', 'Resources logins')

@section('content')
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-head">
            <h2>Sign-ins</h2>
            <span class="sub">{{ $logs->count() }}{{ $truncated ? '+' : '' }} shown</span>
            <div class="tabs">
                <a href="{{ route('admin.login-logs', array_filter(['q' => $q])) }}" @class(['on' => ! $status])>All</a>
                <a href="{{ route('admin.login-logs', array_filter(['status' => 'allowed', 'q' => $q])) }}" @class(['on' => $status === 'allowed'])>Got in</a>
                <a href="{{ route('admin.login-logs', array_filter(['status' => 'denied', 'q' => $q])) }}" @class(['on' => $status === 'denied'])>Denied</a>
            </div>
        </div>
        <div class="card-body" style="padding-top:14px">
            <p style="margin:0 0 14px;color:#7e8299">Who signed in to the Resources site, and who tried to sign in to the admin. Got in means they were allowed. Denied means they were turned away. A Resources site visit in the same half hour updates “last seen” instead of adding another row.</p>
            <form method="GET" action="{{ route('admin.login-logs') }}" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin:0 0 16px">
                @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                <label style="display:flex;flex-direction:column;gap:4px;flex:1;min-width:220px">Search
                    <input name="q" value="{{ $q }}" placeholder="Name, email, or role" style="height:36px">
                </label>
                <button type="submit" class="btn">Search</button>
                @if ($q !== '' || $status)
                    <a class="btn light" href="{{ route('admin.login-logs') }}">Clear</a>
                @endif
            </form>
            @if ($truncated)
                <p class="muted" style="margin:0 0 10px">Showing the latest 200. Search to narrow it down.</p>
            @endif
            <div style="overflow-x:auto">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Mashpia role</th>
                            <th>Site role</th>
                            <th>Where</th>
                            <th>Result</th>
                            <th>Why</th>
                            <th>When</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($logs as $log)
                        <tr class="row">
                            <td class="primary">{{ $log->name ?: '—' }}</td>
                            <td>{{ $log->email ?: '—' }}</td>
                            <td>{{ $log->mashpia_role ?: '—' }}</td>
                            <td>{{ $log->site_role ? \App\Models\User::roleLabel($log->site_role) : '—' }}</td>
                            <td><span class="pill {{ $log->target === 'admin_site' ? 'purple' : 'blue' }}">{{ $log->targetName() }}</span></td>
                            <td><span class="pill {{ $log->status === 'denied' ? 'red' : '' }}">{{ $log->statusName() }}</span></td>
                            <td>{{ $log->reason }}</td>
                            <td>
                                {{ $log->created_at->timezone(config('admin.timezone'))->format('M j, Y g:i A') }}
                                @if ($log->last_seen_at && $log->last_seen_at->gt($log->created_at->copy()->addMinute()))
                                    <br><span class="muted">Last seen {{ $log->last_seen_at->timezone(config('admin.timezone'))->format('M j, Y g:i A') }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="8">{{ $q !== '' ? 'No sign-ins match that search.' : ($status === 'denied' ? 'Nobody was denied.' : ($status === 'allowed' ? 'Nobody got in yet.' : 'No sign-ins yet.')) }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($status === null)
        <div class="card">
            <div class="card-head"><h2>Accounts on file</h2><span class="sub">{{ $visitors->count() }}</span></div>
            <div class="card-body" style="padding-top:6px">
                <p style="margin:0 0 12px;color:#7e8299">These people already have an account, but they cannot use the admin site, so they are not on User roles. New visitors are not added here. A role you set by hand is what the Resources site uses for them.</p>
                <div style="overflow-x:auto">
                    <table class="tbl">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Mashpia role</th>
                                <th>Site role</th>
                                <th class="num">Change role</th>
                            </tr>
                        </thead>
                        <tbody>
                        @forelse ($visitors as $user)
                            <tr class="row">
                                <td class="primary">{{ $user->name ?: '—' }}</td>
                                <td>{{ $user->email }}</td>
                                <td>{{ $user->mashpia_role ?: '—' }}</td>
                                <td>
                                    <span class="pill {{ ['base' => 'grey', 'news' => 'orange'][$user->role] ?? '' }}">{{ $user->roleName() }}</span>
                                    @if ($user->role_locked) <span class="pill orange">set by hand</span>
                                    @else <span class="pill">automatic</span>
                                    @endif
                                </td>
                                <td class="acts">
                                    <form method="POST" action="{{ route('admin.roles.update', $user) }}">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="back" value="logins">
                                        <select name="role" style="height:32px" title="Change the role the Resources site uses">
                                            @foreach ($roles as $role => $label)
                                                <option value="{{ $role }}" @selected($user->role === $role)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="act" title="Save role"><svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg></button>
                                    </form>
                                    @if ($user->mashpia_role)
                                        <form method="POST" action="{{ route('admin.roles.reset', $user) }}">
                                            @csrf
                                            <input type="hidden" name="back" value="logins">
                                            <button type="submit" class="act text" title="Use Mashpia role (automatic)">Use Mashpia role</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.roles.destroy', $user) }}" onsubmit="return confirm('Delete {{ addslashes($user->email) }}? This cannot be undone.')">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="back" value="logins">
                                        <button type="submit" class="act text" title="Delete this account">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="empty" colspan="5">{{ $q !== '' ? 'No accounts on file match that search.' : 'No Resources site accounts on file.' }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
@endsection
