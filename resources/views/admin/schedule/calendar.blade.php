@php
    $scheduleConfig = [
        'eventsUrl' => route('admin.schedule.events'),
        'storeUrl' => route('admin.schedule.store'),
        'entryUrl' => preg_replace('/\d+$/', '__ID__', route('admin.schedule.update', ['entry' => 1], false)),
        'csrf' => csrf_token(),
        'locale' => app()->getLocale(),
        'views' => ['dayGridMonth', 'dayGridWeek', 'listMonth'],
        'labels' => [
            'today' => __('admin.schedule_today'),
            'month' => __('admin.schedule_month'),
            'week' => __('admin.schedule_week'),
            'list' => __('admin.schedule_list'),
            'newTitle' => __('admin.schedule_new'),
            'editTitle' => __('admin.schedule_edit'),
            'deleteConfirm' => __('admin.schedule_delete_confirm'),
            'repeatNote' => __('admin.schedule_repeat_note'),
            'save' => __('admin.schedule_save'),
            'saving' => __('admin.schedule_saving'),
        ],
    ];
@endphp

<div class="schedule-board card p-4">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="schedule-legend">
            <span><i class="schedule-swatch is-event"></i>{{ __('admin.schedule_event') }}</span>
            <span><i class="schedule-swatch is-expense"></i>{{ __('admin.schedule_expense') }}</span>
        </div>
        <button type="button" class="btn-primary" id="schedule-new">{{ __('admin.schedule_new') }}</button>
    </div>
    <div id="schedule-calendar"></div>
</div>

<div id="schedule-modal" class="schedule-modal" hidden>
    <div class="schedule-modal-backdrop" data-close></div>
    <form id="schedule-form" class="schedule-modal-panel card p-5">
        <div class="flex items-start justify-between gap-3">
            <h2 id="schedule-form-title" class="text-lg font-bold">{{ __('admin.schedule_new') }}</h2>
            <button type="button" class="btn-secondary" data-close aria-label="{{ __('messages.close') }}">&times;</button>
        </div>

        <p id="schedule-form-error" class="schedule-form-error" hidden></p>

        <div class="mt-4">
            <div class="label">{{ __('admin.schedule_type') }}</div>
            <div class="schedule-types">
                <button type="button" class="schedule-type is-on" data-type="expense">{{ __('admin.schedule_expense') }}</button>
                <button type="button" class="schedule-type" data-type="event">{{ __('admin.schedule_event') }}</button>
            </div>
        </div>

        <label class="label mt-4" for="schedule-title">{{ __('admin.schedule_title') }}</label>
        <input id="schedule-title" class="input" maxlength="160" required>

        <label class="label mt-4" for="schedule-description">{{ __('admin.schedule_description') }}</label>
        <textarea id="schedule-description" class="input" rows="3" maxlength="5000"></textarea>

        <div class="label mt-4">{{ __('admin.schedule_dates') }}</div>
        <p id="schedule-range-label" class="mb-2 text-sm font-medium"></p>
        <div id="schedule-dates"></div>
        <input id="schedule-starts" type="hidden">
        <input id="schedule-ends" type="hidden">

        <label class="mt-4 flex items-center gap-2 text-sm">
            <input id="schedule-repeats" type="checkbox">
            <span>{{ __('admin.schedule_repeats') }}</span>
        </label>
        <p id="schedule-repeat-note" class="mt-1 text-xs text-[var(--color-text-muted)]" hidden>{{ __('admin.schedule_repeat_note') }}</p>

        <div class="mt-4 grid grid-cols-2 gap-3">
            <div>
                <label class="label" for="schedule-amount">{{ __('admin.schedule_price') }}</label>
                <input id="schedule-amount" class="input" inputmode="decimal" placeholder="0.00">
            </div>
            <div>
                <label class="label" for="schedule-currency">EUR / USD</label>
                <select id="schedule-currency" class="input">
                    <option value="EUR">EUR</option>
                    <option value="USD">USD</option>
                </select>
            </div>
        </div>
        <p class="mt-1 text-xs text-[var(--color-text-muted)]">{{ __('admin.schedule_price_optional') }}</p>

        <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
            <button type="button" class="btn-secondary text-red-600" id="schedule-delete" hidden>{{ __('admin.schedule_delete') }}</button>
            <div class="ml-auto flex gap-2">
                <button type="button" class="btn-secondary" data-close>{{ __('admin.schedule_cancel') }}</button>
                <button type="submit" class="btn-primary" id="schedule-save">{{ __('admin.schedule_save') }}</button>
            </div>
        </div>
    </form>
