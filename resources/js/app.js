import Alpine from 'alpinejs';
import { forgetDraft, loadDraft, saveFields, savePhotos } from './adDrafts';

window.Alpine = Alpine;

let flatpickrPromise;
function loadFlatpickr() {
    flatpickrPromise ??= Promise.all([
        import('flatpickr'),
        import('flatpickr/dist/esm/l10n/bg.js'),
        import('flatpickr/dist/flatpickr.min.css'),
        import('../css/datepicker.css'),
    ]).then(([flatpickrMod, bgMod]) => ({
        flatpickr: flatpickrMod.default,
        Bulgarian: bgMod.Bulgarian,
    }));

    return flatpickrPromise;
}

let quillPromise;
function loadQuill() {
    quillPromise ??= Promise.all([
        import('quill'),
        import('quill/dist/quill.snow.css'),
        import('../css/quill.css'),
    ]).then(([quillMod]) => quillMod.default);

    return quillPromise;
}

function persistThemeCookie(theme) {
    // Without consent for functional cookies the choice lasts until the browser is closed.
    const age = document.documentElement.dataset.functionalCookies === '1' ? ';max-age=31536000' : '';
    document.cookie = `theme=${theme};path=/${age};SameSite=Lax`;
}

Alpine.data('themeToggle', (updateUrl = null) => ({
    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
    async toggle() {
        this.theme = this.theme === 'light' ? 'dark' : 'light';
        document.documentElement.classList.toggle('dark', this.theme === 'dark');
        const themeColor = document.querySelector('meta[name="theme-color"]');
        if (themeColor) {
            themeColor.setAttribute('content', this.theme === 'dark' ? '#151b26' : '#ffffff');
        }
        persistThemeCookie(this.theme);
        if (!updateUrl) {
            return;
        }
        try {
            await fetch(updateUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
                body: JSON.stringify({ theme: this.theme }),
            });
        } catch {
            // The page already shows the chosen theme.
        }
    },
}));

Alpine.data('cookieConsent', (initialConsent, storeUrl, policyUrl) => ({
    consent: initialConsent,
    preferences: {
        functional: initialConsent.functional,
        analytics: initialConsent.analytics,
        marketing: initialConsent.marketing,
    },
    visible: !initialConsent.hasChoice,
    customizing: false,
    saving: false,
    policyUrl,

    openSettings() {
        this.preferences = {
            functional: this.consent.functional,
            analytics: this.consent.analytics,
            marketing: this.consent.marketing,
        };
        this.customizing = true;
        this.visible = true;
    },

    async persist(choice, extra = {}) {
        this.saving = true;

        try {
            const response = await fetch(storeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
                body: JSON.stringify({ choice, ...extra }),
            });

            if (!response.ok) {
                return;
            }

            const data = await response.json();
            this.consent = data.consent;
            this.preferences = {
                functional: this.consent.functional,
                analytics: this.consent.analytics,
                marketing: this.consent.marketing,
            };
            document.documentElement.dataset.functionalCookies = this.consent.functional ? '1' : '0';

            if (!this.consent.functional) {
                document.cookie = 'theme=;path=/;max-age=0;SameSite=Lax';
                document.cookie = 'locale=;path=/;max-age=0;SameSite=Lax';
            } else {
                persistThemeCookie(document.documentElement.classList.contains('dark') ? 'dark' : 'light');
            }

            this.customizing = false;
            this.visible = false;
        } finally {
            this.saving = false;
        }
    },

    acceptAll() {
        this.persist('all');
    },

    rejectNonEssential() {
        this.persist('essential');
    },

    saveCustom() {
        this.persist('custom', { ...this.preferences });
    },
}));

Alpine.data('brandModelPicker', (brandId = null, selectedSeries = [], selectedModels = [], scope = 'listings') => ({
    brandId: brandId ? String(brandId) : '',
    scope,
    series: [],
    flatModels: [],
    selectedSeries: normalizeIdList(selectedSeries),
    selectedModels: normalizeIdList(selectedModels),
    loading: false,

    get flattenedTree() {
        return this.flattenNodes(this.series, 0);
    },

    async init() {
        if (this.brandId) {
            await this.loadModels(this.brandId);
        }
    },

    async loadModels(id) {
        this.brandId = id ? String(id) : '';
        if (!id) {
            this.series = [];
            this.flatModels = [];
            this.loading = false;
            return;
        }

        this.loading = true;
        const isLatest = () => this.brandId === String(id);

        try {
            const res = await fetch(`/api/brands/${id}/models?scope=${encodeURIComponent(this.scope)}`);
            const data = await res.json();

            if (!isLatest()) {
                return;
            }

            this.series = data.series || [];
            this.flatModels = data.flat_models || [];
        } finally {
            if (isLatest()) {
                this.loading = false;
            }
        }
    },

    flattenNodes(nodes, depth) {
        const result = [];

        for (const node of nodes) {
            result.push({ node, depth });

            if (node.children?.length) {
                result.push(...this.flattenNodes(node.children, depth + 1));
            }
        }

        return result;
    },

    descendantModelIds(node) {
        const ids = [];

        if (!node.children?.length) {
            if (node.type === 'model') {
                ids.push(Number(node.id));
            }

            return ids;
        }

        for (const child of node.children) {
            ids.push(...this.descendantModelIds(child));
        }

        return ids;
    },

    hasSeriesId(id) {
        return this.selectedSeries.includes(Number(id));
    },

    hasModelId(id) {
        return this.selectedModels.includes(Number(id));
    },

    toggleSeries(seriesId, childIds) {
        const normalizedId = Number(seriesId);
        const normalizedChildIds = childIds.map(Number);
        const idx = this.selectedSeries.indexOf(normalizedId);

        if (idx >= 0) {
            this.selectedSeries.splice(idx, 1);
            normalizedChildIds.forEach((id) => {
                const mi = this.selectedModels.indexOf(id);
                if (mi >= 0) {
                    this.selectedModels.splice(mi, 1);
                }
            });
        } else {
            this.selectedSeries.push(normalizedId);
            normalizedChildIds.forEach((id) => {
                if (!this.selectedModels.includes(id)) {
                    this.selectedModels.push(id);
                }
            });
        }
    },

    toggleModel(modelId) {
        const normalizedId = Number(modelId);
        const idx = this.selectedModels.indexOf(normalizedId);

        if (idx >= 0) {
            this.selectedModels.splice(idx, 1);
        } else {
            this.selectedModels.push(normalizedId);
        }
    },
}));

function normalizeIdList(values) {
    return [...new Set((values || []).map(Number).filter((id) => !Number.isNaN(id) && id > 0))];
}

Alpine.data('listingBrandModel', (initialBrandId = null, initialModelId = null, otherBrandId = null) => ({
    brandId: initialBrandId ? String(initialBrandId) : '',
    modelId: initialModelId ? String(initialModelId) : '',
    series: [],
    flatModels: [],
    loading: false,

    get brandIsOther() {
        return Boolean(otherBrandId) && this.brandId === String(otherBrandId);
    },

    get modelIsOther() {
        return this.flatModels.some((model) => model.is_other && String(model.id) === String(this.modelId));
    },

    async init() {
        if (this.brandId) {
            await this.loadModels(this.brandId, false);
        }
    },

    async loadModels(id, resetModel = true) {
        this.brandId = id ? String(id) : '';

        if (!id) {
            this.series = [];
            this.flatModels = [];
            this.loading = false;
            if (resetModel) {
                this.modelId = '';
            }
            return;
        }

        if (resetModel) {
            this.modelId = '';
        }

        this.loading = true;
        const isLatest = () => this.brandId === String(id);

        try {
            const res = await fetch(`/api/brands/${id}/models`);
            const data = await res.json();

            if (!isLatest()) {
                return;
            }

            this.series = data.series || [];
            this.flatModels = data.flat_models || [];
        } finally {
            if (isLatest()) {
                this.loading = false;
            }
        }

        // An unlisted brand has only one choice of model, so there is nothing to pick.
        if (this.brandIsOther && !this.modelId) {
            await this.$nextTick();
            this.modelId = String(this.flatModels.find((model) => model.is_other)?.id ?? '');
        }

        this.$nextTick(() => this.$dispatch('ad-changed'));
    },

    async restoreDraft(fields) {
        if (!fields.brand_id) {
            return;
        }

        this.modelId = '';
        await this.loadModels(fields.brand_id, false);
        await this.$nextTick();
        this.modelId = fields.model_id || '';
        this.$nextTick(() => this.$dispatch('ad-changed'));
    },
}));

