{{-- Pass $notices (from TimesheetNotices) and $heading; set $showEmpty to say "all caught up" instead of hiding the card. --}}
@if($notices || ! empty($showEmpty))
    <div class="card">
        <div class="card-header"><h5>{{ $heading }}</h5></div>
        <div class="card-body">
            @forelse($notices as $notice)
                <div class="notice notice--{{ $notice['tone'] }}">
                    <span class="notice-icon" aria-hidden="true"><i class="bi {{ $notice['icon'] }}"></i></span>
                    <p class="notice-text">{{ $notice['message'] }}</p>
                    <a href="{{ $notice['url'] }}" @class(['btn btn-sm', 'btn-gst' => in_array($notice['tone'], ['danger', 'warning'], true), 'btn-light' => ! in_array($notice['tone'], ['danger', 'warning'], true)])>{{ $notice['action'] }}</a>
                </div>
            @empty
                <div class="notice notice--success">
                    <span class="notice-icon" aria-hidden="true"><i class="bi bi-check2-all"></i></span>
                    <p class="notice-text">You're all caught up. No timesheets need your attention.</p>
                </div>
            @endforelse
        </div>
    </div>
@endif
