@extends('admin.admin_layout')

@php
    $roleLabels = [
        \App\Models\Role::SUPER_ADMIN => ['SuperAdmin', 'info'],
        \App\Models\Role::ADMIN => ['Admin', 'active'],
        \App\Models\Role::EMPLOYEE => ['Employee', 'positive'],
        \App\Models\Role::APPROVER => ['Approver', 'info'],
        \App\Models\Role::HR => ['HR', 'info'],
        \App\Models\Role::APPLICANT => ['Applicant', 'neutral'],
    ];
    $label = fn (?string $role) => $roleLabels[$role][0] ?? ($role ?: 'No role');
@endphp

@section('title', 'Roles')

@section('main_content')

    @component('admin._page_header', [
        'eyebrow' => 'Admin',
        'title' => 'Roles',
        'subtitle' => 'Give people their role. Approvers and HR review timesheets. SuperAdmin access is only granted from the server command line.',
    ])
    @endcomponent

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form action="{{ route('admin.roles') }}" method="GET" class="row g-3">
                <div class="col-md-4">
                    <label for="q" class="form-label">Search name or email</label>
                    <input type="search" class="form-control" id="q" name="q" value="{{ $search }}">
                </div>
                <div class="col-md-3">
                    <label for="role" class="form-label">Role</label>
                    <select class="form-select" id="role" name="role">
                        <option value="">All</option>
                        <option value="admin" @selected($filter === 'admin')>Admins</option>
                        <option value="superadmin" @selected($filter === 'superadmin')>SuperAdmins</option>
                        <option value="employee" @selected($filter === 'employee')>Employees</option>
                        <option value="approver" @selected($filter === 'approver')>Approvers</option>
                        <option value="hr" @selected($filter === 'hr')>HR</option>
                        <option value="applicant" @selected($filter === 'applicant')>Applicants</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-gst me-2">
                        <i class="bi bi-search me-1"></i> Filter
                    </button>
                    <a href="{{ route('admin.roles') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Users -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Email verified</th>
                            <th>Joined</th>
                            <th class="text-end">Role change</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $user)
                            @php $role = $user->role?->role_name; @endphp
                            <tr>
                                <td class="cell-title">{{ $user->name }}</td>
                                <td>{{ $user->email }}</td>
                                <td>
                                    <span class="status-badge status-badge--{{ $roleLabels[$role][1] ?? 'danger' }}">{{ $label($role) }}</span>
                                </td>
                                <td>
                                    @if($user->hasVerifiedEmail())
                                        <i class="bi bi-check-circle text-success"></i> Yes
                                    @else
                                        <span class="text-muted">No</span>
                                    @endif
                                </td>
                                <td>{{ $user->created_at?->format('M j, Y') }}</td>
                                <td class="text-end">
                                    @if($user->is(auth()->user()))
                                        <span class="text-muted small">This is you</span>
                                    @elseif($role === \App\Models\Role::SUPER_ADMIN)
                                        <span class="text-muted small">Managed on the server</span>
                                    {{-- Staff who changed their email are unverified but can still be moved back to applicant. --}}
                                    @elseif($user->hasVerifiedEmail() || in_array($role, \App\Models\Role::STAFF, true))
                                        <form action="{{ route('admin.roles.update', $user) }}" method="POST" class="d-inline-flex align-items-center gap-2"
                                              onsubmit="return confirm(@js('Change ' . $user->name . ' (' . $user->email . ') to ') + this.role.options[this.role.selectedIndex].text + '?')">
                                            @csrf
                                            @method('PUT')
                                            <select name="role" class="form-select form-select-sm w-auto" aria-label="Role for {{ $user->name }}">
                                                @foreach($assignable as $value => $name)
                                                    <option value="{{ $value }}" @selected($role === $value)
                                                            @disabled($value !== \App\Models\Role::APPLICANT && ! $user->hasVerifiedEmail())>{{ $name }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-gst">Change</button>
                                        </form>
                                    @else
                                        <button type="button" class="btn btn-sm btn-outline-secondary" disabled
                                                title="They must verify their email first">
                                            Change role
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No users match.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($users->hasPages())
            <div class="card-footer">{{ $users->links() }}</div>
        @endif
    </div>

    <!-- History -->
    <div class="card">
        <div class="card-header"><h5 class="mb-0">Recent role changes</h5></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>User</th>
                            <th>Change</th>
                            <th>By</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($changes as $change)
                            <tr>
                                <td>{{ $change->created_at->format('M j, Y g:i A') }}</td>
                                <td>{{ $change->user_email }}</td>
                                <td>{{ $label($change->from_role) }} &rarr; {{ $label($change->to_role) }}</td>
                                <td>{{ $change->source === 'console' ? 'Server command' : ($change->changed_by_email ?? 'Deleted user') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-3">No role changes yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

@endsection