// Keeps the number on the search button in step with the chosen filters.
Alpine.data('searchCount', (url, label) => ({
    label,
    loading: false,
    query: '',
    timer: null,
    request: null,

    init() {
        const form = this.$el.form;
        const schedule = () => {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.refresh(form), 350);
        };

        this.query = this.read(form);
        form.addEventListener('input', schedule);
        form.addEventListener('change', schedule);

        // The brand, model and region pickers write to hidden fields without an event.
        this.observer = new MutationObserver(schedule);
        this.observer.observe(form, { subtree: true, childList: true, attributes: true, attributeFilter: ['value', 'disabled'] });
    },

    destroy() {
        clearTimeout(this.timer);
        this.observer?.disconnect();
        this.request?.abort();
    },

    read(form) {
        const params = new URLSearchParams(new FormData(form));
        [...params.entries()].forEach(([key, value]) => value === '' && params.delete(key, value));

        return params.toString();
    },

    async refresh(form) {
        const query = this.read(form);

        if (query === this.query) {
            return;
        }

        this.query = query;
        this.request?.abort();
        this.request = new AbortController();
        this.loading = true;

        try {
            const response = await fetch(`${url}?${query}`, {
                headers: { Accept: 'application/json' },
                signal: this.request.signal,
            });

            if (response.ok) {
                this.label = (await response.json()).label;
            }
        } catch {
            // The button still searches with the last number on it.
        } finally {
            this.loading = false;
        }
    },
}));