</div>

<script type="application/json" id="schedule-config">@json($scheduleConfig)</script>
<link rel="stylesheet" href="{{ asset('vendor/flatpickr/flatpickr.min.css') }}">
<script src="{{ asset('vendor/fullcalendar/index.global.min.js') }}"></script>
<script src="{{ asset('vendor/flatpickr/flatpickr.min.js') }}"></script>
<script src="{{ asset('vendor/flatpickr/bg.js') }}"></script>
<script src="{{ asset('vendor/schedule/calendar.js') }}"></script>

<style>
    .schedule-legend { display: flex; gap: 1rem; font-size: .875rem; }
    .schedule-legend span { display: inline-flex; align-items: center; gap: .4rem; }
    .schedule-swatch { width: .75rem; height: .75rem; border-radius: 999px; display: inline-block; }
    .schedule-swatch.is-event { background: #1d4ed8; }
    .schedule-swatch.is-expense { background: #b45309; }
    .schedule-total { font-size: 1rem; font-weight: 700; }
    .fc .fc-toolbar-chunk:nth-child(2) { display: flex; align-items: baseline; justify-content: center; gap: .75rem; flex-wrap: wrap; }
    .fc .fc-toolbar-title { font-size: 1.25rem; font-weight: 700; }
    .fc { --fc-border-color: var(--color-border); --fc-page-bg-color: var(--color-surface); --fc-neutral-bg-color: var(--color-surface-3); --fc-list-event-hover-bg-color: var(--color-surface-3); --fc-today-bg-color: color-mix(in srgb, #1d4ed8 12%, transparent); }
    .fc .fc-button { background: var(--color-surface); border-color: var(--color-border); color: var(--color-text); text-transform: none; font-weight: 600; box-shadow: none; }
    .fc .fc-button:hover { background: var(--color-surface-3); }
    .fc .fc-button-primary:not(:disabled).fc-button-active,
    .fc .fc-button-primary:not(:disabled):active { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
    .fc .fc-button:focus { box-shadow: none; }
    .fc .fc-col-header-cell-cushion,
    .fc .fc-daygrid-day-number,
    .fc .fc-list-day-text,
    .fc .fc-list-day-side-text { color: var(--color-text); }
    .schedule-modal[hidden] { display: none !important; }
    .schedule-modal { position: fixed; inset: 0; z-index: 80; display: flex; align-items: center; justify-content: center; padding: 1rem; }
    .schedule-modal-backdrop { position: absolute; inset: 0; background: rgb(15 23 42 / .45); }
    .schedule-modal-panel { position: relative; z-index: 1; width: 100%; max-width: 34rem; max-height: calc(100vh - 2rem); overflow: auto; }
    .schedule-form-error { margin-top: .75rem; color: #dc2626; font-size: .875rem; }
    .schedule-types { display: flex; gap: .5rem; }
    .schedule-type { border: 1px solid var(--color-border); background: var(--color-surface); color: var(--color-text); border-radius: .75rem; padding: .45rem .9rem; font-weight: 600; }
    .schedule-type.is-on[data-type="event"] { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
    .schedule-type.is-on[data-type="expense"] { background: #b45309; border-color: #b45309; color: #fff; }
    .flatpickr-calendar { background: var(--color-surface); border: 1px solid var(--color-border); border-radius: .75rem; box-shadow: none; color: var(--color-text); }
    .flatpickr-calendar.inline { width: 100%; max-width: 100%; }
    .flatpickr-months .flatpickr-month,
    .flatpickr-current-month,
    .flatpickr-current-month input.cur-year,
    .flatpickr-weekdays,
    .flatpickr-weekday { background: transparent; color: var(--color-text); fill: var(--color-text); }
    .flatpickr-day { color: var(--color-text); }
    .flatpickr-day.inRange { background: #dbeafe; border-color: #dbeafe; box-shadow: none; color: #1e3a8a; }
    .flatpickr-day.selected,
    .flatpickr-day.startRange,
    .flatpickr-day.endRange { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
    #schedule-dates .flatpickr-calendar { margin-top: .25rem; }
</style>
