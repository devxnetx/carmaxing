<style>
    .search-picker-trigger {
        display: flex;
        width: 100%;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        min-height: 2.75rem;
        text-align: left;
        cursor: pointer;
    }
    .search-picker-trigger span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .search-picker-trigger svg { flex-shrink: 0; }
    .search-engine-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .search-form-main-grid > .search-engine-pair { display: contents; }
    .search-picker { position: fixed; inset: 0; z-index: 80; display: flex; align-items: center; justify-content: center; }
    .search-picker-backdrop { position: absolute; inset: 0; background: rgb(11 18 32 / 0.55); }
    .search-picker-panel {
        position: relative;
        display: flex;
        flex-direction: column;
        width: min(32rem, calc(100% - 2rem));
        max-height: min(40rem, 86vh);
        background: var(--color-surface);
        color: var(--color-text);
        border: 1px solid var(--color-border);
        border-radius: 16px;
        overflow: hidden;
    }
    .search-picker.is-full .search-picker-panel {
        width: 100%;
        height: 100%;
        max-height: none;
        border: 0;
        border-radius: 0;
        padding-bottom: env(safe-area-inset-bottom, 0px);
    }
    .search-picker-head, .search-picker-foot {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 12px 16px;
        border-bottom: 1px solid var(--color-border);
    }
    .search-picker-foot { border-bottom: 0; border-top: 1px solid var(--color-border); }
    .search-picker-title { flex: 1; min-width: 0; font-size: 16px; font-weight: 700; }
    .search-picker-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        border: 0;
        border-radius: 999px;
        background: transparent;
        color: inherit;
    }
    .search-picker-find { padding: 12px 16px 0; }
    .search-picker-body { overflow: auto; flex: 1; }
    .search-picker-section {
        padding: 14px 16px 4px;
        font-size: 13px;
        font-weight: 700;
        color: var(--color-text-muted);
    }
    .search-picker-row {
        display: flex;
        width: 100%;
        align-items: center;
        gap: 12px;
        padding: 14px 16px;
        text-align: left;
        background: transparent;
        border: 0;
        border-bottom: 1px solid var(--color-border);
        color: inherit;
        font: inherit;
        cursor: pointer;
    }
    .search-picker-row span { min-width: 0; }
    .search-picker-row small { margin-left: auto; color: var(--color-text-muted); font-size: 13px; }
    .search-picker-picked { font-weight: 700; }
    .search-picker-note { padding: 16px; font-size: 14px; color: var(--color-text-muted); }
    .search-picker-chips { display: flex; flex-wrap: wrap; gap: 8px; padding: 12px 16px 0; }
    .search-picker-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        max-width: 100%;
        padding: 6px 10px;
        border: 1px solid var(--color-border);
        border-radius: 999px;
        background: transparent;
        color: inherit;
        font: inherit;
        font-size: 13px;
        cursor: pointer;
    }
    .app-search-split { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0; }
    .app-search-split .app-search-row + .app-search-row { border-left: 1px solid var(--color-border); }