Alpine.data('listingFormWizard', (config) => ({
    step: config.initialStep || 0,
    labels: config.labels,
    done: config.existing ? config.labels.map(() => true) : config.labels.map(() => false),
    gaps: [],
    adName: '',
    similarPrice: '',
    similarPriceFor: '',
    cityPicked: false,
    vinBusy: false,
    vinFilled: false,
    vinNote: '',
    restored: false,
    forParts: config.forParts,
    partsLabel: config.partsLabel,
    partsError: '',
    drafting: false,
    draftTimer: null,

    init() {
        const clear = (event) => this.clearError(event.target);
        this.$root.addEventListener('input', clear);
        this.$root.addEventListener('change', clear);

        ['input', 'change', 'ad-changed'].forEach((name) => {
            this.$root.addEventListener(name, () => this.$nextTick(() => this.refresh()));
        });
        this.$root.addEventListener('ad-changed', ({ detail }) => {
            if (this.drafting && detail?.photos) {
                savePhotos(config.draftKey, detail.photos);
            }
        });
        this.$root.addEventListener('change', ({ target }) => {
            this.cityPicked ||= target.name === 'city';
        });
        this.$watch('step', () => {
            this.findSimilarPrice();
            this.saveDraftSoon();
        });

        this.$nextTick(async () => {
            this.showServerErrors();
            this.refresh();
            this.findSimilarPrice();
            await this.restoreDraft();
        });
    },

    refresh() {
        this.findGaps();
        this.findName();
        this.findSimilarPrice();
        this.saveDraftSoon();
    },

    /** One choice at the start decides which fields are needed and what the third step is about. */
    sellAs(parts) {
        this.forParts = parts;
        this.partsError = '';
        // The price step has its own component.
        window.dispatchEvent(new CustomEvent('sell-as', { detail: parts }));
        this.$nextTick(() => {
            this.$root.querySelectorAll('[data-step="0"] [data-field-error]').forEach((note) => note.remove());
            this.refresh();
        });
    },

    /** The name buyers will see, put together as the seller fills in the form. */
    findName() {
        const typed = (name) => {
            const field = this.fieldNamed(name);

            return field && !field.disabled ? field.value.trim() : '';
        };
        const picked = (name) => {
            const field = this.fieldNamed(name);

            return field?.value ? field.selectedOptions[0]?.text.trim() || '' : '';
        };

        this.adName = [
            typed('custom_brand') || picked('brand_id'),
            typed('custom_model') || picked('model_id'),
            typed('car_variant'),
        ].filter(Boolean).join(' ');
    },

    /** What similar cars cost, shown next to the price. */
    async findSimilarPrice() {
        if (this.step !== this.labels.length - 1) {
            return;
        }

        const query = new URLSearchParams();
        ['brand_id', 'model_id', 'custom_brand', 'custom_model', 'year', 'mileage'].forEach((name) => {
            const field = this.fieldNamed(name);

            if (field && !field.disabled && field.value) {
                query.set(name, field.value);
            }
        });

        if (config.similarPrice.except) {
            query.set('except', config.similarPrice.except);
        }

        const car = query.toString();

        if (car === this.similarPriceFor || !['brand_id', 'model_id', 'year'].every((name) => query.has(name))) {
            return;
        }

        this.similarPriceFor = car;
        this.similarPrice = '';

        try {
            const response = await fetch(`${config.similarPrice.url}?${car}`, { headers: { Accept: 'application/json' } });
            const found = response.ok ? (await response.json()).data : null;

            if (found && this.similarPriceFor === car) {
                this.similarPrice = config.similarPrice.text
                    .replace(':amount', found.average.toLocaleString('en-US'))
                    .replace(':count', found.sample_size);
            }
        } catch {
            // The seller can set a price without the hint.
            this.similarPriceFor = '';
        }
    },

    async restoreDraft() {
        if (!config.draftKey) {
            return;
        }

        const draft = await loadDraft(config.draftKey);
        const fields = config.returned ? {} : draft.fields || {};

        this.applyFields(fields, draft.photos);

        if (!config.returned && (draft.fields || draft.photos.length)) {
            this.restored = true;
            this.step = Math.min(draft.step, this.labels.length - 1);
            this.done = this.labels.map((_, index) => index < this.step);
        }

        this.drafting = true;
    },

    /** Writes values into the form, from an unfinished ad, a VIN or a picked modification. */
    applyFields(fields, photos = []) {
        if (fields.for_parts !== undefined && this.fieldNamed('for_parts')) {
            this.forParts = fields.for_parts === '1';
        }

        Object.entries(fields).forEach(([name, value]) => {
            const field = Array.isArray(value) ? null : this.fieldNamed(name);

            // These restore themselves when they hear about the draft.
            if (!field || field.type === 'hidden' || ['brand_id', 'model_id', 'description'].includes(name)) {
                return;
            }

            if (field.type === 'radio') {
                const choice = [...this.$root.querySelectorAll(`[name="${name}"]`)].find((radio) => radio.value === value);

                if (choice) {
                    choice.checked = true;
                    choice.dispatchEvent(new Event('change', { bubbles: true }));
                }

                return;
            }

            field.value = value;
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
        });

        window.dispatchEvent(new CustomEvent('ad-draft', { detail: { fields, photos } }));
    },

    /** Fills in what the VIN says about the car. The seller checks it and picks the rest. */
    async readVin() {
        const { url, texts } = config.vin;
        const vin = this.fieldNamed('vin').value.trim();

        if (this.vinBusy || vin === '') {
            return;
        }

        this.vinBusy = true;
        this.vinNote = '';
        let answer = { status: 'unavailable', name: '', fields: {} };

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ vin }),
            });

            if (response.ok) {
                answer = (await response.json()).data;
            }
        } catch {
            // The seller fills in the form by hand.
        } finally {
            this.vinBusy = false;
        }

        // A title the seller has already typed stays.
        const { car_variant: title, ...fields } = answer.fields;
        const typedTitle = this.fieldNamed('car_variant').value.trim();

        this.applyFields(title && !typedTitle ? { ...fields, car_variant: title } : fields);
        this.vinFilled = answer.status === 'filled';
        this.vinNote = texts[answer.status].replace(':name', answer.name || '');
    },

    saveDraftSoon() {
        if (!this.drafting) {
            return;
        }

        clearTimeout(this.draftTimer);
        this.draftTimer = setTimeout(() => this.saveDraft(), 500);
    },

    saveDraft() {
        const model = this.fieldNamed('model_id');

        // The models of the brand are still on their way, so the picked one is not in the form yet.
        if (model.disabled && this.fieldNamed('brand_id').value) {
            this.saveDraftSoon();
            return;
        }

        const fields = { 'features[]': [] };

        new FormData(this.$root).forEach((value, name) => {
            if (value instanceof File || /^(_|confirm_|photo|currency)/.test(name)) {
                return;
            }

            if (name === 'features[]') {
                fields[name].push(value);
            } else {
                fields[name] = value;
            }
        });

        const hasPhotos = this.$root.querySelector('[name="photo_order[]"]');

        if (fields.brand_id || fields.car_variant || hasPhotos || this.descriptionText()) {
            saveFields(config.draftKey, fields, this.step);
        }
    },

    async startOver() {
        if (!window.confirm(config.startOverQuestion)) {
            return;
        }

        this.drafting = false;
        clearTimeout(this.draftTimer);
        await forgetDraft(config.draftKey);
        window.location.assign(window.location.href);
    },

    descriptionText() {
        const html = this.fieldNamed('description')?.value || '';

        return new DOMParser().parseFromString(html, 'text/html').body.textContent.trim();
    },

    /** What would make the ad better. The phone app has the same list. */
    findGaps() {
        const value = (name) => this.fieldNamed(name)?.value || '';
        const photos = this.$root.querySelectorAll('[name="photo_order[]"]').length;
        const description = this.descriptionText();
        const pricing = this.$root.querySelector('[name="pricing_type"]:checked')?.value;
        const { good, gapTexts } = config;

        this.gaps = [
            { name: 'photos', step: 1, missing: photos < good.photos, text: gapTexts.photos.replace(':count', photos) },
            { name: 'description', step: 3, missing: description.length < good.description, text: gapTexts.description },
            { name: 'price', step: 3, missing: pricing === 'negotiable' && !this.forParts, text: gapTexts.price },
            { name: 'vin', step: 0, missing: value('vin').trim().length < good.vin, text: gapTexts.vin },
        ].filter((gap) => gap.missing);
    },

    /** A new ad hears only about the steps that are already filled in, and about everything before it is published. */
    get shownGaps() {
        return this.gaps.filter((gap) => this.done[gap.step] || this.step === this.labels.length - 1);
    },

    openGap(gap) {
        this.go(gap.step);

        if (this.step !== gap.step) {
            return;
        }

        const target = { photos: '[data-gap="photos"]', description: '.ql-editor', price: '[name="pricing_type"]', vin: '[name="vin"]' }[gap.name];
        // After the scroll to the top that comes with a new step.
        this.$nextTick(() => setTimeout(() => {
            const field = this.$root.querySelector(target);

            if (field) {
                this.focusField(field);
            }
        }, 50));
    },

    showServerErrors() {
        const failed = Object.entries(config.errors || {})
            .map(([name, message]) => [this.fieldNamed(name === 'region_id' ? 'city' : name), message])
            .filter(([field]) => field);

        failed.forEach(([field, message]) => this.showError(field, message));

        const first = failed.map(([field]) => field).find((field) => field.closest('[data-step]')?.dataset.step === String(this.step));

        if (first) {
            this.focusField(first);
        }
    },

    fieldNamed(name) {
        return this.$root.querySelector(`[name="${name}"], [name="${name}[]"]`);
    },

    next() {
        if (!this.validateStep(this.step, true)) {
            return;
        }

        this.done[this.step] = true;
        this.step += 1;
        this.scrollUp();
    },

    back() {
        if (this.step === 0) {
            return;
        }

        this.step -= 1;
        this.scrollUp();
    },

    go(index) {
        if (index === this.step) {
            return;
        }

        if (index > this.step) {
            for (let current = this.step; current < index; current += 1) {
                if (!this.validateStep(current, false)) {
                    this.step = current;
                    this.$nextTick(() => this.validateStep(current, true));
                    return;
                }

                this.done[current] = true;
            }
        }

        this.step = index;
        this.scrollUp();
    },

    submitForm(event) {
        for (let current = 0; current < this.labels.length; current += 1) {
            if (!this.validateStep(current, false)) {
                event.preventDefault();
                this.step = current;
                this.$nextTick(() => this.validateStep(current, true));
                return;
            }

            this.done[current] = true;
        }
    },

    validateStep(index, report) {
        const section = this.$root.querySelector(`[data-step="${index}"]`);

        if (!section) {
            return true;
        }

        const fields = [...section.querySelectorAll('input, select, textarea')].filter((field) => {
            return field.type !== 'hidden' && !field.closest('[data-skip-validation]');
        });

        const failed = fields.filter((field) => {
            // The model waits for a brand, so it is switched off and still needed.
            return field.disabled ? field.name === 'model_id' && field.value === '' : !field.checkValidity();
        });

        if (report && failed.length > 0) {
            failed.forEach((field) => this.showError(field, this.errorText(field)));
            this.focusField(failed[0]);
        }

        if (index === 2 && this.forParts && failed.length === 0) {
            return this.partsAreLeft(report);
        }

        return failed.length === 0;
    },

    partsAreLeft(report) {
        const left = [...this.$root.querySelectorAll('[name^="parts["][name$="[state]"]')].some((field) => field.value !== 'missing');

        if (report) {
            this.partsError = left ? '' : config.partsMessage;

            if (!left) {
                this.$nextTick(() => this.$root.querySelector('[data-parts-error]').scrollIntoView({ behavior: 'smooth', block: 'center' }));
            }
        }

        return left;
    },

    errorText(field) {
        const texts = config.messages;
        const state = field.validity;

        if (field.disabled || state.valueMissing) {
            return texts.required[field.name.replace('[]', '')] || texts.fill;
        }

        if (state.rangeUnderflow) {
            return texts.min.replace(':min', field.min);
        }

        if (state.rangeOverflow) {
            return texts.max.replace(':max', Number(field.max).toLocaleString('en-US'));
        }

        return field.type === 'url' ? texts.url : texts.number;
    },

    showError(field, message) {
        this.clearError(field);

        const note = document.createElement('p');
        note.className = 'field-error';
        note.dataset.fieldError = '';
        note.id = `error-${field.name.replace(/\W/g, '')}`;
        note.textContent = message;

        this.lineOf(field).after(note);
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('aria-describedby', note.id);
    },

    /** A checkbox sits inside its text, so its message goes under the whole line. */
    lineOf(field) {
        if (field.type === 'radio') {
            return field.closest('[role="radiogroup"]') || field;
        }

        return field.type === 'checkbox' ? field.closest('label') || field : field;
    },

    clearError(field) {
        if (!field.name) {
            return;
        }

        this.lineOf(field).parentElement.querySelectorAll(':scope > [data-field-error]').forEach((note) => note.remove());
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-describedby');
    },

    /** The middle of the screen is free of the header and of the buttons at the bottom. */
    focusField(field) {
        for (let block = field.closest('details'); block; block = block.parentElement.closest('details')) {
            block.open = true;
        }

        this.$nextTick(() => {
            field.parentElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
            field.focus({ preventScroll: true });
        });
    },

    scrollUp() {
        this.$nextTick(() => {
            this.$root.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    },
}));

