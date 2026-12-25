@extends('layouts.admin')
@push('head')
    <style>
        table.tbl th.num, table.tbl td.acts { min-width: max-content; }
        table.tbl td.acts { display: flex; flex-wrap: wrap; justify-content: flex-end; align-items: center; gap: 6px; white-space: normal; }
        table.tbl td.acts form { display: inline-flex; flex-wrap: nowrap; align-items: center; gap: 6px; margin: 0; flex: 0 0 auto; }
        .users-table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    </style>
@endpush


@section('title', 'Roles | Resources Admin')
@section('page-title', 'User roles')

@section('content')
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-head"><h2>Create account</h2></div>
        <div class="card-body">
            <p style="margin:0 0 14px;color:#7e8299">Admin site accounts only (HQ admin, HQ staff, or Rally manager). They can sign in here with this email and password, even without Mashpia. If they later use Mashpia with the same email, the level you pick here will not be changed. Teachers and other Resources site visitors are not added to this list.</p>
            <form method="POST" action="{{ route('admin.roles.store') }}" style="display:flex;gap:10px 14px;align-items:flex-end;flex-wrap:wrap;margin:0">
                @csrf
                <label style="display:flex;flex-direction:column;gap:4px">First name
                    <input name="first_name" value="{{ old('first_name') }}" required style="height:32px;min-width:140px">
                </label>
                <label style="display:flex;flex-direction:column;gap:4px">Last name
                    <input name="last_name" value="{{ old('last_name') }}" required style="height:32px;min-width:140px">
                </label>
                <label style="display:flex;flex-direction:column;gap:4px">Email
                    <input name="email" type="email" value="{{ old('email') }}" required style="height:32px;min-width:200px">
                </label>
                <label style="display:flex;flex-direction:column;gap:4px">Phone
                    <input name="phone" type="tel" value="{{ old('phone') }}" maxlength="32" style="height:32px;min-width:140px">
                </label>
                <label style="display:flex;flex-direction:column;gap:4px">Password
                    <input name="password" type="password" required minlength="8" autocomplete="new-password" style="height:32px;min-width:140px">
                </label>
                <label style="display:flex;flex-direction:column;gap:4px">Confirm password
                    <input name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" style="height:32px;min-width:140px">
                </label>
                <label style="display:flex;flex-direction:column;gap:4px">School or organization
                    <input name="organization" value="{{ old('organization') }}" required style="height:32px;min-width:180px">
                </label>
                <label style="display:flex;flex-direction:column;gap:4px">Role in that place
                    <input name="organization_role" value="{{ old('organization_role') }}" required style="height:32px;min-width:160px">
                </label>
                <label style="display:flex;flex-direction:column;gap:4px">Role on site
                    <select name="role" style="height:32px">
                        @foreach ($createRoles as $role => $label)
                            <option value="{{ $role }}" @selected(old('role', 'hq_staff') === $role)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="btn">Create account</button>
            </form>
            <p style="margin:14px 0 0;color:#7e8299"><b style="color:#3f4254">Rally manager</b> only has access to Rallies (including picking the Rally of the Week) and Teacher progress. Every other screen is hidden and blocked, so an HQ admin sets their password here. It does not change what they see on the Resources site: that still comes from their Mashpia role.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>Admin users</h2><span class="sub">{{ $users->count() }} admin accounts</span></div>
        <div class="card-body users-table-wrap" style="padding-top:6px">
            <p style="margin:0 0 12px;color:#7e8299">This list is HQ admin, HQ staff, Rally managers, and Owners. People who only use the Resources site are on <a href="{{ route('admin.login-logs') }}">Resources logins</a>. A change you make here is set by hand, so signing in with Mashpia will not overwrite it. “Use Mashpia role” turns automatic updates back on. Nobody becomes HQ admin from Mashpia login; you can grant or remove HQ admin here (there must always be at least one). An Owner cannot be lowered or removed by any other admin; only an Owner can grant or remove the Owner flag. Changing someone to Teachers, Base commanders, or News site takes them off this list. Their account stays on Resources logins.</p>
            <table class="tbl">
                <thead>
                    <tr>
                        <th>First name</th>
                        <th>Last name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>School or organization</th>
                        <th>Role in that place</th>
                        <th>Role on site</th>
                        <th>Mashpia role</th>
                        <th class="num">Change role</th>
                    </tr>
                    <tr class="filters">
                        <td><input data-col="0" placeholder="First"></td>
                        <td><input data-col="1" placeholder="Last"></td>
                        <td><input data-col="2" placeholder="Email"></td>
                        <td></td>
                        <td><input data-col="4" placeholder="School"></td>
                        <td><input data-col="5" placeholder="Role there"></td>
                        <td><select data-col="6"><option value="">All</option>@foreach ($roles as $role => $label)<option>{{ $label }}</option>@endforeach</select></td>
                        <td><input data-col="7" placeholder="Mashpia"></td>
                        <td></td>
                    </tr>
                </thead>
                <tbody>
                @foreach ($users as $user)
                    <tr class="row">
                        <td class="primary">{{ $user->first_name ?: $user->name }}</td>
                        <td>{{ $user->last_name }}</td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->phone ?: '—' }}</td>
                        <td>{{ $user->organization ?: '—' }}</td>
                        <td>{{ $user->organization_role ?: '—' }}</td>
                        <td>
                            <span class="pill {{ ['hq_admin' => 'blue', 'hq_staff' => 'purple', 'rally_manager' => 'grey', 'base' => 'grey', 'news' => 'orange'][$user->role] ?? '' }}">{{ $user->roleName() }}</span>
                            @if ($user->isOwner()) <span class="pill red">Owner</span>
                            @elseif ($user->role_locked) <span class="pill orange">set by hand</span>
                            @else <span class="pill">automatic</span>
                            @endif
                        </td>
                        <td>{{ $user->mashpia_role ?: '—' }}</td>
                        <td class="acts">
                            @php $locked = $user->isOwner() || $user->is(auth()->user()); @endphp
                            <form method="POST" action="{{ route('admin.roles.update', $user) }}">
                                @csrf
                                @method('PUT')
                                <select name="role" style="height:32px" @disabled($locked) title="{{ $user->isOwner() ? 'Owner account: always HQ admin' : ($locked ? 'You can\'t change your own role' : 'Change role') }}">
                                    @foreach ($roles as $role => $label)
                                        <option value="{{ $role }}" @selected($user->role === $role)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="act" title="Save role" @disabled($locked)><svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg></button>
                            </form>
                            @if (! $locked && $user->mashpia_role)
                                <form method="POST" action="{{ route('admin.roles.reset', $user) }}">
                                    @csrf
                                    <button type="submit" class="act text" title="Use Mashpia role (automatic)">Use Mashpia role</button>
                                </form>
                            @endif
                            @if (auth()->user()->isOwner() && ! $user->is(auth()->user()))
                                @if ($user->isOwner())
                                    @if (auth()->user()->canRemoveOwner($user))
                                        <form method="POST" action="{{ route('admin.roles.owner', $user) }}">
                                            @csrf
                                            <input type="hidden" name="owner" value="0">
                                            <button type="submit" class="act text" title="Remove Owner">Remove Owner</button>
                                        </form>
                                    @endif
                                @else
                                    <form method="POST" action="{{ route('admin.roles.owner', $user) }}">
                                        @csrf
                                        <input type="hidden" name="owner" value="1">
                                        <button type="submit" class="act text" title="Make Owner">Make Owner</button>
                                    </form>
                                @endif
                            @endif
                            @php
                                $me = auth()->user();
                                $canEdit = ! $user->isOwner() || $user->is($me) || $me->canRemoveOwner($user);
                                $canDelete = ! $user->is($me) && ! $user->isOwnerByEmail() && (! $user->isOwner() || $me->canRemoveOwner($user)) && ! $user->isLastHqAdmin();
                            @endphp
                            @if ($canEdit)
                                <button type="button" class="act text" title="Edit" onclick="var r=document.getElementById('edit-{{ $user->id }}');r.hidden=!r.hidden">Edit</button>
                            @endif
                            @if ($canDelete)
                                <form method="POST" action="{{ route('admin.roles.destroy', $user) }}" onsubmit="return confirm('Delete {{ addslashes($user->email) }}? This cannot be undone.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="act text" title="Delete user">Delete</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                    @if ($canEdit)
                        <tr id="edit-{{ $user->id }}" class="edit-row" hidden>
                            <td colspan="9">
                                <form method="POST" action="{{ route('admin.roles.details', $user) }}" style="display:flex;gap:10px 14px;align-items:flex-end;flex-wrap:wrap;margin:0">
                                    @csrf
                                    @method('PUT')
                                    <label style="display:flex;flex-direction:column;gap:4px">First name
                                        <input name="first_name" value="{{ $user->first_name ?: $user->name }}" required maxlength="80" style="height:32px;min-width:140px">
                                    </label>
                                    <label style="display:flex;flex-direction:column;gap:4px">Last name
                                        <input name="last_name" value="{{ $user->last_name }}" required maxlength="80" style="height:32px;min-width:140px">
                                    </label>
                                    <label style="display:flex;flex-direction:column;gap:4px">Email
                                        <input name="email" type="email" value="{{ $user->email }}" required style="height:32px;min-width:200px" @readonly($user->isOwnerByEmail()) title="{{ $user->isOwnerByEmail() ? 'Set in the server settings' : 'Email' }}">
                                    </label>
                                    <label style="display:flex;flex-direction:column;gap:4px">Phone
                                        <input name="phone" type="tel" value="{{ $user->phone }}" maxlength="32" style="height:32px;min-width:140px">
                                    </label>
                                    <label style="display:flex;flex-direction:column;gap:4px">School or organization
                                        <input name="organization" value="{{ $user->organization }}" required maxlength="160" style="height:32px;min-width:180px">
                                    </label>
                                    <label style="display:flex;flex-direction:column;gap:4px">Role in that place
                                        <input name="organization_role" value="{{ $user->organization_role }}" required maxlength="120" style="height:32px;min-width:160px">
                                    </label>
                                    <label style="display:flex;flex-direction:column;gap:4px">Role on site
                                        <select name="role" style="height:32px" @disabled($locked)>
                                            @foreach ($roles as $role => $label)
                                                <option value="{{ $role }}" @selected($user->role === $role)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label style="display:flex;flex-direction:column;gap:4px">New password
                                        <input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Leave blank to keep" style="height:32px;min-width:140px">
                                    </label>
                                    <label style="display:flex;flex-direction:column;gap:4px">Confirm new password
                                        <input name="password_confirmation" type="password" minlength="8" autocomplete="new-password" style="height:32px;min-width:140px">
                                    </label>
                                    <button type="submit" class="btn">Save</button>
                                </form>
                            </td>
                        </tr>
                    @endif
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection