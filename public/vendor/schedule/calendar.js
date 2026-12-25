(function () {
    var configNode = document.getElementById('schedule-config');
    var calendarEl = document.getElementById('schedule-calendar');
    var board = document.getElementById('schedule-board');
    var summary = document.getElementById('schedule-summary');

    if (!configNode || !calendarEl || !window.FullCalendar || !window.flatpickr) {
        return;
    }

    var config = JSON.parse(configNode.textContent);
    var modal = document.getElementById('schedule-modal');
    var form = document.getElementById('schedule-form');
    var formTitle = document.getElementById('schedule-form-title');
    var formError = document.getElementById('schedule-form-error');
    var titleInput = document.getElementById('schedule-title');
    var descriptionInput = document.getElementById('schedule-description');
    var startsInput = document.getElementById('schedule-starts');
    var endsInput = document.getElementById('schedule-ends');
    var occurrenceInput = document.getElementById('schedule-occurrence');
    var repeatsInput = document.getElementById('schedule-repeats');
    var repeatNote = document.getElementById('schedule-repeat-note');
    var completeInput = document.getElementById('schedule-complete');
    var amountInput = document.getElementById('schedule-amount');
    var currencyInput = document.getElementById('schedule-currency');
    var colorInput = document.getElementById('schedule-color');
    var colorWrap = document.getElementById('schedule-colors');
    var rangeLabel = document.getElementById('schedule-range-label');
    var deleteButton = document.getElementById('schedule-delete');
    var saveButton = document.getElementById('schedule-save');
    var datesEl = document.getElementById('schedule-dates');
    var picker = null;
    var editingId = null;
    var entryType = 'expense';
    var entryColor = (config.palette && config.palette[0]) || '#1d4ed8';
    var lastTotals = '';
    var lastPaid = '';
    var lastEvents = [];
    var requestId = 0;
    var calendar = null;
    var summaryMode = true;
    var currentView = 'dayGridMonth';

    function parseIso(iso) {
        var parts = String(iso).slice(0, 10).split('-').map(Number);
        return new Date(parts[0], parts[1] - 1, parts[2]);
    }

    function formatIso(date) {
        var month = String(date.getMonth() + 1).padStart(2, '0');
        var day = String(date.getDate()).padStart(2, '0');
        return date.getFullYear() + '-' + month + '-' + day;
    }

    function addDays(iso, days) {
        var date = parseIso(iso);
        date.setDate(date.getDate() + days);
        return formatIso(date);
    }

    function monthWindow(startStr, endStr) {
        var start = parseIso(startStr);
        var end = parseIso(endStr);
        end.setDate(end.getDate() - 1);
        var mid = new Date(start.getTime() + ((end.getTime() - start.getTime()) / 2));
        var monthStart = new Date(mid.getFullYear(), mid.getMonth(), 1);
        var monthEnd = new Date(mid.getFullYear(), mid.getMonth() + 1, 1);
        return { start: formatIso(monthStart), end: formatIso(monthEnd) };
    }

    function paintTotal() {
        var title = calendarEl.querySelector('.fc-toolbar-title');
        if (!title || !lastTotals) {
            return;
        }

        var total = title.parentElement.querySelector('.schedule-total');
        if (!total) {
            total = document.createElement('span');
            total.className = 'schedule-total';
            title.insertAdjacentElement('afterend', total);
        }

        total.replaceChildren();
        var all = document.createElement('span');
        all.textContent = lastTotals;
        var paid = document.createElement('span');
        paid.className = 'schedule-total-paid';
        paid.textContent = (lastPaid || '€0.00') + ' ' + config.labels.paid;
        total.append(all, document.createTextNode(' / '), paid);
    }

    function showError(message) {
        formError.hidden = false;
        formError.textContent = message || 'Error';
    }

    function clearError() {
        formError.hidden = true;
        formError.textContent = '';
    }

    function setType(type) {
        entryType = type === 'event' ? 'event' : 'expense';
        Array.prototype.forEach.call(document.querySelectorAll('.schedule-type'), function (button) {
            button.classList.toggle('is-on', button.getAttribute('data-type') === entryType);
        });
    }

    function setColor(value) {
        entryColor = value || entryColor;
        colorInput.value = entryColor;
        Array.prototype.forEach.call(colorWrap.querySelectorAll('.schedule-color'), function (button) {
            button.classList.toggle('is-on', button.getAttribute('data-color').toLowerCase() === entryColor.toLowerCase());
        });
    }

    function buildColors() {
        (config.palette || []).forEach(function (color) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'schedule-color';
            button.style.background = color;
            button.setAttribute('data-color', color);
            button.addEventListener('click', function () {
                setColor(color);
            });
            colorWrap.appendChild(button);
        });
        setColor(entryColor);
    }

    function ensurePicker() {
        if (picker) {
            return;
        }

        var locale = config.locale === 'bg' && flatpickr.l10ns && flatpickr.l10ns.bg
            ? flatpickr.l10ns.bg
            : { firstDayOfWeek: 1 };

        picker = flatpickr(datesEl, {
            inline: true,
            mode: 'range',
            dateFormat: 'Y-m-d',
            monthSelectorType: 'static',
            locale: locale,
            onChange: function (dates) {
                syncDates(dates);
            },
        });
    }

    function syncDates(dates) {
        if (!dates.length) {
            startsInput.value = '';
            endsInput.value = '';
            rangeLabel.textContent = '';
            return;
        }

        var start = formatIso(dates[0]);
        var end = formatIso(dates[dates.length - 1]);
        startsInput.value = start;
        endsInput.value = end;
        rangeLabel.textContent = dates.map(function (date) {
            var day = String(date.getDate()).padStart(2, '0');
            var month = String(date.getMonth() + 1).padStart(2, '0');
            return day + '.' + month + '.' + date.getFullYear();
        }).join(' – ');
    }

    function setDates(startIso, endIso) {
        ensurePicker();
        picker.setDate([parseIso(startIso), parseIso(endIso)], true);
        picker.jumpToDate(parseIso(startIso));
    }

    function openModal() {
        clearError();
        modal.hidden = false;
        titleInput.focus();
        if (picker) {
            picker.redraw();
        }
    }

    function closeModal() {
        modal.hidden = true;
        editingId = null;
    }

    function openCreate(startIso, endIso) {
        editingId = null;
        occurrenceInput.value = startIso;
        formTitle.textContent = config.labels.newTitle;
        titleInput.value = '';
        descriptionInput.value = '';
        amountInput.value = '';
        currencyInput.value = 'EUR';
        repeatsInput.checked = false;
        repeatNote.hidden = true;
        completeInput.checked = false;
        deleteButton.hidden = true;
        setType('expense');
        setColor((config.palette && config.palette[0]) || '#1d4ed8');
        setDates(startIso, endIso);
        openModal();
    }

    function openEdit(props) {
        editingId = props.entryId;
        occurrenceInput.value = props.startsOn;
        formTitle.textContent = config.labels.editTitle;
        titleInput.value = props.name || '';
        descriptionInput.value = props.description || '';
        amountInput.value = props.amount || '';
        currencyInput.value = props.currency || 'EUR';
        repeatsInput.checked = Boolean(props.repeatsMonthly);
        repeatNote.hidden = !props.repeatsMonthly;
        completeInput.checked = Boolean(props.completed);
        deleteButton.hidden = false;
        setType(props.type || 'expense');
        setColor(props.color || entryColor);
        setDates(props.startsOn, props.endsOn);
        openModal();
    }

    function payload() {
        return {
            type: entryType,
            title: titleInput.value.trim(),
            description: descriptionInput.value.trim(),
            amount: amountInput.value.trim() === '' ? null : amountInput.value.trim(),
            currency: currencyInput.value,
            color: entryColor,
            starts_on: startsInput.value,
            ends_on: endsInput.value,
            repeats_monthly: repeatsInput.checked,
            completed: completeInput.checked,
            occurrence_on: occurrenceInput.value || startsInput.value,
        };
    }

    function firstError(body) {
        if (body && body.errors) {
            var keys = Object.keys(body.errors);
            if (keys.length && body.errors[keys[0]] && body.errors[keys[0]][0]) {
                return body.errors[keys[0]][0];
            }
        }

        return (body && body.message) || 'Error';
    }

    function send(url, method, body) {
        return fetch(url, {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': config.csrf,
            },
            body: body === undefined ? undefined : JSON.stringify(body),
        }).then(function (response) {
            return response.json().catch(function () {
                return {};
            }).then(function (data) {
                if (!response.ok) {
                    throw new Error(firstError(data));
                }

                return data;
            });
        });
    }

    function renderSummary() {
        if (!summary) {
            return;
        }

        summary.replaceChildren();
        var rows = lastEvents.filter(function (event) {
            return event.extendedProps && event.extendedProps.counts;
        });

        if (!rows.length) {
            var empty = document.createElement('p');
            empty.className = 'text-sm text-[var(--color-text-muted)]';
            empty.textContent = config.labels.empty;
            summary.appendChild(empty);
            return;
        }

        rows.forEach(function (event) {
            var props = event.extendedProps;
            var row = document.createElement('div');
            row.className = 'schedule-row' + (props.completed ? ' is-complete' : '');

            var check = document.createElement('input');
            check.type = 'checkbox';
            check.checked = Boolean(props.completed);
            check.addEventListener('click', function (clickEvent) {
                clickEvent.stopPropagation();
            });
            check.addEventListener('change', function () {
                send(config.completeUrl.replace('__ID__', String(props.entryId)), 'POST', {
                    occurrence_on: props.startsOn,
                    completed: check.checked,
                }).then(function () {
                    calendar.refetchEvents();
                }).catch(function (error) {
                    showError(error.message);
                    modal.hidden = false;
                });
            });

            var swatch = document.createElement('i');
            swatch.className = 'schedule-row-swatch';
            swatch.style.background = props.color || event.backgroundColor;

            var name = document.createElement('span');
            name.className = 'schedule-row-name';
            name.textContent = props.name || event.title;

            var price = document.createElement('span');
            price.className = 'schedule-row-price';
            price.textContent = props.amount ? ((props.currency === 'USD' ? '$' : '€') + props.amount) : '';

            row.append(check, swatch, name, price);
            row.addEventListener('click', function () {
                openEdit(props);
            });
            summary.appendChild(row);
        });
    }

    function applySummaryMode() {
        if (board) {
            board.classList.toggle('is-summary', summaryMode);
        }
        if (summary) {
            summary.hidden = !summaryMode;
        }
        var summaryButton = calendarEl.querySelector('.fc-summary-button');
        var monthButton = calendarEl.querySelector('.fc-dayGridMonth-button');
        if (summaryButton) {
            summaryButton.classList.toggle('fc-button-active', summaryMode);
        }
        if (monthButton && summaryMode) {
            monthButton.classList.remove('fc-button-active');
        }
        if (summaryMode) {
            renderSummary();
        }
    }

    buildColors();

    calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        firstDay: 1,
        height: 'auto',
        fixedWeekCount: false,
        displayEventTime: false,
        selectable: true,
        selectMirror: true,
        unselectAuto: true,
        customButtons: {
            summary: {
                text: config.labels.list,
                click: function () {
                    summaryMode = true;
                    currentView = 'dayGridMonth';
                    if (calendar.view.type !== 'dayGridMonth') {
                        calendar.changeView('dayGridMonth');
                    } else {
                        calendar.refetchEvents();
                        applySummaryMode();
                    }
                },
            },
        },
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,dayGridWeek,summary',
        },
        buttonText: {
            today: config.labels.today,
            month: config.labels.month,
            week: config.labels.week,
        },
        events: function (info, successCallback, failureCallback) {
            var id = ++requestId;
            var view = summaryMode || currentView !== 'dayGridWeek' ? 'month' : 'week';
            var count = view === 'week'
                ? { start: info.startStr.slice(0, 10), end: info.endStr.slice(0, 10) }
                : monthWindow(info.startStr.slice(0, 10), info.endStr.slice(0, 10));
            var params = new URLSearchParams({
                start: info.startStr.slice(0, 10),
                end: info.endStr.slice(0, 10),
                count_start: count.start,
                count_end: count.end,
                view: view,
            });
            lastTotals = '…';
            paintTotal();

            fetch(config.eventsUrl + '?' + params.toString(), {
                headers: { 'Accept': 'application/json' },
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('events');
                }

                return response.json();
            }).then(function (data) {
                if (id !== requestId) {
                    return;
                }

                lastEvents = data.events || [];
                lastTotals = data.totals_label || '€0.00';
                lastPaid = data.paid_label || '€0.00';
                successCallback(lastEvents);
                requestAnimationFrame(function () {
                    paintTotal();
                    applySummaryMode();
                });
            }).catch(function () {
                if (id === requestId) {
                    failureCallback(new Error('events'));
                }
            });
        },
        datesSet: function (info) {
            currentView = info.view.type;
            requestAnimationFrame(function () {
                paintTotal();
                applySummaryMode();
            });
        },
        eventsSet: function () {
            requestAnimationFrame(paintTotal);
        },
        select: function (info) {
            if (summaryMode) {
                return;
            }
            var start = info.startStr.slice(0, 10);
            var endInclusive = info.allDay ? addDays(info.endStr.slice(0, 10), -1) : info.endStr.slice(0, 10);
            if (endInclusive < start) {
                endInclusive = start;
            }
            openCreate(start, endInclusive);
            calendar.unselect();
        },
        eventClick: function (info) {
            info.jsEvent.preventDefault();
            openEdit(info.event.extendedProps || {});
        },
    });

    calendarEl.addEventListener('click', function (event) {
        if (event.target.closest('.fc-dayGridMonth-button, .fc-dayGridWeek-button')) {
            summaryMode = false;
            currentView = event.target.closest('.fc-dayGridWeek-button') ? 'dayGridWeek' : 'dayGridMonth';
            applySummaryMode();
        }
    }, true);

    calendar.render();
    applySummaryMode();
    requestAnimationFrame(paintTotal);

    document.getElementById('schedule-new').addEventListener('click', function () {
        var today = formatIso(new Date());
        openCreate(today, today);
    });

    Array.prototype.forEach.call(document.querySelectorAll('.schedule-type'), function (button) {
        button.addEventListener('click', function () {
            setType(button.getAttribute('data-type'));
        });
    });

    colorInput.addEventListener('input', function () {
        setColor(colorInput.value);
    });

    repeatsInput.addEventListener('change', function () {
        repeatNote.hidden = !repeatsInput.checked;
    });

    modal.addEventListener('click', function (event) {
        if (event.target === modal || event.target.hasAttribute('data-close')) {
            closeModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.hidden) {
            closeModal();
        }
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearError();
        saveButton.disabled = true;
        saveButton.textContent = config.labels.saving;

        var url = editingId ? config.entryUrl.replace('__ID__', String(editingId)) : config.storeUrl;
        var method = editingId ? 'PUT' : 'POST';

        send(url, method, payload()).then(function () {
            closeModal();
            calendar.refetchEvents();
        }).catch(function (error) {
            showError(error.message);
        }).finally(function () {
            saveButton.disabled = false;
            saveButton.textContent = config.labels.save;
        });
    });

    deleteButton.addEventListener('click', function () {
        if (!editingId || !window.confirm(config.labels.deleteConfirm)) {
            return;
        }

        clearError();
        send(config.entryUrl.replace('__ID__', String(editingId)), 'DELETE').then(function () {
            closeModal();
            calendar.refetchEvents();
        }).catch(function (error) {
            showError(error.message);
        });
    });
}());