Alpine.data('listingPhotos', (existing) => ({
    items: existing.map((image) => ({
        kind: 'saved',
        id: image.id,
        url: image.url,
        original_url: image.original_url,
        name: '',
    })),

    async addFiles(event) {
        const files = [...(event.target.files || [])];
        event.target.value = '';

        for (const file of files) {
            if (this.items.length >= 20) {
                break;
            }

            const prepared = await shrinkPhoto(file);

            this.items.push({
                kind: 'new',
                file: prepared,
                url: URL.createObjectURL(prepared),
                name: prepared.name,
            });
        }

        this.syncFiles();
    },

    remove(index) {
        const item = this.items[index];

        if (item?.kind === 'new') {
            URL.revokeObjectURL(item.url);
        }

        this.items.splice(index, 1);
        this.syncFiles();
    },

    move(index, direction) {
        const target = index + direction;

        if (target < 0 || target >= this.items.length) {
            return;
        }

        const [item] = this.items.splice(index, 1);
        this.items.splice(target, 0, item);
        this.syncFiles();
    },

    token(item) {
        if (item.kind === 'saved') {
            return `e-${item.id}`;
        }

        return `n-${this.items.filter((entry) => entry.kind === 'new').indexOf(item)}`;
    },

    syncFiles() {
        const transfer = new DataTransfer();

        this.items.filter((item) => item.kind === 'new').forEach((item) => {
            transfer.items.add(item.file);
        });

        if (this.$refs.files) {
            this.$refs.files.files = transfer.files;
        }

        this.$dispatch('ad-changed', { photos: [...transfer.files] });
    },

    restoreDraft(files) {
        if (!files.length || this.items.length) {
            return;
        }

        this.items = files.map((file) => ({ kind: 'new', file, url: URL.createObjectURL(file), name: file.name }));
        this.syncFiles();
    },
}));

/** The parts of a car for parts. All are for sale until the seller takes one off. */
Alpine.data('partsPicker', (items) => ({
    items,

    isOn(code) {
        return this.items[code].state === 'available';
    },

    isSold(code) {
        return this.items[code].state === 'sold';
    },

    toggle(code) {
        this.items[code].state = this.isOn(code) ? 'missing' : 'available';
        this.changed();
    },

    anyOn(codes) {
        return codes.some((code) => this.isOn(code));
    },

    /** A sold part stays sold, so that buyers still see it. */
    toggleGroup(codes) {
        const state = this.anyOn(codes) ? 'missing' : 'available';
        codes.filter((code) => !this.isSold(code)).forEach((code) => {
            this.items[code].state = state;
        });
        this.changed();
    },

    changed() {
        this.partsError = '';
        this.$dispatch('ad-changed');
    },

    restoreDraft(fields) {
        Object.keys(this.items).forEach((code) => {
            const state = fields[`parts[${code}][state]`];

            if (state) {
                this.items[code] = { state, price: fields[`parts[${code}][price]`] || '' };
            }
        });
    },
}));

/** The exact version of the car. The list is empty, and hidden, when we have none for this model and year. */
Alpine.data('modificationPicker', (url, initial) => ({
    picked: initial || '',
    groups: [],
    asked: '',

    init() {
        const form = this.$root.closest('form');

        ['change', 'ad-changed'].forEach((name) => form.addEventListener(name, () => this.$nextTick(() => this.load(form))));
        this.$nextTick(() => this.load(form));
    },

    async load(form) {
        const model = form.querySelector('[name="model_id"]');

        // The models of the brand are still on their way.
        if (model.disabled && form.querySelector('[name="brand_id"]').value) {
            return;
        }

        const query = new URLSearchParams();
        ['model_id', 'year', 'fuel_type', 'body_type'].forEach((name) => {
            const { value } = form.querySelector(`[name="${name}"]`);

            if (value) {
                query.set(name, value);
            }
        });
        const asked = query.toString();

        if (asked === this.asked) {
            return;
        }

        this.asked = asked;
        let groups = [];

        if (query.has('model_id') && query.has('year')) {
            try {
                const response = await fetch(`${url}?${asked}`, { headers: { Accept: 'application/json' } });

                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                groups = (await response.json()).data;
            } catch {
                // Asks again with the next change, and keeps what was picked.
                if (this.asked === asked) {
                    this.asked = '';
                }

                return;
            }
        }

        if (this.asked !== asked) {
            return;
        }

        this.groups = groups;

        // While the car itself is still being filled in, nothing can be said about what was picked.
        if (query.has('model_id') && query.has('year') && !this.itemPicked()) {
            this.picked = '';
        }
    },

    itemPicked() {
        return this.groups.flatMap((group) => group.items).find((item) => String(item.id) === this.picked);
    },

    fill() {
        const item = this.itemPicked();

        if (item) {
            // The form writes them, because from in here it can't see its other fields.
            this.$dispatch('fill-fields', Object.fromEntries(Object.entries(item.facts).map(([name, value]) => [name, String(value)])));
        }
    },

    restoreDraft(id) {
        if (id !== undefined) {
            this.picked = id;
        }
    },
}));

/** Color buttons. A color that has no button is typed in. */
Alpine.data('colorPicker', (initial, known) => ({
    value: initial || '',
    other: false,

    init() {
        this.other = this.value !== '' && !known.includes(this.value);
        this.$watch('value', () => this.$nextTick(() => this.$dispatch('ad-changed')));
    },

    pick(color) {
        this.value = !this.other && this.value === color ? '' : color;
        this.other = false;
    },

    pickOther() {
        this.other = !this.other;
        this.value = '';

        if (this.other) {
            this.$nextTick(() => this.$refs.typed.focus());
        }
    },

    restoreDraft(color) {
        if (color !== undefined) {
            this.value = color;
            this.other = color !== '' && !known.includes(color);
        }
    },
}));

/** Popular features as buttons, and all of them in closed groups with a search. Both change the same checkboxes. */
Alpine.data('featurePicker', (initial) => ({
    picked: initial,
    query: '',
    allNames: [],

    init() {
        this.allNames = [...this.$root.querySelectorAll('.feature-option span')].map((name) => name.textContent.trim().toLowerCase());
        this.$watch('picked', () => this.$nextTick(() => this.$dispatch('ad-changed')));
    },

    get wanted() {
        return this.query.trim().toLowerCase();
    },

    get nothingFound() {
        return !this.anyMatch(this.allNames);
    },

    has(id) {
        return this.picked.includes(String(id));
    },

    toggle(id) {
        this.picked = this.has(id) ? this.picked.filter((entry) => entry !== String(id)) : [...this.picked, String(id)];
    },

    count(ids) {
        return ids.filter((id) => this.picked.includes(id)).length;
    },

    matches(name) {
        return name.includes(this.wanted);
    },

    anyMatch(names) {
        return names.some((name) => this.matches(name));
    },

    /** A search opens the groups that have a match, and clearing it closes them again. */
    follow(group, names) {
        const open = this.wanted !== '' && this.anyMatch(names);

        if (open || group.dataset.searched) {
            group.open = open;
            group.dataset.searched = open ? '1' : '';
        }
    },

    restoreDraft(ids) {
        if (ids) {
            this.picked = ids;
        }
    },
}));

async function shrinkPhoto(file) {
    const maxEdge = 2560;

    if (!file.type || !file.type.startsWith('image/') || file.type === 'image/gif') {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file);
        const longSide = Math.max(bitmap.width, bitmap.height);
        const scale = longSide > maxEdge ? maxEdge / longSide : 1;
        const width = Math.max(1, Math.round(bitmap.width * scale));
        const height = Math.max(1, Math.round(bitmap.height * scale));
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        canvas.getContext('2d').drawImage(bitmap, 0, 0, width, height);
        bitmap.close?.();
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));

        if (!blob) {
            return file;
        }

        const name = file.name.replace(/\.[^.]+$/, '') || 'photo';

        return new File([blob], `${name}.jpg`, { type: 'image/jpeg' });
    } catch {
        return file;
    }
}

function isoToDate(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');

    if (!match) {
        return null;
    }

    return new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
}

