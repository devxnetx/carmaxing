<?php

namespace App\Models\Concerns;

/**
 * An ad whose brand or model is "Other" carries the name that the seller typed.
 */
trait HasCustomVehicleName
{
    /** The brand to show in a table or a link. */
    public function brandLabel(): string
    {
        return $this->typedBrand() ?: (string) $this->brand?->name;
    }

    /** The model to show in a table or a link. */
    public function modelLabel(): string
    {
        return $this->typedModel() ?: (string) $this->model?->name;
    }

    /** @return list<string> */
    protected function vehicleNameParts(): array
    {
        return array_values(array_filter([
            $this->brand?->is_other ? $this->typedBrand() : $this->brand?->name,
            $this->model?->parent?->name,
            $this->model?->is_other ? $this->typedModel() : $this->model?->name,
        ], filled(...)));
    }

    private function typedBrand(): ?string
    {
        return $this->brand?->is_other ? ($this->custom_brand ?: null) : null;
    }

    private function typedModel(): ?string
    {
        return $this->model?->is_other ? ($this->custom_model ?: null) : null;
    }
}
