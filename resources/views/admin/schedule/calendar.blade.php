@php
    $scheduleConfig = [
        'eventsUrl' => route('admin.schedule.events'),
        'storeUrl' => route('admin.schedule.store'),
        'entryUrl' => preg_replace('/\d+$/', '__ID__', route('admin.schedule.update', ['entry' => 1], false)),
        'completeUrl' => preg_replace('/\d+(?=\/complete$)/', '__ID__', route('admin.schedule.complete', ['entry' => 1], false)),
        'csrf' => csrf_token(),
        'locale' => app()->getLocale(),
        'palette' => \App\Models\ScheduleEntry::PALETTE,
        'views' => ['dayGridMonth', 'dayGridWeek', 'summary'],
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
            'paid' => __('admin.schedule_paid'),
            'empty' => __('admin.schedule_list_empty'),
        ],
    ];
@endphp

<div class="schedule-board card p-4 is-summary" id="schedule-board">
    <div class="mb-4 flex flex-wrap items-center justify-end gap-3">
        <button type="button" class="btn-primary" id="schedule-new">{{ __('admin.schedule_new') }}</button>
    </div>
    <div id="schedule-calendar"></div>
    <div id="schedule-summary" class="schedule-summary" hidden></div>
</div>

<div id="schedule-modal" class="schedule-modal" hidden>
    <div class="schedule-modal-backdrop" data-close></div>
    <form id="schedule-form" class="schedule-modal-panel card">
        <div class="schedule-modal-head">
            <div class="flex items-start justify-between gap-3">
                <h2 id="schedule-form-title" class="text-lg font-bold">{{ __('admin.schedule_new') }}</h2>
                <button type="button" class="btn-secondary" data-close aria-label="{{ __('messages.close') }}">&times;</button>
            </div>
            <p id="schedule-form-error" class="schedule-form-error" hidden></p>
        </div>

        <div class="schedule-modal-body">
            <div class="label">{{ __('admin.schedule_type') }}</div>
            <div class="schedule-types">
                <button type="button" class="schedule-type is-on" data-type="expense">{{ __('admin.schedule_expense') }}</button>
                <button type="button" class="schedule-type" data-type="event">{{ __('admin.schedule_event') }}</button>
            </div>

            <label class="label mt-4" for="schedule-title">{{ __('admin.schedule_title') }}</label>
            <input id="schedule-title" class="input" maxlength="160" required>

            <label class="label mt-4" for="schedule-description">{{ __('admin.schedule_description') }}</label>
            <textarea id="schedule-description" class="input" rows="3" maxlength="5000"></textarea>

            <div class="label mt-4">{{ __('admin.schedule_color') }}</div>
            <div class="schedule-colors" id="schedule-colors"></div>
            <input id="schedule-color" type="color" value="#1d4ed8" aria-label="{{ __('admin.schedule_color') }}">

            <div class="label mt-4">{{ __('admin.schedule_dates') }}</div>
            <p id="schedule-range-label" class="mb-2 text-sm font-medium"></p>
            <div id="schedule-dates"></div>
            <input id="schedule-starts" type="hidden">
            <input id="schedule-ends" type="hidden">
            <input id="schedule-occurrence" type="hidden">

            <label class="mt-4 flex items-center gap-2 text-sm">
                <input id="schedule-repeats" type="checkbox">
                <span>{{ __('admin.schedule_repeats') }}</span>
            </label>
            <p id="schedule-repeat-note" class="mt-1 text-xs text-[var(--color-text-muted)]" hidden>{{ __('admin.schedule_repeat_note') }}</p>

            <label class="mt-4 flex items-center gap-2 text-sm">
                <input id="schedule-complete" type="checkbox">
                <span>{{ __('admin.schedule_complete') }}</span>
            </label>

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
        </div>

        <div class="schedule-modal-foot">
            <button type="button" class="btn-secondary text-red-600" id="schedule-delete" hidden>{{ __('admin.schedule_delete') }}</button>
            <div class="schedule-modal-actions">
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
    .schedule-total { font-size: 1rem; font-weight: 700; }
    .schedule-total-paid { color: #16a34a; }
    .fc .fc-toolbar-chunk:nth-child(2) { display: flex; align-items: baseline; justify-content: center; gap: .75rem; flex-wrap: wrap; }
    .fc .fc-toolbar-title { font-size: 1.25rem; font-weight: 700; }
    .fc { --fc-border-color: var(--color-border); --fc-page-bg-color: var(--color-surface); --fc-neutral-bg-color: var(--color-surface-3); --fc-today-bg-color: color-mix(in srgb, #1d4ed8 12%, transparent); }
    .fc .fc-button { background: var(--color-surface); border-color: var(--color-border); color: var(--color-text); text-transform: none; font-weight: 600; box-shadow: none; }
    .fc .fc-button:hover { background: var(--color-surface-3); }
    .fc .fc-button-primary:not(:disabled).fc-button-active,
    .fc .fc-button-primary:not(:disabled):active { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
    .fc .fc-button:focus { box-shadow: none; }
    .fc .fc-col-header-cell-cushion,
    .fc .fc-daygrid-day-number { color: var(--color-text); }
    .fc-event.is-complete { opacity: .55; }
    .schedule-board.is-summary .fc-view-harness { display: none; }
    .schedule-summary { display: flex; flex-direction: column; gap: .35rem; }
    .schedule-summary[hidden] { display: none !important; }
    .schedule-row { display: flex; align-items: center; gap: .75rem; padding: .55rem .2rem; border-bottom: 1px solid var(--color-border); }
    .schedule-row.is-complete .schedule-row-name { text-decoration: line-through; opacity: .7; }
    .schedule-row-swatch { width: .8rem; height: .8rem; border-radius: 999px; flex: none; }
    .schedule-row-name { flex: 1; min-width: 0; }
    .schedule-row-price { font-weight: 700; }
    .schedule-modal[hidden] { display: none !important; }
    .schedule-modal { position: fixed; inset: 0; z-index: 80; display: flex; align-items: center; justify-content: center; padding: 1rem; }
    .schedule-modal-backdrop { position: absolute; inset: 0; background: rgb(15 23 42 / .45); }
    .schedule-modal-panel { position: relative; z-index: 1; width: 100%; max-width: 34rem; max-height: calc(100vh - 2rem); display: flex; flex-direction: column; overflow: hidden; }
    .schedule-modal-head,
    .schedule-modal-foot { flex: none; padding: 1rem 1.25rem; background: var(--color-surface); }
    .schedule-modal-head { border-bottom: 1px solid var(--color-border); }
    .schedule-modal-foot { border-top: 1px solid var(--color-border); display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
    .schedule-modal-actions { display: flex; gap: .5rem; margin-left: auto; }
    .schedule-modal-body { flex: 1 1 auto; min-height: 0; overflow: auto; padding: 1rem 1.25rem 1.25rem; }
    .schedule-form-error { margin-top: .75rem; color: #dc2626; font-size: .875rem; }
    .schedule-types,
    .schedule-colors { display: flex; flex-wrap: wrap; gap: .5rem; }
    .schedule-type { border: 1px solid var(--color-border); background: var(--color-surface); color: var(--color-text); border-radius: .75rem; padding: .45rem .9rem; font-weight: 600; }
    .schedule-type.is-on { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
    .schedule-colors { margin: .35rem 0; }
    .schedule-color { width: 1.6rem; height: 1.6rem; border-radius: 999px; border: 2px solid transparent; padding: 0; }
    .schedule-color.is-on { border-color: var(--color-text); }
    #schedule-color { width: 2.5rem; height: 2rem; padding: 0; border: 0; background: transparent; }
    #schedule-dates .flatpickr-calendar { margin: .25rem auto 0; width: 100%; }
    .flatpickr-calendar { background: var(--color-surface); border: 1px solid var(--color-border); border-radius: .75rem; box-shadow: none; color: var(--color-text); }
    .flatpickr-calendar.inline { display: block; width: 100%; max-width: 100%; }
    #schedule-dates .flatpickr-rContainer,
    #schedule-dates .flatpickr-days,
    #schedule-dates .dayContainer,
    #schedule-dates .flatpickr-weekdaycontainer { width: 100% !important; min-width: 100% !important; max-width: 100% !important; }
    #schedule-dates .flatpickr-weekdaycontainer,
    #schedule-dates .dayContainer { display: flex; }
    #schedule-dates .flatpickr-weekday,
    #schedule-dates .flatpickr-day { flex: 1 0 14.28%; width: 14.28% !important; max-width: none !important; }
    #schedule-dates .flatpickr-day { height: 2.4rem; line-height: 2.4rem; }
    .flatpickr-months .flatpickr-month,
    .flatpickr-current-month,
    .flatpickr-current-month .cur-month,
    .flatpickr-current-month .flatpickr-monthDropdown-months,
    .flatpickr-current-month input.cur-year,
    .flatpickr-weekday { background: transparent !important; color: var(--color-text) !important; -webkit-text-fill-color: var(--color-text); fill: var(--color-text); }
    .flatpickr-months .flatpickr-prev-month,
    .flatpickr-months .flatpickr-next-month,
    .flatpickr-months .flatpickr-prev-month svg,
    .flatpickr-months .flatpickr-next-month svg { fill: var(--color-text) !important; color: var(--color-text) !important; }
    html.dark .flatpickr-current-month .flatpickr-monthDropdown-months,
    html.dark .flatpickr-current-month input.cur-year { color-scheme: dark; }
    .flatpickr-monthDropdown-months option { background: var(--color-surface); color: var(--color-text); }
    .flatpickr-day { color: var(--color-text); }
    .flatpickr-day.inRange { background: color-mix(in srgb, #1d4ed8 28%, var(--color-surface)); border-color: transparent; box-shadow: none; color: var(--color-text); }
    .flatpickr-day.selected,
    .flatpickr-day.startRange,
    .flatpickr-day.endRange { background: #1d4ed8; border-color: #1d4ed8; color: #fff; -webkit-text-fill-color: #fff; }
</style>