Alpine.data('datePicker', (initial, locale) => ({
    picker: null,
    fp: null,
    hasValue: Boolean(initial),
    closing: false,

    async init() {
        const { flatpickr, Bulgarian } = await loadFlatpickr();
        if (!this.$el.isConnected) {
            return;
        }

        this.fp = flatpickr;
        this.picker = flatpickr(this.$refs.display, {
            defaultDate: isoToDate(this.$refs.value.value),
            dateFormat: 'd.m.Y',
            allowInput: window.matchMedia('(pointer: fine)').matches,
            disableMobile: true,
            clickOpens: true,
            monthSelectorType: 'dropdown',
            locale: locale === 'bg' ? Bulgarian : { firstDayOfWeek: 1 },
            minDate: new Date(1950, 0, 1),
            appendTo: document.body,
            onChange: (dates) => this.write(dates),
            onClose: () => this.commitTyped(),
        });
    },

    write(dates) {
        const value = dates.length ? this.fp.formatDate(dates[0], 'Y-m-d') : '';
        this.$refs.value.value = value;
        this.hasValue = value !== '';
        this.$dispatch('ad-changed');
    },

    restoreDraft(value) {
        if (value === undefined) {
            return;
        }

        this.$refs.value.value = value;
        this.hasValue = value !== '';
        this.picker?.setDate(isoToDate(value), false);
    },

    commitTyped() {
        if (this.closing) {
            return;
        }

        this.closing = true;
        const typed = this.$refs.display.value.trim();

        if (typed === '') {
            if (this.picker.selectedDates.length) {
                this.picker.clear();
            }

            this.$refs.display.value = '';
            this.write([]);
            this.closing = false;
            return;
        }

        const parsed = this.picker.parseDate(typed, 'd.m.Y');

        if (!parsed || parsed.getFullYear() < 1950) {
            this.restore();
            this.closing = false;
            return;
        }

        const iso = this.fp.formatDate(parsed, 'Y-m-d');

        if (iso !== this.$refs.value.value) {
            this.picker.setDate(parsed, true);
        }

        this.closing = false;
    },

    restore() {
        const current = isoToDate(this.$refs.value.value);

        if (current) {
            this.picker.setDate(current, false);
            return;
        }

        this.picker.clear();
        this.$refs.display.value = '';
        this.write([]);
    },

    open() {
        this.picker?.open();
    },

    clear() {
        this.picker?.clear();
        this.write([]);
    },

    destroy() {
        this.picker?.destroy();
    },
}));

function isoToDateTime(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(value || '');

    if (!match) {
        return null;
    }

    return new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]), Number(match[4]), Number(match[5]));
}

Alpine.data('dateTimePicker', (initial, locale) => ({
    picker: null,
    fp: null,
    hasValue: Boolean(initial),
    closing: false,

    async init() {
        const { flatpickr, Bulgarian } = await loadFlatpickr();
        if (!this.$el.isConnected) {
            return;
        }

        this.fp = flatpickr;
        this.picker = flatpickr(this.$refs.display, {
            defaultDate: isoToDateTime(initial),
            enableTime: true,
            time_24hr: true,
            dateFormat: 'd.m.Y H:i',
            allowInput: window.matchMedia('(pointer: fine)').matches,
            disableMobile: true,
            clickOpens: true,
            minuteIncrement: 1,
            monthSelectorType: 'dropdown',
            locale: locale === 'bg' ? Bulgarian : { firstDayOfWeek: 1 },
            appendTo: document.body,
            onChange: (dates) => this.write(dates),
            onClose: () => this.commitTyped(),
        });
    },

    write(dates) {
        const value = dates.length ? this.fp.formatDate(dates[0], 'Y-m-d H:i') : '';
        this.$refs.value.value = value;
        this.hasValue = value !== '';
    },

    commitTyped() {
        if (this.closing) {
            return;
        }

        this.closing = true;
        const typed = this.$refs.display.value.trim();

        if (typed === '') {
            if (this.picker.selectedDates.length) {
                this.picker.clear();
            }

            this.$refs.display.value = '';
            this.write([]);
            this.closing = false;
            return;
        }

        const parsed = this.picker.parseDate(typed, 'd.m.Y H:i');

        if (!parsed) {
            this.restore();
            this.closing = false;
            return;
        }

        const iso = this.fp.formatDate(parsed, 'Y-m-d H:i');

        if (iso !== this.$refs.value.value) {
            this.picker.setDate(parsed, true);
        }

        this.closing = false;
    },

    restore() {
        const current = isoToDateTime(this.$refs.value.value);

        if (current) {
            this.picker.setDate(current, false);
            return;
        }

        this.picker.clear();
        this.$refs.display.value = '';
        this.write([]);
    },

    open() {
        this.picker?.open();
    },

    clear() {
        this.picker?.clear();
        this.write([]);
    },

    destroy() {
        this.picker?.destroy();
    },
}));

Alpine.data('richTextEditor', (initial, labels) => {
    // Kept out of the Alpine data: Quill breaks when its objects are wrapped.
    let quill = null;

    return {
        async init() {
            const Quill = await loadQuill();
            if (!this.$el.isConnected) {
                return;
            }

            quill = new Quill(this.$refs.editor, {
                theme: 'snow',
                bounds: this.$el,
                modules: {
                    toolbar: [
                        ['bold', 'italic', 'underline'],
                        [{ list: 'ordered' }, { list: 'bullet' }],
                        ['link'],
                        ['clean'],
                    ],
                },
            });

            const toolbar = quill.getModule('toolbar').container;
            const title = (selector, label) => {
                toolbar.querySelectorAll(selector).forEach((button) => {
                    button.setAttribute('aria-label', label);
                    button.setAttribute('title', label);
                });
            };
            title('.ql-bold', labels.bold);
            title('.ql-italic', labels.italic);
            title('.ql-underline', labels.underline);
            title('.ql-list[value="ordered"]', labels.ordered);
            title('.ql-list[value="bullet"]', labels.bullet);
            title('.ql-link', labels.link);
            title('.ql-clean', labels.clear);

            if (initial) {
                quill.clipboard.dangerouslyPasteHTML(initial);
            }

            this.sync();
            quill.on('text-change', () => this.sync());
            this.$el.closest('form')?.addEventListener('submit', () => this.sync());
        },

        restoreDraft(html) {
            if (html === undefined) {
                return;
            }

            initial = html;
            this.$refs.input.value = html;

            if (quill) {
                quill.setText('');
                quill.clipboard.dangerouslyPasteHTML(html);
            }
        },

        sync() {
            if (!quill) {
                return;
            }

            const html = quill.getSemanticHTML();
            this.$refs.input.value = html;
            this.$dispatch('ad-changed');
        },
    };
});

Alpine.data('locationPicker', (initial = {}, citiesEndpoint = 'cities') => ({
    regionId: initial.region_id ? String(initial.region_id) : '',
    city: initial.city || '',
    cities: [],
    loadingCities: false,
    citiesEndpoint,

    async init() {
        if (this.regionId) {
            await this.loadCities(this.regionId);
        }
    },

    async onRegionChange() {
        this.city = '';
        await this.loadCities(this.regionId);
    },

    async loadCities(regionId) {
        const isLatest = () => String(this.regionId) === String(regionId);

        if (!regionId) {
            this.cities = [];
            this.loadingCities = false;
            return;
        }

        this.loadingCities = true;

        try {
            const response = await fetch(`/api/regions/${regionId}/${this.citiesEndpoint}`);
            const data = await response.json();

            if (isLatest()) {
                this.cities = data.cities || [];
            }
        } finally {
            if (isLatest()) {
                this.loadingCities = false;
            }
        }
    },
}));

Alpine.data('mileageMax', (min = 0, max = 300000, initialMax = null, anyLabel = 'Any', kmSuffix = 'km') => ({
    min,
    max,
    anyLabel,
    kmSuffix,
    value: initialMax ?? max,

    get fillStyle() {
        const range = this.max - this.min;
        const right = ((this.max - this.value) / range) * 100;

        return {
            left: '0%',
            right: `${right}%`,
        };
    },

    get hiddenTo() {
        return this.value >= this.max ? '' : this.value;
    },

    get label() {
        if (this.value >= this.max) {
            return this.anyLabel;
        }

        return `${new Intl.NumberFormat().format(this.value)} ${this.kmSuffix}`;
    },

    onInput() {
        if (this.value < this.min) {
            this.value = this.min;
        }

        if (this.value > this.max) {
            this.value = this.max;
        }
    },
}));

