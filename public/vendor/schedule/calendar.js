(function () {
    var configNode = document.getElementById('schedule-config');
    var calendarEl = document.getElementById('schedule-calendar');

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
    var repeatsInput = document.getElementById('schedule-repeats');
    var repeatNote = document.getElementById('schedule-repeat-note');
    var amountInput = document.getElementById('schedule-amount');
    var currencyInput = document.getElementById('schedule-currency');
    var rangeLabel = document.getElementById('schedule-range-label');
    var deleteButton = document.getElementById('schedule-delete');
    var saveButton = document.getElementById('schedule-save');
    var datesEl = document.getElementById('schedule-dates');
    var picker = null;
    var editingId = null;
    var entryType = 'expense';
    var lastLabel = '';
    var requestId = 0;
    var calendar = null;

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

    function paintTotal() {
        var title = calendarEl.querySelector('.fc-toolbar-title');
        if (!title || !lastLabel) {
            return;
        }

        var total = title.parentElement.querySelector('.schedule-total');
        if (!total) {
            total = document.createElement('span');
            total.className = 'schedule-total';
            title.insertAdjacentElement('afterend', total);
        }

        total.textContent = lastLabel;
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
        formTitle.textContent = config.labels.newTitle;
        titleInput.value = '';
        descriptionInput.value = '';
        amountInput.value = '';
        currencyInput.value = 'EUR';
        repeatsInput.checked = false;
        repeatNote.hidden = true;
        deleteButton.hidden = true;
        setType('expense');
        setDates(startIso, endIso);
        openModal();
    }

    function openEdit(event) {
        var props = event.extendedProps || {};
        editingId = props.entryId;
        formTitle.textContent = config.labels.editTitle;
        titleInput.value = props.name || '';
        descriptionInput.value = props.description || '';
        amountInput.value = props.amount || '';
        currencyInput.value = props.currency || 'EUR';
        repeatsInput.checked = Boolean(props.repeatsMonthly);
        repeatNote.hidden = !props.repeatsMonthly;
        deleteButton.hidden = false;
        setType(props.type || 'expense');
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
            starts_on: startsInput.value,
            ends_on: endsInput.value,
            repeats_monthly: repeatsInput.checked,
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

    calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        firstDay: 1,
        height: 'auto',
        fixedWeekCount: false,
        displayEventTime: false,
        selectable: true,
        selectMirror: true,
        unselectAuto: true,
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: (config.views || ['dayGridMonth', 'dayGridWeek', 'listMonth']).join(','),
        },
        buttonText: {
            today: config.labels.today,
            month: config.labels.month,
            week: config.labels.week,
            list: config.labels.list,
        },
        events: function (info, successCallback, failureCallback) {
            var id = ++requestId;
            var params = new URLSearchParams({
                start: info.startStr.slice(0, 10),
                end: info.endStr.slice(0, 10),
            });
            lastLabel = '…';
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

                lastLabel = data.totals_label || '€0.00';
                successCallback(data.events || []);
                requestAnimationFrame(paintTotal);
            }).catch(function () {
                if (id === requestId) {
                    failureCallback(new Error('events'));
                }
            });
        },
        datesSet: function () {
            requestAnimationFrame(paintTotal);
        },
        eventsSet: function () {
            requestAnimationFrame(paintTotal);
        },
        select: function (info) {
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
            openEdit(info.event);
        },
    });

    calendar.render();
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