</style>
<script>
    document.addEventListener('alpine:init', () => {
        if (window.__catalogFiltersRegistered) {
            return;
        }
        window.__catalogFiltersRegistered = true;

        Alpine.data('catalogFilters', (config) => ({
            extended: !!config.extended,
            full: !!config.full,
            scope: config.scope || 'listings',
            brands: (config.brands || []).map((brand) => ({
                id: Number(brand.id),
                name: brand.name,
                popular: !!brand.popular,
                count: Number(brand.count) || 0,
            })),
            regions: (config.regions || []).map((region) => ({
                id: Number(region.id),
                name: region.name,
                count: Number(region.count) || 0,
            })),
            picks: (config.picks || []).map((pick) => ({
                id: Number(pick.id),
                name: pick.name || '',
                all: !!pick.all,
                modelIds: (pick.modelIds || []).map(Number),
                modelNames: { ...(pick.modelNames || {}) },
            })),
            regionId: config.regionId ? String(config.regionId) : '',
            city: config.city || '',
            locationType: config.locationType === 'abroad' ? 'abroad' : 'bg',
            countryCode: config.countryCode || '',
            fuels: [...(config.fuels || [])].map(String),
            transmissions: [...(config.transmissions || [])].map(String),
            fuelOptions: config.fuelOptions || [],
            transmissionOptions: config.transmissionOptions || [],
            labels: config.labels || {},
            modal: null,
            panel: null,
            brandQuery: '',
            modelQuery: '',
            placeQuery: '',
            activeBrandId: null,
            series: [],
            flatModels: [],
            loadingModels: false,
            cities: [],
            citiesRegion: '',
            loadingCities: false,
            modelCache: {},

            init() {
                this.$root.querySelectorAll('.search-make-initial').forEach((node) => node.remove());
                this.onKey = (event) => {
                    if (event.key === 'Escape' && this.modal) {
                        this.back();
                    }
                };
                window.addEventListener('keydown', this.onKey);
            },

            destroy() {
                window.removeEventListener('keydown', this.onKey);
                document.body.style.overflow = '';
            },

            get wholeBrandIds() {
                return this.picks.filter((pick) => pick.all).map((pick) => pick.id);
            },

            get pickedModelIds() {
                return this.picks.filter((pick) => !pick.all).flatMap((pick) => pick.modelIds);
            },

            get brandSummary() {
                return this.picks.map((pick) => this.pickLine(pick)).filter(Boolean).join(' · ');
            },

            get placeSummary() {
                const region = this.regions.find((item) => String(item.id) === String(this.regionId));
                if (!region) {
                    return '';
                }
                return this.city ? `${region.name}, ${this.city}` : region.name;
            },

            get fuelSummary() {
                return this.optionSummary(this.fuelOptions, this.fuels);
            },

            get transmissionSummary() {
                return this.optionSummary(this.transmissionOptions, this.transmissions);
            },

            get popularBrands() {
                return this.matchingBrands().filter((brand) => brand.popular);
            },

            get otherBrands() {
                return this.matchingBrands().filter((brand) => !brand.popular);
            },

            get filteredRegions() {
                const needle = this.placeQuery.trim().toLowerCase();
                if (!needle) {
                    return this.regions;
                }
                return this.regions.filter((region) => region.name.toLowerCase().includes(needle));
            },

            get filteredCities() {
                const needle = this.placeQuery.trim().toLowerCase();
                if (!needle) {
                    return this.cities;
                }
                return this.cities.filter((city) => city.name.toLowerCase().includes(needle));
            },

            get modelRows() {
                const needle = this.modelQuery.trim().toLowerCase();
                const tree = this.flattenNodes(this.series, 0);
                const rows = [];
                const keep = new Set();

                const walk = (nodes) => {
                    let any = false;
                    (nodes || []).forEach((node) => {
                        const childHit = walk(node.children || []);
                        const self = !needle || String(node.name || '').toLowerCase().includes(needle);
                        if (self || childHit) {
                            keep.add(node.id);
                            any = true;
                        }
                    });
                    return any;
                };

                if (needle) {
                    walk(this.series);
                }

                tree.forEach((item) => {
                    if (!needle || keep.has(item.node.id)) {
                        rows.push({ ...item, key: `tree-${item.node.id}` });
                    }
                });

                this.flatModels.forEach((model) => {
                    if (!needle || String(model.name || '').toLowerCase().includes(needle)) {
                        rows.push({ node: model, depth: 0, key: `flat-${model.id}` });
                    }
                });

                return rows;
            },

            get activeBrandName() {
                const pick = this.activePick();
                if (pick?.name) {
                    return pick.name;
                }
                const brand = this.brands.find((item) => item.id === Number(this.activeBrandId));
                return brand ? brand.name : '';
            },

            get activeRegionName() {
                const region = this.regions.find((item) => String(item.id) === String(this.regionId));
                return region ? region.name : this.labels.city;
            },

            get modalTitle() {
                if (this.modal === 'models') {
                    return this.activeBrandName;
                }
                if (this.modal === 'cities') {
                    return this.activeRegionName;
                }
                if (this.modal === 'counties') {
                    return this.labels.county;
                }
                if (this.modal === 'fuel') {
                    return this.labels.fuel;
                }
                if (this.modal === 'transmission') {
                    return this.labels.transmission;
                }
                return this.labels.brand;
            },

            optionSummary(options, selected) {
                return options
                    .filter((option) => selected.includes(String(option.value)))
                    .map((option) => option.label)
                    .join(', ');
            },

            matchingBrands() {
                const needle = this.brandQuery.trim().toLowerCase();
                if (!needle) {
                    return this.brands;
                }
                return this.brands.filter((brand) => brand.name.toLowerCase().includes(needle));
            },

            pickLine(pick) {
                const name = pick.name || '';
                if (!name) {
                    return '';
                }
                if (pick.all || pick.modelIds.length === 0) {
                    return name;
                }
                const models = pick.modelIds
                    .map((id) => pick.modelNames[String(id)] || pick.modelNames[id])
                    .filter(Boolean);
                return models.length ? `${name} ${models.join(', ')}` : name;
            },

            isPicked(id) {
                return this.picks.some((pick) => pick.id === Number(id));
            },

            pickMark(id) {
                const pick = this.picks.find((item) => item.id === Number(id));
                if (!pick) {
                    return '';
                }
                return pick.all || pick.modelIds.length === 0 ? '✓' : String(pick.modelIds.length);
            },

            activePick() {
                return this.picks.find((pick) => pick.id === Number(this.activeBrandId)) || null;
            },

            allModelsChecked() {
                const pick = this.activePick();
                return !!pick && pick.all;
            },

            commit(pick) {
                const next = {
                    ...pick,
                    modelIds: [...pick.modelIds],
                    modelNames: { ...pick.modelNames },
                };
                const index = this.picks.findIndex((item) => item.id === next.id);
                if (index === -1) {
                    this.picks = [...this.picks, next];
                    return;
                }
                const picks = [...this.picks];
                picks[index] = next;
                this.picks = picks;
            },

            removePick(id) {
                this.picks = this.picks.filter((pick) => pick.id !== Number(id));
                if (Number(this.activeBrandId) === Number(id)) {
                    this.modal = 'brands';
                    this.activeBrandId = null;
                }
            },

            dropEmptyActive() {
                const pick = this.activePick();
                if (pick && !pick.all && pick.modelIds.length === 0) {
                    this.picks = this.picks.filter((item) => item.id !== pick.id);
                }
            },

            openModal(name) {
                this.modal = name;
                document.body.style.overflow = 'hidden';
            },

            closeModal() {
                this.dropEmptyActive();
                this.modal = null;
                this.activeBrandId = null;
                document.body.style.overflow = '';
            },

            back() {
                if (this.modal === 'models') {
                    this.dropEmptyActive();
                    this.modal = 'brands';
                    this.activeBrandId = null;
                    return;
                }
                if (this.modal === 'cities') {
                    this.modal = 'counties';
                    this.placeQuery = '';
                    return;
                }
                this.closeModal();
            },

            openBrands() {
                this.brandQuery = '';
                this.activeBrandId = null;
                this.openModal('brands');
            },

            clearBrands() {
                this.picks = [];
                this.closeModal();
            },

            async openBrand(brand) {
                const id = Number(brand.id);
                this.activeBrandId = id;
                this.modelQuery = '';
                this.openModal('models');
                if (!this.isPicked(id)) {
                    this.commit({ id, name: brand.name, all: true, modelIds: [], modelNames: {} });
                }
                await this.loadModels(id);
            },

            async loadModels(id) {
                if (this.modelCache[id]) {
                    this.series = this.modelCache[id].series;
                    this.flatModels = this.modelCache[id].flatModels;
                    this.loadingModels = false;
                    return;
                }
                this.loadingModels = true;
                this.series = [];
                this.flatModels = [];
                try {
                    const response = await fetch(`/api/brands/${id}/models?scope=${encodeURIComponent(this.scope)}`);
                    const data = await response.json();
                    if (Number(this.activeBrandId) !== Number(id)) {
                        return;
                    }
                    this.series = data.series || [];
                    this.flatModels = data.flat_models || [];
                    this.modelCache[id] = { series: this.series, flatModels: this.flatModels };
                } finally {
                    if (Number(this.activeBrandId) === Number(id)) {
                        this.loadingModels = false;
                    }
                }
            },

            flattenNodes(nodes, depth) {
                const result = [];
                (nodes || []).forEach((node) => {
                    result.push({ node, depth });
                    if (node.children?.length) {
                        result.push(...this.flattenNodes(node.children, depth + 1));
                    }
                });
                return result;
            },

            collectModels(node) {
                if (!node.children?.length) {
                    return node.type === 'model' ? [{ id: Number(node.id), name: node.name }] : [];
                }
                return node.children.flatMap((child) => this.collectModels(child));
            },

            rowChecked(item) {
                const pick = this.activePick();
                if (!pick || pick.all) {
                    return false;
                }
                if (item.node.type === 'series') {
                    const models = this.collectModels(item.node);
                    return models.length > 0 && models.every((model) => pick.modelIds.includes(model.id));
                }
                return pick.modelIds.includes(Number(item.node.id));
            },

            toggleRow(item) {
                if (item.node.type === 'series') {
                    this.toggleSeries(item.node);
                    return;
                }
                this.toggleModel(item.node.id, item.node.name);
            },

            toggleModel(id, name) {
                const pick = this.activePick();
                if (!pick) {
                    return;
                }
                const next = { ...pick, modelIds: [...pick.modelIds], modelNames: { ...pick.modelNames }, all: false };
                const modelId = Number(id);
                const index = next.modelIds.indexOf(modelId);
                if (index >= 0) {
                    next.modelIds.splice(index, 1);
                    delete next.modelNames[String(modelId)];
                } else {
                    next.modelIds.push(modelId);
                    next.modelNames[String(modelId)] = name;
                }
                if (next.modelIds.length === 0) {
                    next.all = true;
                }
                this.commit(next);
            },

            toggleSeries(node) {
                const pick = this.activePick();
                if (!pick) {
                    return;
                }
                const models = this.collectModels(node);
                const next = { ...pick, modelIds: [...pick.modelIds], modelNames: { ...pick.modelNames }, all: false };
                const every = models.length > 0 && models.every((model) => next.modelIds.includes(model.id));
                models.forEach((model) => {
                    const index = next.modelIds.indexOf(model.id);
                    if (every && index >= 0) {
                        next.modelIds.splice(index, 1);
                        delete next.modelNames[String(model.id)];
                    } else if (!every && index < 0) {
                        next.modelIds.push(model.id);
                        next.modelNames[String(model.id)] = model.name;
                    }
                });
                if (next.modelIds.length === 0) {
                    next.all = true;
                }
                this.commit(next);
            },

            setAllModels(on) {
                const pick = this.activePick();
                if (!pick) {
                    return;
                }
                this.commit({
                    ...pick,
                    all: !!on,
                    modelIds: on ? [] : pick.modelIds,
                    modelNames: on ? {} : { ...pick.modelNames },
                });
            },

            openCounties() {
                this.placeQuery = '';
                this.openModal('counties');
            },

            clearPlace() {
                this.regionId = '';
                this.city = '';
                this.cities = [];
                this.citiesRegion = '';
                this.closeModal();
            },

            async openCounty(region) {
                const next = String(region.id);
                if (this.regionId !== next) {
                    this.city = '';
                    this.cities = [];
                    this.citiesRegion = '';
                }
                this.regionId = next;
                this.placeQuery = '';
                this.openModal('cities');
                await this.loadCities();
            },

            async loadCities() {
                if (!this.regionId) {
                    this.cities = [];
                    return;
                }
                if (String(this.citiesRegion) === String(this.regionId)) {
                    return;
                }
                const regionId = String(this.regionId);
                this.loadingCities = true;
                try {
                    const response = await fetch(`/api/regions/${regionId}/cities`);
                    const data = await response.json();
                    if (String(this.regionId) !== regionId) {
                        return;
                    }
                    this.cities = data.cities || [];
                    this.citiesRegion = regionId;
                } finally {
                    if (String(this.regionId) === regionId) {
                        this.loadingCities = false;
                    }
                }
            },

            pickCity(name) {
                this.city = name;
            },

            togglePanel(name) {
                this.panel = this.panel === name ? null : name;
            },
        }));
    });
</script>