Alpine.data('regionCityPicker', (initialRegionId = null, initialCity = '') => ({
    regionId: initialRegionId ? String(initialRegionId) : '',
    city: initialCity || '',
    cities: [],
    cityQuery: '',
    cityOpen: false,
    loadingCities: false,

    async init() {
        if (this.regionId) {
            await this.loadCities(this.regionId);
        }

        if (this.city) {
            this.cityQuery = this.city;
        }
    },

    get filteredCities() {
        const query = this.cityQuery.trim().toLowerCase();

        if (!query) {
            return this.cities;
        }

        return this.cities.filter((name) => name.toLowerCase().includes(query));
    },

    async onRegionChange() {
        this.city = '';
        this.cityQuery = '';
        await this.loadCities(this.regionId);
    },

    async loadCities(regionId) {
        const isLatest = () => String(this.regionId) === String(regionId);

        if (!regionId) {
            this.cities = [];
            this.loadingCities = false;
            return;
        }

        this.loadingCities = true;

        try {
            const response = await fetch(`/api/regions/${regionId}/cities`);
            const data = await response.json();

            if (isLatest()) {
                this.cities = data.cities || [];
            }
        } finally {
            if (isLatest()) {
                this.loadingCities = false;
            }
        }
    },

    selectCity(name) {
        this.city = name;
        this.cityQuery = name;
        this.cityOpen = false;
    },
}));

Alpine.data('favoriteButton', (favoriteUrl, initialFavorited, isAuthenticated, loginUrl) => ({
    favorited: initialFavorited,
    loading: false,

    async toggle() {
        if (!isAuthenticated) {
            window.location.href = loginUrl;
            return;
        }

        if (this.loading) {
            return;
        }

        this.loading = true;

        try {
            const response = await fetch(favoriteUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
            });

            if (response.redirected) {
                window.location.href = response.url;
                return;
            }

            if (!response.ok) {
                return;
            }

            const data = await response.json();
            this.favorited = data.favorited;
        } finally {
            this.loading = false;
        }
    },
}));

Alpine.data('listingGallery', (images = []) => ({
    active: 0,
    images,
    lightboxOpen: false,

    get count() {
        return this.images.length;
    },

    select(index) {
        if (index >= 0 && index < this.count) {
            this.active = index;
        }
    },

    prev() {
        if (!this.count) return;
        this.active = (this.active - 1 + this.count) % this.count;
    },

    next() {
        if (!this.count) return;
        this.active = (this.active + 1) % this.count;
    },

    openLightbox(index = null) {
        if (!this.count) return;
        if (index !== null) {
            this.select(index);
        }
        this.lightboxOpen = true;
        document.body.classList.add('overflow-hidden');
    },

    closeLightbox() {
        this.lightboxOpen = false;
        document.body.classList.remove('overflow-hidden');
    },

    touchStartX: null,

    onTouchStart(event) {
        this.touchStartX = event.changedTouches[0].screenX;
    },

    onTouchEnd(event) {
        if (this.touchStartX === null) return;
        const delta = event.changedTouches[0].screenX - this.touchStartX;
        if (Math.abs(delta) > 40) {
            if (delta < 0) this.next();
            else this.prev();
        }
        this.touchStartX = null;
    },
}));

Alpine.data('listingActions', (shareUrl, shareText) => ({
    shareText,
    shareOpen: false,
    reportOpen: false,

    get facebookUrl() {
        return `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(shareUrl)}`;
    },

    get whatsappUrl() {
        return `https://wa.me/?text=${encodeURIComponent(this.shareText + ' ' + shareUrl)}`;
    },

    get viberUrl() {
        return `viber://forward?text=${encodeURIComponent(this.shareText + ' ' + shareUrl)}`;
    },

    async copyLink() {
        try {
            await navigator.clipboard.writeText(shareUrl);
        } catch {
            // ignore
        }
        this.shareOpen = false;
    },
}));

Alpine.data('tenderBidding', (config) => ({
    stateUrl: config.stateUrl,
    bidUrl: config.bidUrl,
    acceptRulesUrl: config.acceptRulesUrl,
    revokeUrlBase: config.revokeUrlBase || config.stateUrl.replace(/\/state$/, '/bids'),
    loginUrl: config.loginUrl,
    isAuthenticated: config.isAuthenticated,
    isSeller: config.isSeller,
    labels: config.labels,
    rulesItems: config.rulesItems || [],
    avatarColors: config.avatarColors || [],
    state: config.initialState,
    bidAmount: config.initialState.minimum_next_bid,
    bidChosen: false,
    rulesAccepted: Boolean(config.initialState.rules_accepted),
    rulesModalOpen: false,
    rulesModalMode: 'read',
    rulesLoading: false,
    pendingBidAfterRules: false,
    loading: false,
    error: '',
    pollTimer: null,
    countdownTimer: null,
    localSecondsRemaining: config.initialState.seconds_remaining,

    get canPlaceBid() {
        return this.isAuthenticated
            && !this.isSeller
            && !this.state.my_bid
            && this.state.is_biddable;
    },

    get displayAmount() {
        return this.state.current_high_bid ?? this.state.starting_price;
    },

    get countdownLabel() {
        if (this.state.status === 'awarded') {
            return this.labels.awarded;
        }

        if (!this.state.is_biddable) {
            return this.labels.ended;
        }

        return this.labels.endsIn;
    },

    get countdownDisplay() {
        if (!this.state.is_biddable) {
            return '—';
        }

        const total = Math.max(0, this.localSecondsRemaining);
        const days = Math.floor(total / 86400);
        const hours = Math.floor((total % 86400) / 3600);
        const minutes = Math.floor((total % 3600) / 60);
        const seconds = total % 60;

        const time = `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;

        if (days > 0) {
            const dayLabel = days === 1
                ? this.labels.countdownOneDay
                : (this.labels.countdownManyDays || ':count days').replace(':count', String(days));

            return `${dayLabel} ${time}`;
        }

        return time;
    },

    get endedLabel() {
        if (this.state.status === 'awarded') {
            return this.labels.awarded;
        }

        return this.labels.ended;
    },

    get bidCountLabel() {
        const count = this.state.bid_count ?? 0;

        return (count === 1 ? this.labels.bidCountOne : this.labels.bidCountMany).replace(':count', String(count));
    },

    init() {
        this.snapBidAmount();
        this.startCountdown();
        this.schedulePoll();
    },

    destroy() {
        if (this.pollTimer) {
            clearTimeout(this.pollTimer);
        }

        if (this.countdownTimer) {
            clearInterval(this.countdownTimer);
        }
    },

    startCountdown() {
        this.countdownTimer = setInterval(() => {
            if (this.localSecondsRemaining > 0) {
                this.localSecondsRemaining -= 1;
            }
        }, 1000);
    },

    schedulePoll() {
        const interval = this.state.poll_interval_ms || 15000;

        this.pollTimer = setTimeout(async () => {
            await this.poll();
            this.schedulePoll();
        }, interval);
    },

    async poll() {
        try {
            const response = await fetch(this.stateUrl, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                return;
            }

            const data = await response.json();
            this.applyState(data);
        } catch {
            // ignore polling errors
        }
    },

    applyState(data) {
        this.state = {
            ...data,
            bid_ranking: Array.isArray(data.bid_ranking) ? [...data.bid_ranking] : [],
            bid_history: Array.isArray(data.bid_history) ? [...data.bid_history] : [],
        };
        this.localSecondsRemaining = data.seconds_remaining;
        // A refresh keeps the amount the person chose. It only rises when
        // somebody else has already bid that much.
        if (!this.bidChosen) {
            this.bidAmount = data.minimum_next_bid;
        }

        this.snapBidAmount();

        if (typeof data.rules_accepted === 'boolean') {
            this.rulesAccepted = data.rules_accepted;
        }

        if (!data.my_bid) {
            this.error = '';
        }
    },

    snapBidAmount() {
        const min = Number(this.state.minimum_next_bid ?? 0);
        const step = Number(this.state.bid_increment ?? 100);
        const start = Number(this.state.starting_price ?? 0);

        if (!min || !step) {
            return;
        }

        if (this.bidAmount < min) {
            this.bidAmount = min;
        }

        const remainder = (this.bidAmount - start) % step;

        if (remainder !== 0) {
            this.bidAmount = this.bidAmount - remainder + (remainder > step / 2 ? step : 0);

            if (this.bidAmount < min) {
                this.bidAmount = min;
            }
        }
    },

    increaseBid() {
        const step = Number(this.state.bid_increment ?? 100);
        const min = Number(this.state.minimum_next_bid ?? 0);
        this.bidChosen = true;
        this.bidAmount = Math.max(min, Number(this.bidAmount || min) + step);
        this.snapBidAmount();
    },

    decreaseBid() {
        const step = Number(this.state.bid_increment ?? 100);
        const min = Number(this.state.minimum_next_bid ?? 0);
        this.bidChosen = true;
        this.bidAmount = Math.max(min, Number(this.bidAmount || min) - step);
        this.snapBidAmount();
    },

    isValidBidAmount(amount) {
        const min = Number(this.state.minimum_next_bid ?? 0);
        const step = Number(this.state.bid_increment ?? 100);
        const start = Number(this.state.starting_price ?? 0);

        return amount >= min && (amount - start) % step === 0;
    },

    bidStatusLabel(entry) {
        if (entry?.is_leader) {
            return entry.status === 'won' ? this.labels.statusWon : this.labels.statusActive;
        }

        if (entry?.status === 'won') {
            return this.labels.statusWon;
        }

        return this.labels.statusOutbid;
    },

    openRulesModal(mode) {
        this.rulesModalMode = mode;
        this.rulesModalOpen = true;
        document.body.classList.add('overflow-hidden');
    },

    closeRulesModal() {
        this.rulesModalOpen = false;
        this.pendingBidAfterRules = false;
        document.body.classList.remove('overflow-hidden');
    },

    async acceptRules() {
        this.rulesLoading = true;

        try {
            const response = await fetch(this.acceptRulesUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
            });

            if (!response.ok) {
                return;
            }

            this.rulesAccepted = true;

            const shouldPlaceBid = this.pendingBidAfterRules;
            this.pendingBidAfterRules = false;
            this.rulesModalOpen = false;
            document.body.classList.remove('overflow-hidden');

            if (shouldPlaceBid) {
                await this.placeBid();
            }
        } finally {
            this.rulesLoading = false;
        }
    },

    formatMoney(value) {
        if (value === null || value === undefined) {
            return '—';
        }

        return `${new Intl.NumberFormat().format(value)} €`;
    },

    async placeBid() {
        if (!this.rulesAccepted) {
            this.pendingBidAfterRules = true;
            this.openRulesModal('agree');
            return;
        }

        this.snapBidAmount();

        if (!this.isValidBidAmount(Number(this.bidAmount))) {
            this.error = (this.labels.bidTooLow || 'Minimum bid is :min €').replace(
                ':min',
                new Intl.NumberFormat().format(this.state.minimum_next_bid),
            );
            return;
        }

        this.pendingBidAfterRules = false;
        this.loading = true;
        this.error = '';

        try {
            const response = await fetch(this.bidUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
                body: JSON.stringify({ amount: this.bidAmount }),
            });

            const data = await response.json();

            if (!response.ok) {
                this.error = data.message || Object.values(data.errors || {}).flat().join(' ');
                return;
            }

            this.bidChosen = false;
            this.applyState(data.state);
        } catch {
            this.error = this.labels.requestFailed;
        } finally {
            this.loading = false;
        }
    },

    async revokeBid() {
        if (!this.state.my_bid?.id) {
            return;
        }

        this.loading = true;
        this.error = '';

        try {
            const response = await fetch(`${this.revokeUrlBase}/${this.state.my_bid.id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
            });

            const data = await response.json();

            if (!response.ok) {
                this.error = data.message || Object.values(data.errors || {}).flat().join(' ');
                return;
            }

            this.bidChosen = false;
            this.applyState(data.state);
        } catch {
            this.error = this.labels.requestFailed;
        } finally {
            this.loading = false;
        }
    },
}));

