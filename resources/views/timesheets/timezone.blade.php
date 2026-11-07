@extends('admin.admin_layout')

@section('title', 'Your time zone')

@section('main_content')
    @component('admin._page_header', [
        'eyebrow' => 'Timesheets',
        'title' => 'Set your time zone',
        'subtitle' => 'Your timesheet week and its deadline follow your local clock. You only do this once, and can change it later in your profile.',
    ])
    @endcomponent

    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.profile.timezone') }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="first_time" value="1">
                        <div class="mb-3">
                            <label for="timezone" class="form-label">Your time zone</label>
                            @include('timesheets._timezone_select', ['selected' => old('timezone', $user->timezone)])
                            <div class="form-text" data-timezone-hint hidden>Picked from your browser. Change it if it is wrong.</div>
                        </div>
                        <button type="submit" class="btn btn-gst">Save and continue</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
<script>
(function () {
    var select = document.getElementById('timezone');
    if (select.value) return;

    var zone;
    try { zone = Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) { return; }

    var listed = Array.prototype.some.call(select.options, function (option) { return option.value === zone; });
    if (listed) {
        select.value = zone;
        document.querySelector('[data-timezone-hint]').hidden = false;
    }
})();
</script>
@endsection
