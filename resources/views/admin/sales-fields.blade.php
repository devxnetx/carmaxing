<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <label class="label" for="name">{{ __('admin.plan_name') }}</label>
        <input id="name" name="name" value="{{ old('name', $plan?->name) }}" class="input mt-1 w-full" required maxlength="80">
    </div>
    <div>
        <label class="label" for="price">{{ __('admin.plan_price') }}</label>
        <input id="price" name="price" type="number" min="0.5" max="10000" step="0.01" value="{{ old('price', $plan?->priceEuros()) }}" class="input mt-1 w-full" required>
    </div>
    <div class="sm:col-span-2">
        <label class="label" for="description">{{ __('admin.plan_description') }}</label>
        <textarea id="description" name="description" rows="3" class="input mt-1 w-full" maxlength="2000">{{ old('description', $plan?->description) }}</textarea>
    </div>
    <div>
        <label class="label" for="duration_days">{{ __('admin.plan_duration') }}</label>
        <input id="duration_days" name="duration_days" type="number" min="1" max="365" value="{{ old('duration_days', $plan?->duration_days ?? 7) }}" class="input mt-1 w-full" required>
    </div>
    <div>
        <label class="label" for="priority">{{ __('admin.plan_priority') }}</label>
        <input id="priority" name="priority" type="number" min="1" max="1000" value="{{ old('priority', $plan?->priority ?? 1) }}" class="input mt-1 w-full" required>
        <p class="mt-1 text-xs text-[var(--color-text-muted)]">{{ __('admin.plan_priority_hint') }}</p>
    </div>
    <div>
        <label class="label" for="border_color">{{ __('admin.plan_color') }}</label>
        <input id="border_color" name="border_color" type="color" value="{{ old('border_color', $plan?->safeBorderColor() ?? '#D4AF37') }}" class="mt-1 h-10 w-20 cursor-pointer rounded border border-[var(--color-border)] bg-transparent">
    </div>
    <div class="flex items-end">
        <input type="hidden" name="is_active" value="0">
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $plan?->is_active ?? true))>
            {{ __('admin.plan_active') }}
        </label>
    </div>
</div>