Alpine.data('mobileBgImport', (runId = null, statusUrl = '') => ({
    runId,
    statusUrl,
    status: null,
    polling: false,

    init() {
        if (this.runId && this.statusUrl) {
            this.poll();
        }
    },

    async poll() {
        this.polling = true;

        const tick = async () => {
            try {
                const response = await fetch(this.statusUrl, {
                    headers: { Accept: 'application/json' },
                });

                if (response.ok) {
                    this.status = await response.json();

                    if (!this.status.finished) {
                        setTimeout(tick, 2000);
                        return;
                    }
                }
            } catch {
                // ignore polling errors
            }

            this.polling = false;
        };

        await tick();
    },
}));

Alpine.data('leasingCalculator', (price, config) => ({
    config,
    downPaymentPercent: config.default_down_payment_percent,
    months: config.default_months,
    annualRate: config.default_annual_rate,

    get downPaymentAmount() {
        return Math.round(price * (this.downPaymentPercent / 100));
    },

    get principal() {
        return Math.max(price - this.downPaymentAmount, 0);
    },

    get monthlyRate() {
        return Math.min(Math.max(parseFloat(this.annualRate) || 0, 0), config.max_annual_rate) / 100 / 12;
    },

    get monthlyPayment() {
        const p = this.principal;
        const r = this.monthlyRate;
        const n = this.months;
        if (!p || !n) return 0;
        if (!r) return Math.round(p / n);
        const factor = Math.pow(1 + r, n);
        return Math.round((p * r * factor) / (factor - 1));
    },

    get totalPaid() {
        return this.downPaymentAmount + this.monthlyPayment * this.months;
    },

    get totalInterest() {
        return Math.max(this.totalPaid - price, 0);
    },

    formatMoney(value) {
        return new Intl.NumberFormat().format(Math.round(value));
    },
}));

// The cars picked for comparison. Every Compare button and the tray read this list.
Alpine.store('compare', {
    ids: (document.body.dataset.compare || '').split(',').filter(Boolean).map(Number),
});

window.addEventListener('compare-updated', (event) => {
    if (Array.isArray(event.detail?.ids)) {
        Alpine.store('compare').ids = event.detail.ids.map(Number);
    }
});

Alpine.data('compareButton', (listingId, addUrl, removeUrl) => ({
    loading: false,

    get compared() {
        return this.$store.compare.ids.includes(listingId);
    },

    // The button stays enabled while it waits, because a disabled button loses keyboard focus.
    async toggle() {
        if (this.loading) {
            return;
        }

        this.loading = true;

        try {
            const response = await fetch(this.compared ? removeUrl : addUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
            });

            if (!response.ok) {
                return;
            }

            const data = await response.json();
            window.dispatchEvent(new CustomEvent('compare-updated', { detail: data }));
        } finally {
            this.loading = false;
        }
    },
}));

Alpine.data('compareTray', (compareUrl, stateUrl, labels) => ({
    count: 0,
    note: '',
    noteTimer: null,
    compareUrl,
    stateUrl,

    get label() {
        return this.note || (this.count === 1 ? labels.one : labels.many).replace(':count', String(this.count));
    },

    async init() {
        window.addEventListener('compare-updated', (event) => {
            this.count = event.detail?.count ?? this.count;
            // The fifth car takes the place of the first one, so say it.
            clearTimeout(this.noteTimer);
            this.note = event.detail?.replaced ? event.detail.message : '';
            this.noteTimer = setTimeout(() => (this.note = ''), 6000);
        });
        // The browser's Back button can bring back a page from before the last change.
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
                this.refresh();
            }
        });
        await this.refresh();
    },

    async refresh() {
        try {
            const response = await fetch(this.stateUrl, { headers: { Accept: 'application/json' } });
            if (response.ok) {
                const data = await response.json();
                window.dispatchEvent(new CustomEvent('compare-updated', { detail: data }));
            }
        } catch {
            // ignore
        }
    },

    async clear() {
        await fetch('/compare/clear', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                Accept: 'application/json',
            },
        });
        window.dispatchEvent(new CustomEvent('compare-updated', { detail: { count: 0, ids: [] } }));
    },
}));

/** The first click asks the server for the number, the next one calls it. */
Alpine.data('phoneReveal', (config) => ({
    phone: '',
    label: config.texts.call,
    loading: false,

    async handleClick() {
        if (this.phone) {
            window.location.href = `tel:${this.phone}`;
            return;
        }

        if (this.loading) {
            return;
        }

        this.loading = true;

        try {
            const response = await fetch(config.url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
            });

            if (response.ok) {
                const { data } = await response.json();
                this.phone = data.phone;
                this.label = data.display;
                // The printed page shows the number once it was opened.
                this.$dispatch('phone-shown', data.display);
            } else {
                this.label = response.status === 429 ? config.texts.limit : config.texts.failed;
            }
        } catch {
            this.label = config.texts.failed;
        } finally {
            this.loading = false;
        }
    },
}));

/** A company's ready answers. A click only fills the message, it never sends it. */
Alpine.data('quickReplies', (config) => ({
    replies: config.replies,
    rows: [],
    error: '',
    saving: false,

    insert(reply) {
        const field = document.querySelector('.chat-compose input[name="body"]');

        if (!field) {
            return;
        }

        const typed = field.value.trimEnd();
        field.value = (typed ? `${typed} ${reply}` : reply).slice(0, field.maxLength);
        field.focus();
        field.setSelectionRange(field.value.length, field.value.length);
        field.scrollLeft = field.scrollWidth;
    },

    open() {
        this.rows = Array.from({ length: config.limit }, (_, index) => this.replies[index] || '');
        this.error = '';
        this.$refs.dialog.showModal();
    },

    async save() {
        this.saving = true;
        this.error = '';

        try {
            const response = await fetch(config.url, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
                body: JSON.stringify({ replies: this.rows }),
            });
            const payload = await response.json();

            if (response.status === 422) {
                this.error = Object.values(payload.errors)[0][0];
            } else if (response.ok) {
                this.replies = payload.data;
                this.$refs.dialog.close();
            } else {
                this.error = config.failed;
            }
        } catch {
            this.error = config.failed;
        } finally {
            this.saving = false;
        }
    },
}));

// The admin page with one of every email. It asks for the emails one by one.
Alpine.data('emailSamples', (config) => ({
    keys: config.keys,
    subjects: config.subjects,
    texts: config.texts,
    showUrl: config.showUrl,
    addresses: localStorage.getItem('email-sample-addresses') || config.mine,
    shown: config.keys[0],
    busy: false,
    stopped: false,
    failed: [],
    sentKeys: [],
    status: '',
    error: '',

    open(key) {
        this.shown = key;

        if (window.innerWidth < 1024) {
            this.$refs.preview.scrollIntoView({ behavior: 'smooth' });
        }
    },

    recipients() {
        const list = [...new Set(this.addresses.split(/[\s,;]+/).filter(Boolean))];

        return list.length <= 5 && list.every((email) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) ? list : [];
    },

    sendAll() {
        const left = this.failed;
        const jobs = left.length > 0 ? left : this.keys.flatMap((key) => this.recipients().map((email) => ({ key, email })));

        return this.run(jobs);
    },

    sendOne() {
        return this.run(this.recipients().map((email) => ({ key: this.shown, email })));
    },

    async run(jobs) {
        this.error = '';
        this.status = '';

        if (jobs.length === 0) {
            this.error = this.texts.bad;
            return;
        }

        localStorage.setItem('email-sample-addresses', this.addresses);
        this.busy = true;
        this.stopped = false;
        this.failed = [];
        let done = 0;

        for (const [index, job] of jobs.entries()) {
            if (this.stopped) {
                this.failed.push(...jobs.slice(index));
                break;
            }

            this.status = this.texts.sending.replace(':done', done).replace(':total', jobs.length);

            if (await this.post(job)) {
                done += 1;
                this.sentKeys.push(job.key);
            } else {
                this.failed.push(job);
            }

            // The mail service takes only a few emails in a second.
            await new Promise((resolve) => setTimeout(resolve, 600));
        }

        this.busy = false;
        this.status = (this.failed.length > 0 ? this.texts.errors : this.texts.finished)
            .replace(':done', done)
            .replace(':failed', this.failed.length);
    },

    async post({ key, email }) {
        try {
            const response = await fetch(config.sendUrl.replace('KEY', key), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
                body: JSON.stringify({ email, locale: config.locale }),
            });

            // After a sign-out the answer is a redirect to the login page, not a sent email.
            if (response.ok && !response.redirected) {
                return true;
            }

            this.error = (await response.json()).message || String(response.status);
        } catch (error) {
            this.error = String(error.message || error);
        }

        return false;
    },
}));

Alpine.data('subscriptionToggles', (initialSettings, updateUrl) => ({
    settings: { ...initialSettings },
    saving: false,

    async toggle(key, enabled) {
        const previous = this.settings[key];
        this.settings[key] = enabled;
        this.saving = true;

        try {
            const response = await fetch(updateUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
                body: JSON.stringify({ key, enabled }),
            });

            if (!response.ok) {
                this.settings[key] = previous;
                return;
            }

            const data = await response.json();
            this.settings[key] = data.enabled;
        } catch {
            this.settings[key] = previous;
        } finally {
            this.saving = false;
        }
    },
}));

Alpine.data('subscriptionPrompt', (initialSettings, updateUrl, dismissUrl, manageUrl) => ({
    settings: { ...initialSettings },
    visible: false,
    savingKey: null,
    manageUrl,

    init() {
        this.visible = true;
    },

    isSaving(key) {
        return this.savingKey === key;
    },

    async toggle(key, enabled) {
        const previous = this.settings[key];
        this.settings[key] = enabled;
        this.savingKey = key;

        try {
            const response = await fetch(updateUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
                body: JSON.stringify({ key, enabled }),
            });

            if (!response.ok) {
                this.settings[key] = previous;
                return;
            }

            const data = await response.json();
            this.settings[key] = data.enabled;
        } catch {
            this.settings[key] = previous;
        } finally {
            this.savingKey = null;
        }
    },

    async dismiss(markPrompted = true) {
        this.visible = false;

        if (!markPrompted) {
            return;
        }

        try {
            await fetch(dismissUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
            });
        } catch {
            // ignore
        }
    },
}));

function initDealersMap() {
    const container = document.getElementById('dealers-map');
    if (!container || typeof window.L === 'undefined') {
        return;
    }

    const center = JSON.parse(container.dataset.center || '{}');
    const markers = JSON.parse(container.dataset.markers || '[]');
    const listingsLabel = container.dataset.listingsLabel;
    const listingLabel = container.dataset.listingLabel;

    const map = window.L.map(container).setView([center.lat, center.lng], center.zoom || 8);

    window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap',
        maxZoom: 18,
    }).addTo(map);

    const group = window.L.featureGroup();

    markers.forEach((marker) => {
        const listingsText = `${new Intl.NumberFormat().format(marker.listings)} ${marker.listings === 1 ? listingLabel : listingsLabel}`;
        const verifiedBadge = marker.verified ? ' ✓' : '';
        const cityLine = marker.city ? `<br><span class="text-sm">${marker.city}</span>` : '';

        const popup = window.L.popup().setContent(
            `<a href="${marker.url}" class="font-medium">${marker.name}${verifiedBadge}</a>${cityLine}<br><span class="text-sm">${listingsText}</span>`,
        );

        window.L.marker([marker.lat, marker.lng]).bindPopup(popup).addTo(group);
    });

    group.addTo(map);

    if (markers.length > 0) {
        map.fitBounds(group.getBounds().pad(0.12));
    }
}

document.addEventListener('DOMContentLoaded', initDealersMap);

// The page after publishing says which draft is finished.
const finishedDraft = document.querySelector('[data-ad-draft-done]');

if (finishedDraft) {
    forgetDraft(finishedDraft.dataset.adDraftDone);
}

Alpine.start();

// The tabs scroll sideways on a phone, so the open one may start outside the screen.
document.querySelectorAll('.market-tab.is-on').forEach((tab) => {
    tab.parentElement.scrollLeft = tab.offsetLeft - tab.parentElement.offsetLeft - 16;
});